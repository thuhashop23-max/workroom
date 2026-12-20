<?php

namespace App\Services;

use App\Enums\CallAttemptStatus;
use App\Enums\CallingMode;
use App\Enums\CampaignStatus;
use App\Enums\CampaignType;
use App\Enums\ConsentStatus;
use App\Enums\ExecutionMode;
use App\Enums\RecipientStatus;
use App\Jobs\DispatchCampaignBatchJob;
use App\Jobs\SimulateMockWebhookJob;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\IntegrationSetting;
use App\Models\Student;
use App\Models\SuppressionEntry;
use App\Models\User;
use App\Services\Telephony\TelephonyProviderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CampaignService
{
    public function __construct(
        private readonly ScriptTemplateService $scriptService,
        private readonly TelephonyProviderFactory $providerFactory,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function create(array $data, ?User $actor = null): Campaign
    {
        $this->validateVoiceInputs($data);

        $setting = IntegrationSetting::epbx();
        $mode = ExecutionMode::tryFrom($data['execution_mode'] ?? '') ?? $setting->mode ?? ExecutionMode::MOCK;

        $campaign = Campaign::create([
            'name' => trim($data['name']),
            'type' => CampaignType::from($data['type'] ?? CampaignType::COURSE_PROMOTION->value),
            'description' => $data['description'] ?? null,
            'execution_mode' => $mode,
            'calling_mode' => CallingMode::from($data['calling_mode'] ?? CallingMode::IVR->value),
            'language' => $data['language'] ?? 'bn',
            'voice_template_id' => $data['voice_template_id'] ?? null,
            'voice_script' => $data['voice_script'],
            'confirm_message' => $data['confirm_message'] ?? null,
            'cancel_message' => $data['cancel_message'] ?? null,
            'custom_audio_url' => $data['custom_audio_url'] ?? null,
            'key_1_label' => $data['key_1_label'] ?? 'Confirm Interest',
            'key_2_label' => $data['key_2_label'] ?? 'Not Interested / Cancel',
            'play_count' => (int) ($data['play_count'] ?? 1),
            'ivr_timeout' => (int) ($data['ivr_timeout'] ?? 10),
            'audience_config' => $data['audience_config'] ?? ['mode' => 'all_eligible'],
            'script_context' => $data['script_context'] ?? [],
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'calling_window_start' => $data['calling_window_start'] ?? config('nexcall.default_calling_window.start', '09:00'),
            'calling_window_end' => $data['calling_window_end'] ?? config('nexcall.default_calling_window.end', '21:00'),
            'retry_enabled' => (bool) ($data['retry_enabled'] ?? false),
            'max_attempts' => ! empty($data['retry_enabled']) ? max(1, min(5, (int) ($data['max_attempts'] ?? 2))) : 1,
            'retry_delay_minutes' => max(5, (int) ($data['retry_delay_minutes'] ?? 30)),
            'retry_outcomes' => $data['retry_outcomes'] ?? ['NO_ANSWER', 'BUSY'],
            'calls_per_minute' => max(1, min(120, (int) ($data['calls_per_minute'] ?? $setting->calls_per_minute ?? 10))),
            'concurrent_call_limit' => max(1, (int) ($data['concurrent_call_limit'] ?? $setting->max_concurrent_calls ?? 1)),
            'max_recipients' => $data['max_recipients'] ?? null,
            'budget_limit' => $data['budget_limit'] ?? null,
            'status' => CampaignStatus::DRAFT,
            'created_by' => $actor?->id,
        ]);

        // Pre-compute audience estimate for draft display
        $estimate = $this->estimateAudience($campaign->audience_config ?? [], $campaign->max_recipients);
        $campaign->forceFill([
            'total_targeted_count' => $estimate['targeted_count'],
            'eligible_recipients_count' => $estimate['eligible_count'],
            'excluded_recipients_count' => $estimate['excluded_count'],
            'estimated_cost' => $estimate['estimated_cost'],
        ])->save();

        $this->activityLog->log('campaign.created', "Created campaign '{$campaign->name}' ({$campaign->execution_mode->value} mode).", $actor, $campaign);

        return $campaign;
    }

    public function updateDraft(Campaign $campaign, array $data, ?User $actor = null): Campaign
    {
        if (! in_array($campaign->status, [CampaignStatus::DRAFT, CampaignStatus::SCHEDULED], true)) {
            throw ValidationException::withMessages([
                'status' => ['Only draft or scheduled campaigns can be edited.'],
            ]);
        }

        if (isset($data['voice_script']) || isset($data['custom_audio_url'])) {
            $this->validateVoiceInputs(array_merge($campaign->toArray(), $data));
        }

        $fillable = collect($data)->only([
            'name', 'type', 'description', 'calling_mode', 'language',
            'voice_template_id', 'voice_script', 'confirm_message', 'cancel_message',
            'custom_audio_url', 'key_1_label', 'key_2_label', 'play_count', 'ivr_timeout',
            'audience_config', 'script_context', 'scheduled_at', 'calling_window_start',
            'calling_window_end', 'retry_enabled', 'max_attempts', 'retry_delay_minutes',
            'retry_outcomes', 'calls_per_minute', 'concurrent_call_limit',
            'max_recipients', 'budget_limit',
        ])->toArray();

        if (array_key_exists('retry_enabled', $fillable) && ! $fillable['retry_enabled']) {
            $fillable['max_attempts'] = 1;
        }

        $campaign->update($fillable);

        $estimate = $this->estimateAudience($campaign->audience_config ?? [], $campaign->max_recipients);
        $campaign->forceFill([
            'total_targeted_count' => $estimate['targeted_count'],
            'eligible_recipients_count' => $estimate['eligible_count'],
            'excluded_recipients_count' => $estimate['excluded_count'],
            'estimated_cost' => $estimate['estimated_cost'],
        ])->save();

        $this->activityLog->log('campaign.updated', "Updated campaign '{$campaign->name}'.", $actor, $campaign);

        return $campaign->fresh();
    }

    /**
     * Estimate audience breakdown without mutating database state.
     */
    public function estimateAudience(array $audienceConfig, ?int $maxRecipients = null): array
    {
        $candidates = $this->resolveCandidateStudents($audienceConfig)->get();
        $suppressedPhones = SuppressionEntry::query()->pluck('phone_number')->flip();

        $seenPhones = [];
        $eligible = [];
        $excluded = [];

        foreach ($candidates as $student) {
            $phone = $student->mobile_number;
            if (isset($seenPhones[$phone])) {
                continue; // Deduplicate by normalized phone
            }
            $seenPhones[$phone] = true;

            $reason = null;
            if ($student->archived_at !== null) {
                $reason = 'Student is archived';
            } elseif ($suppressedPhones->has($phone)) {
                $reason = 'Phone is on global suppression list';
            } elseif ($student->consent_status !== ConsentStatus::VERIFIED) {
                $reason = "Marketing consent is {$student->consent_status->value} (requires verified)";
            }

            if ($reason !== null) {
                $excluded[] = ['student_id' => $student->id, 'reason' => $reason];
            } else {
                if ($maxRecipients !== null && count($eligible) >= $maxRecipients) {
                    $excluded[] = ['student_id' => $student->id, 'reason' => 'Exceeded max_recipients cap'];
                } else {
                    $eligible[] = $student;
                }
            }
        }

        $setting = IntegrationSetting::epbx();
        $rate = $setting->estimated_rate_per_minute;
        $estimatedCost = $rate !== null ? round(count($eligible) * (float) $rate, 4) : null;

        return [
            'targeted_count' => count($seenPhones),
            'eligible_count' => count($eligible),
            'excluded_count' => count($excluded),
            'estimated_cost' => $estimatedCost,
            'rate_configured' => $rate !== null,
            'sample_students' => collect($eligible)->take(5)->map(fn (Student $s) => [
                'id' => $s->id,
                'full_name' => $s->full_name,
                'mobile_number' => $s->mobile_number,
                'university' => $s->university,
                'interested_course' => $s->interested_course,
            ])->values()->all(),
        ];
    }

    /**
     * Launch a campaign immediately OR schedule it after explicit admin confirmation.
     * Snapshots eligible deduplicated recipients so later group changes never mutate the campaign.
     */
    public function launch(Campaign $campaign, bool $confirmed, ?string $scheduledAt = null, ?User $actor = null): Campaign
    {
        if (! $confirmed) {
            throw ValidationException::withMessages([
                'confirm_launch' => ['Explicit launch confirmation is required before initiating any campaign.'],
            ]);
        }

        if (! in_array($campaign->status, [CampaignStatus::DRAFT, CampaignStatus::SCHEDULED], true)) {
            throw ValidationException::withMessages([
                'status' => ["Campaign in '{$campaign->status->value}' state cannot be launched."],
            ]);
        }

        // Enforce strict live-mode safety gates before allowing bulk live calls
        if ($campaign->execution_mode === ExecutionMode::LIVE) {
            $this->enforceLiveModeGuardrails();
        }

        return DB::transaction(function () use ($campaign, $scheduledAt, $actor) {
            $this->takeAudienceSnapshot($campaign);

            if ($campaign->eligible_recipients_count === 0) {
                throw ValidationException::withMessages([
                    'audience' => ['No marketing-eligible students match this campaign audience. Verify consent and suppression list.'],
                ]);
            }

            if ($scheduledAt) {
                $campaign->forceFill([
                    'scheduled_at' => $scheduledAt,
                    'status' => CampaignStatus::SCHEDULED,
                    'status_reason' => 'Scheduled for future launch.',
                ])->save();

                $this->activityLog->log('campaign.scheduled', "Scheduled campaign '{$campaign->name}' for {$scheduledAt}.", $actor, $campaign);

                return $campaign->fresh();
            }

            $campaign->forceFill([
                'status' => CampaignStatus::RUNNING,
                'launched_at' => now(),
                'status_reason' => null,
            ])->save();

            $this->activityLog->log(
                'campaign.launched',
                "Launched campaign '{$campaign->name}' ({$campaign->execution_mode->value} mode) for {$campaign->eligible_recipients_count} eligible recipients.",
                $actor,
                $campaign
            );

            DB::afterCommit(function () use ($campaign) {
                DispatchCampaignBatchJob::dispatch($campaign->id);
            });

            return $campaign->fresh();
        });
    }

    /**
     * Take immutable audience snapshot deduplicated by normalized phone number.
     */
    public function takeAudienceSnapshot(Campaign $campaign): void
    {
        // Clear any prior draft snapshot before re-snapshotting
        $campaign->recipients()->delete();

        $candidates = $this->resolveCandidateStudents($campaign->audience_config ?? [])->get();
        $suppressedPhones = SuppressionEntry::query()->pluck('phone_number')->flip();

        $seenPhones = [];
        $eligibleCount = 0;
        $excludedCount = 0;
        $maxRecipients = $campaign->max_recipients;

        foreach ($candidates as $student) {
            $phone = $student->mobile_number;
            if (isset($seenPhones[$phone])) {
                continue;
            }
            $seenPhones[$phone] = true;

            $exclusionReason = null;
            if ($student->archived_at !== null) {
                $exclusionReason = 'Archived student';
            } elseif ($suppressedPhones->has($phone)) {
                $exclusionReason = 'Global suppression list';
            } elseif ($student->consent_status !== ConsentStatus::VERIFIED) {
                $exclusionReason = "Marketing consent status is {$student->consent_status->value}";
            } elseif ($maxRecipients !== null && $eligibleCount >= $maxRecipients) {
                $exclusionReason = 'Exceeded max recipients limit';
            }

            $isExcluded = $exclusionReason !== null;
            if ($isExcluded) {
                $excludedCount++;
            } else {
                $eligibleCount++;
            }

            $context = array_merge($campaign->script_context ?? [], [
                'campaign_name' => $campaign->name,
                'organization_name' => $campaign->script_context['organization_name'] ?? config('nexcall.organization_name', 'NovoNex'),
                'support_number' => $campaign->script_context['support_number'] ?? config('nexcall.support_number', '01700000000'),
            ]);

            $resolvedScript = $this->scriptService->resolve($campaign->voice_script, $student, $context, false);

            CampaignRecipient::create([
                'campaign_id' => $campaign->id,
                'student_id' => $student->id,
                'student_name_snapshot' => $student->full_name,
                'normalized_phone' => $phone,
                'student_meta_snapshot' => [
                    'university' => $student->university,
                    'department' => $student->department,
                    'batch' => $student->batch,
                    'interested_course' => $student->interested_course,
                ],
                'resolved_script' => $resolvedScript,
                'status' => $isExcluded ? RecipientStatus::EXCLUDED : RecipientStatus::PENDING,
                'is_excluded' => $isExcluded,
                'exclusion_reason' => $exclusionReason,
            ]);
        }

        $setting = IntegrationSetting::epbx();
        $estimatedCost = $setting->estimated_rate_per_minute !== null
            ? round($eligibleCount * (float) $setting->estimated_rate_per_minute, 4)
            : null;

        $campaign->forceFill([
            'total_targeted_count' => count($seenPhones),
            'eligible_recipients_count' => $eligibleCount,
            'excluded_recipients_count' => $excludedCount,
            'estimated_cost' => $estimatedCost,
            'snapshot_taken_at' => now(),
        ])->save();
    }

    public function pause(Campaign $campaign, ?User $actor = null): Campaign
    {
        if (! $campaign->status->canTransitionTo(CampaignStatus::PAUSED)) {
            throw ValidationException::withMessages(['status' => ["Cannot pause campaign in '{$campaign->status->value}' state."]]);
        }

        $campaign->forceFill([
            'status' => CampaignStatus::PAUSED,
            'paused_at' => now(),
            'status_reason' => 'Paused by administrator. New calls will not be dispatched; already active carrier calls complete normally.',
        ])->save();

        // Reset queued (not yet dialed) recipients back to pending so resume picks them up cleanly
        $campaign->recipients()
            ->where('status', RecipientStatus::QUEUED->value)
            ->update(['status' => RecipientStatus::PENDING->value]);

        $this->activityLog->log('campaign.paused', "Paused campaign '{$campaign->name}'.", $actor, $campaign);

        return $campaign->fresh();
    }

    public function resume(Campaign $campaign, ?User $actor = null): Campaign
    {
        if (! $campaign->status->canTransitionTo(CampaignStatus::RUNNING)) {
            throw ValidationException::withMessages(['status' => ["Cannot resume campaign in '{$campaign->status->value}' state."]]);
        }

        $campaign->forceFill([
            'status' => CampaignStatus::RUNNING,
            'paused_at' => null,
            'status_reason' => null,
        ])->save();

        $this->activityLog->log('campaign.resumed', "Resumed campaign '{$campaign->name}'.", $actor, $campaign);

        DispatchCampaignBatchJob::dispatch($campaign->id);

        return $campaign->fresh();
    }

    public function stop(Campaign $campaign, ?User $actor = null): Campaign
    {
        if (! $campaign->status->canTransitionTo(CampaignStatus::STOPPED)) {
            throw ValidationException::withMessages(['status' => ["Cannot stop campaign in '{$campaign->status->value}' state."]]);
        }

        $campaign->forceFill([
            'status' => CampaignStatus::STOPPED,
            'stopped_at' => now(),
            'status_reason' => 'Stopped by administrator. Future dispatches cancelled.',
        ])->save();

        $campaign->recipients()
            ->whereIn('status', [RecipientStatus::PENDING->value, RecipientStatus::QUEUED->value, RecipientStatus::RETRY_SCHEDULED->value])
            ->update(['status' => RecipientStatus::SKIPPED->value, 'next_retry_at' => null]);

        $this->activityLog->log('campaign.stopped', "Stopped campaign '{$campaign->name}'.", $actor, $campaign);

        return $campaign->fresh();
    }

    public function duplicate(Campaign $campaign, ?User $actor = null): Campaign
    {
        $copy = $campaign->replicate([
            'status', 'snapshot_taken_at', 'launched_at', 'paused_at', 'completed_at',
            'stopped_at', 'actual_cost', 'status_reason', 'archived_at',
        ]);
        $copy->name = $campaign->name.' (Copy)';
        $copy->status = CampaignStatus::DRAFT;
        $copy->created_by = $actor?->id;
        $copy->execution_mode = IntegrationSetting::epbx()->mode ?? ExecutionMode::MOCK;
        $copy->save();

        $this->activityLog->log('campaign.duplicated', "Duplicated campaign '{$campaign->name}' as '{$copy->name}'.", $actor, $copy);

        return $copy;
    }

    /**
     * Place an explicitly authorized test call (mock or live).
     */
    public function sendAuthorizedTestCall(
        ?Campaign $campaign,
        string $rawPhone,
        bool $explicitlyAuthorized,
        ?string $customScript = null,
        ?User $actor = null
    ): array {
        if (! $explicitlyAuthorized) {
            throw ValidationException::withMessages([
                'confirm_test_call' => ['You must explicitly authorize placing a test call to this phone number.'],
            ]);
        }

        $phone = PhoneNormalizer::normalizeAndValidate($rawPhone);
        if (! $phone) {
            throw ValidationException::withMessages([
                'phone_number' => ['Please enter a valid Bangladeshi mobile number for the test call.'],
            ]);
        }

        $setting = IntegrationSetting::epbx();
        $mode = $campaign?->execution_mode ?? $setting->mode ?? ExecutionMode::MOCK;

        $script = $customScript ?? $campaign?->voice_script ?? 'Hello from NovoNex NexCall AI test verification call. Press 1 to confirm or 2 to cancel.';
        $resolvedScript = $this->scriptService->resolve($script, null, [
            'student_name' => 'Test Recipient',
            'course_name' => $campaign?->script_context['course_name'] ?? 'NovoNex Course',
            'campaign_name' => $campaign?->name ?? 'Authorized Test Call',
            'organization_name' => config('nexcall.organization_name', 'NovoNex'),
        ], false);

        $rawToken = bin2hex(random_bytes(24));
        $attemptUuid = (string) Str::uuid();

        $attempt = CallAttempt::create([
            'attempt_uuid' => $attemptUuid,
            'campaign_id' => $campaign?->id,
            'attempt_number' => 1,
            'is_test_call' => true,
            'execution_mode' => $mode,
            'phone_number' => $phone,
            'callback_token_hash' => hash('sha256', $rawToken),
            'status' => CallAttemptStatus::SUBMITTING,
            'started_at' => now(),
        ]);

        $webhookBase = rtrim($setting->webhook_base_url ?: config('epbx.webhook_base_url', config('app.url')), '/');
        $payload = [
            'phone_number' => $phone,
            'is_ivr' => $campaign ? $campaign->calling_mode === CallingMode::IVR : true,
            'custom_text' => $resolvedScript,
            'confirm_text' => $campaign?->confirm_message ?? 'Thank you for confirming.',
            'cancel_text' => $campaign?->cancel_message ?? 'Thank you for your response.',
            'custom_audio_url' => $campaign?->custom_audio_url,
            'play_count' => $campaign?->play_count ?? 1,
            'ivr_timeout' => $campaign?->ivr_timeout ?? 10,
            'webhook_url' => "{$webhookBase}/api/webhooks/epbx?attempt_id={$attemptUuid}&token={$rawToken}",
        ];

        $provider = $this->providerFactory->forMode($mode);
        $result = $provider->initiateVerificationCall($setting, $payload);

        $attempt->forceFill([
            'provider_call_id' => $result->providerCallId,
            'http_status' => $result->httpStatus,
            'status' => $result->accepted
                ? CallAttemptStatus::SUBMITTED
                : ($result->ambiguousTimeout ? CallAttemptStatus::RECONCILIATION_REQUIRED : CallAttemptStatus::FAILED),
            'reconciliation_required' => $result->ambiguousTimeout,
            'provider_response_redacted' => $result->responseRedacted,
            'error_message' => $result->errorMessage,
        ])->save();

        if ($result->accepted && $mode === ExecutionMode::LIVE) {
            $setting->forceFill([
                'live_test_call_verified_at' => now(),
                'live_test_call_phone' => $phone,
            ])->save();
        }

        if ($result->accepted && $mode === ExecutionMode::MOCK && $result->immediateMockOutcome !== null) {
            SimulateMockWebhookJob::dispatch($attempt->id, $rawToken, $result->immediateMockOutcome->value);
        }

        $this->activityLog->log(
            'campaign.test_call',
            "Authorized {$mode->value} test call to {$phone}: ".($result->accepted ? 'submitted' : 'failed'),
            $actor,
            $campaign ?? $attempt,
            ['attempt_uuid' => $attemptUuid, 'accepted' => $result->accepted]
        );

        return [
            'accepted' => $result->accepted,
            'mode' => $mode->value,
            'attempt_uuid' => $attemptUuid,
            'provider_call_id' => $result->providerCallId,
            'resolved_script' => $resolvedScript,
            'error' => $result->errorMessage,
        ];
    }

    private function resolveCandidateStudents(array $config): Builder
    {
        $query = Student::query()->whereNull('archived_at');

        $mode = $config['mode'] ?? 'all_eligible';
        $groupIds = array_filter((array) ($config['group_ids'] ?? []));
        $studentIds = array_filter((array) ($config['student_ids'] ?? []));
        $excludeIds = array_filter((array) ($config['exclude_student_ids'] ?? []));

        if ($mode === 'groups' && $groupIds !== []) {
            $query->whereHas('groups', fn (Builder $q) => $q->whereIn('student_groups.id', $groupIds));
        } elseif ($mode === 'individual' && $studentIds !== []) {
            $query->whereIn('id', $studentIds);
        } elseif ($mode === 'combined') {
            $query->where(function (Builder $q) use ($groupIds, $studentIds) {
                if ($groupIds !== []) {
                    $q->orWhereHas('groups', fn (Builder $g) => $g->whereIn('student_groups.id', $groupIds));
                }
                if ($studentIds !== []) {
                    $q->orWhereIn('id', $studentIds);
                }
            });
        }

        $filters = (array) ($config['filters'] ?? []);
        if (! empty($filters['university'])) {
            $query->where('university', $filters['university']);
        }
        if (! empty($filters['department'])) {
            $query->where('department', $filters['department']);
        }
        if (! empty($filters['batch'])) {
            $query->where('batch', $filters['batch']);
        }
        if (! empty($filters['interested_course'])) {
            $query->where('interested_course', $filters['interested_course']);
        }

        if ($excludeIds !== []) {
            $query->whereNotIn('id', $excludeIds);
        }

        return $query->orderBy('id');
    }

    private function validateVoiceInputs(array $data): void
    {
        $validation = $this->scriptService->validateScript(
            (string) ($data['voice_script'] ?? ''),
            $data['confirm_message'] ?? null,
            $data['cancel_message'] ?? null
        );

        if (! $validation['valid']) {
            throw ValidationException::withMessages(['voice_script' => $validation['errors']]);
        }

        if (! empty($data['custom_audio_url'])) {
            $this->scriptService->validateAudioUrl($data['custom_audio_url']);
        }
    }

    private function enforceLiveModeGuardrails(): void
    {
        $setting = IntegrationSetting::epbx();
        $errors = [];

        if (! $setting->hasApiToken()) {
            $errors[] = 'Live ePBX API token is not configured.';
        }

        if ($setting->last_connection_status !== 'ok') {
            $errors[] = 'A successful ePBX connection test is required before launching a live campaign.';
        }

        $webhookBase = (string) ($setting->webhook_base_url ?: config('epbx.webhook_base_url', ''));
        if (! str_starts_with($webhookBase, 'https://') || str_contains($webhookBase, 'localhost') || str_contains($webhookBase, '127.0.0.1')) {
            $errors[] = 'Live mode requires a publicly reachable HTTPS webhook URL (localhost cannot receive ePBX callbacks).';
        }

        if ($setting->live_test_call_verified_at === null) {
            $errors[] = 'At least one authorized live test call must succeed before launching a bulk live campaign.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['live_guardrails' => $errors]);
        }
    }
}
