<?php

namespace App\Services;

use App\Enums\CallAttemptStatus;
use App\Enums\CallingMode;
use App\Enums\CallOutcome;
use App\Enums\CampaignStatus;
use App\Enums\FollowUpStatus;
use App\Enums\RecipientStatus;
use App\Jobs\ProcessCallAttemptJob;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\FollowUpTask;
use App\Models\IntegrationSetting;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WebhookProcessingService
{
    public function __construct(private readonly ActivityLogService $activityLog) {}

    /**
     * Process an incoming ePBX callback (GET query params or POST JSON/form).
     *
     * @return array{http_status: int, accepted: bool, status: string, outcome?: ?string, message: string, event_id: int}
     */
    public function handle(Request $request): array
    {
        $payload = array_merge($request->query(), $request->post());
        $attemptUuid = isset($payload['attempt_id']) ? trim((string) $payload['attempt_id']) : null;
        $token = isset($payload['token']) ? trim((string) $payload['token']) : null;
        $rawPhone = $payload['phone'] ?? $payload['phone_number'] ?? $payload['caller'] ?? null;
        $rawStatus = isset($payload['status']) ? trim((string) $payload['status']) : null;
        $rawDigit = $payload['digit_pressed'] ?? $payload['digit'] ?? $payload['dtmf'] ?? null;
        $rawDigit = $rawDigit !== null && trim((string) $rawDigit) !== '' ? trim((string) $rawDigit) : null;

        $redactedPayload = $this->redactPayload($payload);

        $event = WebhookEvent::create([
            'attempt_uuid_received' => $attemptUuid,
            'http_method' => strtoupper($request->method()),
            'source_ip' => $request->ip(),
            'payload_redacted' => $redactedPayload,
            'raw_status' => $rawStatus,
            'raw_digit' => $rawDigit,
            'processing_status' => 'received',
            'received_at' => now(),
        ]);

        // Optional provider HMAC signature verification when configured
        $webhookSecret = config('epbx.webhook_secret');
        if (is_string($webhookSecret) && $webhookSecret !== '') {
            $sigHeader = $request->header('X-EPBX-Signature') ?? $request->header('X-Webhook-Signature');
            if ($sigHeader) {
                $expected = hash_hmac('sha256', $request->getContent() ?: http_build_query($request->query()), $webhookSecret);
                if (! hash_equals($expected, $sigHeader)) {
                    return $this->rejectEvent($event, 'Invalid provider webhook signature.', 401);
                }
            }
        }

        if (! $attemptUuid || ! $token) {
            return $this->rejectEvent($event, 'Missing required attempt_id or callback token.', 401);
        }

        return DB::transaction(function () use ($event, $attemptUuid, $token, $rawPhone, $rawStatus, $rawDigit, $payload) {
            /** @var CallAttempt|null $attempt */
            $attempt = CallAttempt::query()
                ->where('attempt_uuid', $attemptUuid)
                ->lockForUpdate()
                ->first();

            if (! $attempt) {
                return $this->rejectEvent($event, 'Unknown call attempt identifier.', 404);
            }

            $event->call_attempt_id = $attempt->id;

            // Validate cryptographically random per-attempt token against stored SHA-256 hash
            $incomingHash = hash('sha256', $token);
            if (! hash_equals($attempt->callback_token_hash, $incomingHash)) {
                return $this->rejectEvent($event, 'Invalid callback token for call attempt.', 401);
            }

            // Validate received phone number matches attempt phone number when provided
            if ($rawPhone !== null && trim((string) $rawPhone) !== '') {
                $normalizedIncoming = PhoneNormalizer::normalize((string) $rawPhone);
                if ($normalizedIncoming !== $attempt->phone_number) {
                    return $this->rejectEvent($event, 'Phone number mismatch for call attempt.', 422);
                }
            }

            $campaign = $attempt->campaign_id
                ? Campaign::query()->find($attempt->campaign_id)
                : null;

            $outcome = $this->normalizeOutcome($rawStatus, $rawDigit, $campaign?->calling_mode);
            $event->mapped_outcome = $outcome;

            // Update last successful webhook timestamp on integration settings
            IntegrationSetting::query()
                ->where('provider', 'epbx')
                ->update(['last_webhook_received_at' => now()]);

            // Idempotent duplicate check: same outcome & digit already applied to this attempt
            if (
                $attempt->normalized_outcome === $outcome
                && (string) ($attempt->dtmf_digit ?? '') === (string) ($rawDigit ?? '')
                && $attempt->callback_received_at !== null
            ) {
                $event->update([
                    'is_duplicate' => true,
                    'processing_status' => 'duplicate',
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 200,
                    'accepted' => true,
                    'status' => 'duplicate',
                    'outcome' => $outcome->value,
                    'message' => 'Duplicate callback acknowledged idempotently.',
                    'event_id' => $event->id,
                ];
            }

            // Out-of-order protection on attempt: never let a non-decision callback overwrite a resolved student decision
            if (
                $attempt->normalized_outcome !== null
                && $attempt->normalized_outcome->isResolvedStudentDecision()
                && ! $outcome->isResolvedStudentDecision()
            ) {
                $event->update([
                    'processing_status' => 'ignored_out_of_order',
                    'validation_error' => "Preserved existing resolved outcome {$attempt->normalized_outcome->value} against delayed {$outcome->value}.",
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 200,
                    'accepted' => true,
                    'status' => 'ignored_out_of_order',
                    'outcome' => $attempt->normalized_outcome->value,
                    'message' => 'Preserved resolved student decision; delayed callback ignored.',
                    'event_id' => $event->id,
                ];
            }

            // Update CallAttempt (also handles callbacks arriving before HTTP response finished!)
            $duration = isset($payload['duration']) && is_numeric($payload['duration']) ? (int) $payload['duration'] : $attempt->duration_seconds;
            $billable = isset($payload['billable_seconds']) && is_numeric($payload['billable_seconds']) ? (int) $payload['billable_seconds'] : $attempt->billable_seconds;
            $actualCost = isset($payload['cost']) && is_numeric($payload['cost']) ? (float) $payload['cost'] : $attempt->actual_cost;

            $attempt->forceFill([
                'status' => CallAttemptStatus::COMPLETED,
                'normalized_outcome' => $outcome,
                'dtmf_digit' => $rawDigit ?? $attempt->dtmf_digit,
                'reconciliation_required' => false,
                'answered_at' => $outcome->isVerifiedAnswered() ? ($attempt->answered_at ?? now()) : $attempt->answered_at,
                'callback_received_at' => now(),
                'completed_at' => now(),
                'duration_seconds' => $duration,
                'billable_seconds' => $billable,
                'actual_cost' => $actualCost,
            ])->save();

            // Update CampaignRecipient with row locking & state precedence protection
            if ($attempt->campaign_recipient_id) {
                /** @var CampaignRecipient|null $recipient */
                $recipient = CampaignRecipient::query()
                    ->where('id', $attempt->campaign_recipient_id)
                    ->lockForUpdate()
                    ->first();

                if ($recipient) {
                    $this->applyOutcomeToRecipient($recipient, $attempt, $campaign, $outcome, $rawDigit);
                }
            }

            $event->update([
                'processing_status' => 'processed',
                'processed_at' => now(),
            ]);

            if ($campaign) {
                $this->refreshCampaignCompletion($campaign);
            }

            return [
                'http_status' => 200,
                'accepted' => true,
                'status' => 'processed',
                'outcome' => $outcome->value,
                'message' => 'Webhook processed successfully.',
                'event_id' => $event->id,
            ];
        });
    }

    /**
     * Exact outcome normalization rules per Section 14.
     * Distinguishes student keypad Press 2 (CANCELLED) from carrier CANCELLED (CARRIER_CANCELLED)
     * and one-way completed playback (BROADCAST_COMPLETED) from IVR confirmation.
     */
    public function normalizeOutcome(?string $rawStatus, ?string $rawDigit, ?CallingMode $callingMode = null): CallOutcome
    {
        $statusNorm = strtolower(trim((string) $rawStatus));
        $statusCompact = str_replace([' ', '-', '_'], '', $statusNorm);
        $digitNorm = $rawDigit !== null ? trim($rawDigit) : null;

        // Detect conflicting digit vs status (e.g., status=confirmed but digit=2)
        if ($digitNorm === '1' && in_array($statusNorm, ['rejected', 'declined', 'cancel', 'cancelled'], true)) {
            return CallOutcome::REQUIRES_REVIEW;
        }
        if ($digitNorm === '2' && in_array($statusNorm, ['confirmed', 'confirm', 'accepted'], true)) {
            return CallOutcome::REQUIRES_REVIEW;
        }

        // Student DTMF keypad inputs take precedence for IVR calls
        if ($digitNorm === '1' || $statusNorm === 'confirmed' || $statusNorm === 'pressed_1') {
            return CallOutcome::CONFIRMED;
        }

        if ($digitNorm === '2' || $statusNorm === 'rejected' || $statusNorm === 'pressed_2') {
            return CallOutcome::CANCELLED;
        }

        // Unsupported DTMF digits (e.g., pressed_0, *, #, 3-9)
        if (
            ($digitNorm !== null && $digitNorm !== '' && ! in_array($digitNorm, ['1', '2'], true))
            || str_starts_with($statusNorm, 'pressed_')
        ) {
            return CallOutcome::INVALID_INPUT;
        }

        // One-way broadcast completed playback — never treat as CONFIRMED
        if ($statusNorm === 'completed' || ($callingMode === CallingMode::BROADCAST && $statusNorm === 'answered')) {
            return CallOutcome::BROADCAST_COMPLETED;
        }

        // No keypad response after answering
        if (in_array($statusCompact, ['noresponse', 'timeout', 'ivrtimeout', 'nodigit'], true)) {
            return CallOutcome::NO_RESPONSE;
        }

        // Carrier dispositions
        if (in_array($statusCompact, ['noanswer', 'unanswered', 'ringtimeout'], true)) {
            return CallOutcome::NO_ANSWER;
        }

        if (in_array($statusCompact, ['busy', 'userbusy'], true)) {
            return CallOutcome::BUSY;
        }

        if (in_array($statusCompact, ['failed', 'congestion', 'chanunavail', 'error'], true)) {
            return CallOutcome::FAILED;
        }

        // Carrier CANCELLED without student digit 2 must NOT be confused with student pressing 2
        if (in_array($statusCompact, ['cancelled', 'canceled', 'carriercancelled', 'originatorcancel'], true)) {
            return CallOutcome::CARRIER_CANCELLED;
        }

        return CallOutcome::REQUIRES_REVIEW;
    }

    private function applyOutcomeToRecipient(
        CampaignRecipient $recipient,
        CallAttempt $attempt,
        ?Campaign $campaign,
        CallOutcome $outcome,
        ?string $digit
    ): void {
        // Never allow an older or non-decision callback to overwrite an already resolved student decision
        if ($recipient->final_outcome !== null && $recipient->final_outcome->isResolvedStudentDecision()) {
            return;
        }

        // Ignore older attempt callbacks if a newer attempt has already started/completed
        if ($attempt->attempt_number < $recipient->attempts_count && ! $outcome->isResolvedStudentDecision()) {
            return;
        }

        $shouldRetry = $this->shouldScheduleRetry($recipient, $campaign, $outcome);

        $recipient->forceFill([
            'status' => $shouldRetry ? RecipientStatus::RETRY_SCHEDULED : RecipientStatus::fromOutcome($outcome),
            'final_outcome' => $outcome,
            'dtmf_digit' => $digit ?? $recipient->dtmf_digit,
            'responded_at' => $outcome->isValidKeypadInput() ? now() : $recipient->responded_at,
            'next_retry_at' => $shouldRetry ? now()->addMinutes(max(1, (int) $campaign->retry_delay_minutes)) : null,
        ])->save();

        // Automatically create deduplicated FollowUpTask when student presses 1 (CONFIRMED)
        // Note: Represents interest only, NOT paid enrollment!
        if ($outcome === CallOutcome::CONFIRMED && $campaign && $recipient->student_id) {
            FollowUpTask::firstOrCreate(
                [
                    'campaign_id' => $campaign->id,
                    'student_id' => $recipient->student_id,
                ],
                [
                    'campaign_recipient_id' => $recipient->id,
                    'status' => FollowUpStatus::NEW_LEAD,
                    'priority' => 'normal',
                    'summary' => "Confirmed interest via Press 1 during campaign '{$campaign->name}'.",
                ]
            );
        }

        if ($shouldRetry && $campaign) {
            $delayMinutes = max(1, (int) $campaign->retry_delay_minutes);
            ProcessCallAttemptJob::dispatch($campaign->id, $recipient->id)
                ->delay(now()->addMinutes($delayMinutes));
        }
    }

    private function shouldScheduleRetry(CampaignRecipient $recipient, ?Campaign $campaign, CallOutcome $outcome): bool
    {
        if (! $campaign || ! $campaign->retry_enabled) {
            return false;
        }

        if (! $campaign->status->allowsDispatch()) {
            return false;
        }

        // Never retry resolved decisions, uncertain outcomes, invalid input, or broadcast completions
        if (! $outcome->isRetryEligible()) {
            return false;
        }

        $allowedOutcomes = $campaign->retry_outcomes ?: [CallOutcome::NO_ANSWER->value, CallOutcome::BUSY->value];
        if (! in_array($outcome->value, $allowedOutcomes, true)) {
            return false;
        }

        $maxAttempts = max(1, (int) $campaign->max_attempts);
        if ($recipient->attempts_count >= $maxAttempts) {
            return false;
        }

        // Recheck student eligibility & suppression immediately before scheduling retry
        $student = $recipient->student;
        if ($student && ! $student->isMarketingEligible()) {
            return false;
        }

        if (! $campaign->isWithinCallingWindow()) {
            return false;
        }

        // Check budget safety limit
        if ($campaign->budget_limit !== null) {
            $spent = (float) $campaign->callAttempts()->sum(DB::raw('COALESCE(actual_cost, estimated_cost, 0)'));
            if ($spent >= (float) $campaign->budget_limit) {
                return false;
            }
        }

        return true;
    }

    public function refreshCampaignCompletion(Campaign $campaign): void
    {
        $campaign->refresh();
        if ($campaign->status !== CampaignStatus::RUNNING) {
            return;
        }

        $openCount = $campaign->recipients()
            ->where('is_excluded', false)
            ->whereIn('status', [
                RecipientStatus::PENDING->value,
                RecipientStatus::QUEUED->value,
                RecipientStatus::CALLING->value,
                RecipientStatus::RETRY_SCHEDULED->value,
            ])
            ->count();

        if ($openCount === 0) {
            $actualTotal = (float) $campaign->callAttempts()->sum('actual_cost');
            $campaign->forceFill([
                'status' => CampaignStatus::COMPLETED,
                'completed_at' => now(),
                'actual_cost' => $actualTotal > 0 ? $actualTotal : $campaign->actual_cost,
            ])->save();
        }
    }

    private function rejectEvent(WebhookEvent $event, string $reason, int $httpStatus): array
    {
        $event->update([
            'processing_status' => 'rejected',
            'validation_error' => $reason,
            'processed_at' => now(),
        ]);

        return [
            'http_status' => $httpStatus,
            'accepted' => false,
            'status' => 'rejected',
            'message' => $reason,
            'event_id' => $event->id,
        ];
    }

    private function redactPayload(array $payload): array
    {
        $copy = $payload;
        foreach (['token', 'api_token', 'secret', 'signature', 'authorization'] as $key) {
            if (array_key_exists($key, $copy)) {
                $copy[$key] = '[REDACTED]';
            }
        }

        return $copy;
    }
}
