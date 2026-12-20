<?php

namespace App\Jobs;

use App\Enums\CallAttemptStatus;
use App\Enums\CallingMode;
use App\Enums\CampaignStatus;
use App\Enums\ExecutionMode;
use App\Enums\RecipientStatus;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\IntegrationSetting;
use App\Models\SuppressionEntry;
use App\Services\Telephony\TelephonyProviderFactory;
use App\Services\WebhookProcessingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Executes a single outbound call attempt safely with:
 * - Campaign state check (paused/stopped cannot place new calls)
 * - Student eligibility & global suppression re-check
 * - Calling window enforcement
 * - Budget safety limit check (accounting for already submitted calls)
 * - Duplicate-call prevention & concurrency locking
 * - No blind retries on ambiguous HTTP timeout (marks reconciliation_required)
 */
class ProcessCallAttemptJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Never auto-retry at the queue level because a retry could cause a duplicate live call!
    public int $tries = 1;

    public int $timeout = 45;

    public function __construct(
        public readonly int $campaignId,
        public readonly int $recipientId,
    ) {}

    public function handle(
        TelephonyProviderFactory $providerFactory,
        WebhookProcessingService $webhookService
    ): void {
        $campaign = Campaign::query()->find($this->campaignId);
        if (! $campaign || ! $campaign->status->allowsDispatch()) {
            return;
        }

        // Enforce calling window; if closed, re-queue later without failing the recipient
        if (! $campaign->isWithinCallingWindow()) {
            self::dispatch($this->campaignId, $this->recipientId)->delay(now()->addMinutes(15));

            return;
        }

        $setting = IntegrationSetting::epbx();

        // Concurrency limit check for active in-flight calls in this mode
        $maxConcurrent = max(1, min(
            (int) ($campaign->concurrent_call_limit ?: 1),
            (int) ($setting->max_concurrent_calls ?: 1)
        ));

        $inFlight = CallAttempt::query()
            ->where('execution_mode', $campaign->execution_mode->value)
            ->whereIn('status', [CallAttemptStatus::SUBMITTING->value, CallAttemptStatus::SUBMITTED->value])
            ->where('started_at', '>=', now()->subMinutes(5))
            ->count();

        if ($inFlight >= $maxConcurrent && $campaign->execution_mode === ExecutionMode::LIVE) {
            self::dispatch($this->campaignId, $this->recipientId)->delay(now()->addSeconds(15));

            return;
        }

        // Budget safety limit check (accounting for already submitted / completed calls)
        if ($campaign->budget_limit !== null) {
            $committedSpend = (float) $campaign->callAttempts()
                ->whereNotIn('status', [CallAttemptStatus::FAILED->value])
                ->sum(DB::raw('COALESCE(actual_cost, estimated_cost, 0)'));

            if ($committedSpend >= (float) $campaign->budget_limit) {
                $campaign->forceFill([
                    'status' => CampaignStatus::PAUSED,
                    'paused_at' => now(),
                    'status_reason' => 'Automatically paused: campaign spending safety limit reached.',
                ])->save();

                return;
            }
        }

        // Prevent duplicate concurrent dispatch for the same recipient using atomic lock + DB transaction
        $lock = Cache::lock("nexcall:recipient:{$this->recipientId}", 30);
        if (! $lock->get()) {
            return;
        }

        $attempt = null;
        $rawToken = '';

        try {
            $prep = DB::transaction(function () use ($campaign, $setting) {
                /** @var CampaignRecipient|null $recipient */
                $recipient = CampaignRecipient::query()
                    ->where('id', $this->recipientId)
                    ->where('campaign_id', $this->campaignId)
                    ->lockForUpdate()
                    ->first();

                if (! $recipient || $recipient->is_excluded) {
                    return null;
                }

                // Skip if recipient already has a terminal outcome or active call in progress
                if ($recipient->status->isTerminal() || $recipient->status === RecipientStatus::CALLING) {
                    return null;
                }

                $maxAttempts = max(1, (int) $campaign->max_attempts);
                if ($recipient->attempts_count >= $maxAttempts) {
                    return null;
                }

                // Re-check suppression & marketing eligibility right before dialing
                $isSuppressed = SuppressionEntry::query()
                    ->where('phone_number', $recipient->normalized_phone)
                    ->exists();

                $student = $recipient->student;
                if ($isSuppressed || ($student && ! $student->isMarketingEligible())) {
                    $recipient->forceFill([
                        'status' => RecipientStatus::SKIPPED,
                        'is_excluded' => true,
                        'exclusion_reason' => $isSuppressed ? 'Suppressed before dispatch' : 'Ineligible marketing consent',
                    ])->save();

                    return null;
                }

                $nextAttemptNum = $recipient->attempts_count + 1;
                $rawToken = bin2hex(random_bytes(24));
                $attemptUuid = (string) Str::uuid();
                $estimatedPerCall = $setting->estimated_rate_per_minute !== null
                    ? (float) $setting->estimated_rate_per_minute
                    : null;

                $attempt = CallAttempt::create([
                    'attempt_uuid' => $attemptUuid,
                    'campaign_id' => $campaign->id,
                    'campaign_recipient_id' => $recipient->id,
                    'student_id' => $recipient->student_id,
                    'attempt_number' => $nextAttemptNum,
                    'is_test_call' => false,
                    'execution_mode' => $campaign->execution_mode,
                    'phone_number' => $recipient->normalized_phone,
                    'callback_token_hash' => hash('sha256', $rawToken),
                    'status' => CallAttemptStatus::SUBMITTING,
                    'started_at' => now(),
                    'estimated_cost' => $estimatedPerCall,
                ]);

                $recipient->forceFill([
                    'status' => RecipientStatus::CALLING,
                    'attempts_count' => $nextAttemptNum,
                    'last_attempt_at' => now(),
                    'next_retry_at' => null,
                ])->save();

                return ['attempt' => $attempt, 'recipient' => $recipient, 'raw_token' => $rawToken];
            });

            if ($prep === null) {
                $webhookService->refreshCampaignCompletion($campaign);

                return;
            }

            /** @var CallAttempt $attempt */
            $attempt = $prep['attempt'];
            /** @var CampaignRecipient $recipient */
            $recipient = $prep['recipient'];
            $rawToken = $prep['raw_token'];

            $webhookBase = rtrim($setting->webhook_base_url ?: config('epbx.webhook_base_url', config('app.url')), '/');
            $webhookUrl = "{$webhookBase}/api/webhooks/epbx?attempt_id={$attempt->attempt_uuid}&token={$rawToken}";

            $payload = [
                'phone_number' => $attempt->phone_number,
                'is_ivr' => $campaign->calling_mode === CallingMode::IVR,
                'custom_text' => $recipient->resolved_script,
                'confirm_text' => $campaign->confirm_message,
                'cancel_text' => $campaign->cancel_message,
                'custom_audio_url' => $campaign->custom_audio_url,
                'play_count' => (int) ($campaign->play_count ?: 1),
                'ivr_timeout' => (int) ($campaign->ivr_timeout ?: 10),
                'webhook_url' => $webhookUrl,
            ];

            $payloadRedacted = $payload;
            $payloadRedacted['webhook_url'] = "{$webhookBase}/api/webhooks/epbx?attempt_id={$attempt->attempt_uuid}&token=[REDACTED]";

            $provider = $providerFactory->forMode($campaign->execution_mode);
            $result = $provider->initiateVerificationCall($setting, $payload);

            // Re-fetch attempt under lock in case webhook already arrived before HTTP response completed!
            DB::transaction(function () use ($attempt, $recipient, $campaign, $payloadRedacted, $result) {
                $lockedAttempt = CallAttempt::query()->where('id', $attempt->id)->lockForUpdate()->first();
                if (! $lockedAttempt) {
                    return;
                }

                $alreadyCompletedByWebhook = $lockedAttempt->status === CallAttemptStatus::COMPLETED
                    && $lockedAttempt->callback_received_at !== null;

                if ($result->accepted) {
                    $lockedAttempt->forceFill([
                        'provider_call_id' => $result->providerCallId,
                        'http_status' => $result->httpStatus,
                        'request_payload_redacted' => $payloadRedacted,
                        'provider_response_redacted' => $result->responseRedacted,
                        'status' => $alreadyCompletedByWebhook ? CallAttemptStatus::COMPLETED : CallAttemptStatus::SUBMITTED,
                    ])->save();

                    return;
                }

                if ($result->ambiguousTimeout) {
                    // CRITICAL: Never blindly retry when timeout might have initiated a live call!
                    $lockedAttempt->forceFill([
                        'status' => $alreadyCompletedByWebhook ? CallAttemptStatus::COMPLETED : CallAttemptStatus::RECONCILIATION_REQUIRED,
                        'reconciliation_required' => ! $alreadyCompletedByWebhook,
                        'http_status' => $result->httpStatus,
                        'request_payload_redacted' => $payloadRedacted,
                        'error_message' => $result->errorMessage,
                    ])->save();

                    if (! $alreadyCompletedByWebhook) {
                        $recipient->update(['status' => RecipientStatus::REQUIRES_REVIEW]);
                    }

                    return;
                }

                // Provider rejected call (401/403 auth, 429 rate-limit, 4xx/5xx)
                $lockedAttempt->forceFill([
                    'status' => CallAttemptStatus::FAILED,
                    'http_status' => $result->httpStatus,
                    'request_payload_redacted' => $payloadRedacted,
                    'provider_response_redacted' => $result->responseRedacted,
                    'error_message' => $result->errorMessage,
                    'completed_at' => now(),
                ])->save();

                if ($result->authFailed) {
                    $campaign->forceFill([
                        'status' => CampaignStatus::PAUSED,
                        'paused_at' => now(),
                        'status_reason' => 'Paused automatically: ePBX authentication failed (check API token).',
                    ])->save();
                    $recipient->update(['status' => RecipientStatus::PENDING]);
                } elseif ($result->rateLimited) {
                    $recipient->update(['status' => RecipientStatus::QUEUED]);
                    self::dispatch($campaign->id, $recipient->id)->delay(now()->addSeconds(60));
                } else {
                    $recipient->update([
                        'status' => RecipientStatus::FAILED,
                        'final_outcome' => \App\Enums\CallOutcome::FAILED,
                    ]);
                }
            });

            // In MOCK MODE, dispatch simulated webhook callback through the real WebhookProcessingService
            if ($result->accepted && $campaign->execution_mode === ExecutionMode::MOCK && $result->immediateMockOutcome !== null) {
                SimulateMockWebhookJob::dispatch(
                    $attempt->id,
                    $rawToken,
                    $result->immediateMockOutcome->value
                );
            }
        } finally {
            $lock->release();
        }
    }
}
