<?php

namespace App\Services;

use App\Enums\CallAttemptStatus;
use App\Enums\CallOutcome;
use App\Enums\CampaignStatus;
use App\Enums\ExecutionMode;
use App\Enums\FollowUpStatus;
use App\Enums\RecipientStatus;
use App\Models\BalanceSnapshot;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\FollowUpTask;
use App\Models\IntegrationSetting;
use App\Models\Student;
use App\Models\WebhookEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    /**
     * Main dashboard statistics strictly partitioned by execution mode (mock vs live)
     * so simulated data never contaminates live production analytics.
     */
    public function getDashboardStats(?string $range = '30d', ?string $from = null, ?string $to = null, ?string $mode = null): array
    {
        $setting = IntegrationSetting::epbx();
        $activeMode = $mode ?: ($setting->mode?->value ?? ExecutionMode::MOCK->value);
        [$start, $end] = $this->resolveDateRange($range, $from, $to);

        $totalStudents = Student::query()->active()->count();
        $eligibleStudents = Student::query()->marketingEligible()->count();

        $campaignsQuery = Campaign::query()
            ->active()
            ->where('execution_mode', $activeMode);

        $activeCampaigns = (clone $campaignsQuery)
            ->whereIn('status', [CampaignStatus::RUNNING->value, CampaignStatus::SCHEDULED->value])
            ->count();

        $campaignIdsInMode = (clone $campaignsQuery)->pluck('id');

        $attemptsQuery = CallAttempt::query()
            ->where('execution_mode', $activeMode)
            ->where('is_test_call', false)
            ->whereBetween('created_at', [$start, $end]);

        $totalCallsAttempted = (clone $attemptsQuery)->count();

        $recipientsQuery = CampaignRecipient::query()
            ->whereIn('campaign_id', $campaignIdsInMode)
            ->where('is_excluded', false)
            ->whereBetween('created_at', [$start, $end]);

        $totalEligibleRecipients = (clone $recipientsQuery)->count();
        $uniqueAttemptedRecipients = (clone $recipientsQuery)->where('attempts_count', '>', 0)->count();

        $confirmedCount = (clone $recipientsQuery)->where('final_outcome', CallOutcome::CONFIRMED->value)->count();
        $cancelledCount = (clone $recipientsQuery)->where('final_outcome', CallOutcome::CANCELLED->value)->count();
        $answeredOutcomes = [
            CallOutcome::CONFIRMED->value,
            CallOutcome::CANCELLED->value,
            CallOutcome::NO_RESPONSE->value,
            CallOutcome::INVALID_INPUT->value,
            CallOutcome::BROADCAST_COMPLETED->value,
        ];
        $verifiedAnsweredCount = (clone $recipientsQuery)->whereIn('final_outcome', $answeredOutcomes)->count();

        // Exact denominator definitions from Section 20 (zero-division safe -> null = Unavailable)
        $answerRate = $uniqueAttemptedRecipients > 0
            ? round(($verifiedAnsweredCount / $uniqueAttemptedRecipients) * 100, 2)
            : null;

        $confirmationRate = $totalEligibleRecipients > 0
            ? round(($confirmedCount / $totalEligibleRecipients) * 100, 2)
            : null;

        $responseRate = $uniqueAttemptedRecipients > 0
            ? round((($confirmedCount + $cancelledCount) / $uniqueAttemptedRecipients) * 100, 2)
            : null;

        $latestBalance = BalanceSnapshot::query()
            ->where('mode', $activeMode)
            ->latest('fetched_at')
            ->first();

        // Charts
        $dailyCallActivity = $this->buildDailyCallActivity($activeMode, $start, $end);
        $campaignComparison = $this->buildCampaignComparison($activeMode, $start, $end);
        $outcomeDistribution = $this->buildOutcomeDistribution($campaignIdsInMode->all(), $start, $end);
        $funnel = [
            ['stage' => 'Eligible Contacts', 'count' => $totalEligibleRecipients],
            ['stage' => 'Attempted Recipients', 'count' => $uniqueAttemptedRecipients],
            ['stage' => 'Verified Answered', 'count' => $verifiedAnsweredCount],
            ['stage' => 'Confirmed Interest (Press 1)', 'count' => $confirmedCount],
        ];

        // Operational health widgets
        $pendingJobsCount = DB::table('jobs')->count();
        $failedJobsCount = DB::table('failed_jobs')->count();
        $staleAttemptsCount = CallAttempt::query()
            ->where('execution_mode', $activeMode)
            ->where('status', CallAttemptStatus::STALE->value)
            ->count();

        return [
            'mode' => $activeMode,
            'is_simulated' => $activeMode === ExecutionMode::MOCK->value,
            'date_range' => [
                'preset' => $range,
                'from' => $start->toIso8601String(),
                'to' => $end->toIso8601String(),
            ],
            'summary' => [
                'total_students' => $totalStudents,
                'eligible_students' => $eligibleStudents,
                'active_campaigns' => $activeCampaigns,
                'total_calls_attempted' => $totalCallsAttempted,
                'unique_eligible_recipients' => $totalEligibleRecipients,
                'unique_attempted_recipients' => $uniqueAttemptedRecipients,
                'confirmed_interest' => $confirmedCount,
                'cancelled' => $cancelledCount,
                'answer_rate' => $answerRate,
                'confirmation_rate' => $confirmationRate,
                'response_rate' => $responseRate,
                'wallet_balance' => $latestBalance?->global_balance !== null ? (float) $latestBalance->global_balance : null,
                'ip_balance' => $latestBalance?->ip_balance !== null ? (float) $latestBalance->ip_balance : null,
                'wallet_currency' => $latestBalance?->currency ?? config('nexcall.currency', 'BDT'),
                'wallet_last_synced_at' => $latestBalance?->fetched_at?->toIso8601String(),
                'wallet_error' => $latestBalance?->status === 'error' ? $latestBalance->error_message : null,
                'rate_explanations' => [
                    'answer_rate' => 'Verified answered unique recipients / Unique attempted recipients × 100',
                    'confirmation_rate' => 'Unique confirmed recipients (Press 1) / Total eligible recipients × 100',
                    'response_rate' => 'Unique recipients with valid keypad input (1 or 2) / Unique attempted recipients × 100',
                ],
            ],
            'charts' => [
                'daily_call_activity' => $dailyCallActivity,
                'confirmed_vs_cancelled' => [
                    ['name' => 'Confirmed (Press 1)', 'value' => $confirmedCount, 'color' => '#16A34A'],
                    ['name' => 'Cancelled (Press 2)', 'value' => $cancelledCount, 'color' => '#DC2626'],
                ],
                'campaign_comparison' => $campaignComparison,
                'outcome_distribution' => $outcomeDistribution,
                'funnel' => $funnel,
            ],
            'health' => [
                'queue_connection' => config('queue.default'),
                'pending_jobs' => $pendingJobsCount,
                'failed_jobs' => $failedJobsCount,
                'stale_attempts' => $staleAttemptsCount,
                'integration_mode' => $setting->mode?->value ?? 'mock',
                'last_connection_status' => $setting->last_connection_status ?? ($setting->mode === ExecutionMode::MOCK ? 'mock_ready' : 'untested'),
                'last_connection_tested_at' => $setting->last_connection_tested_at?->toIso8601String(),
                'last_connection_error' => $setting->last_connection_error,
                'last_webhook_received_at' => $setting->last_webhook_received_at?->toIso8601String(),
                'recent_webhook_failures' => WebhookEvent::query()
                    ->where('processing_status', 'rejected')
                    ->where('received_at', '>=', now()->subDay())
                    ->count(),
            ],
        ];
    }

    /**
     * Detailed campaign-specific analytics with exact Section 20 definitions.
     */
    public function getCampaignAnalytics(Campaign $campaign): array
    {
        $baseRecipients = $campaign->recipients();
        $eligibleQuery = (clone $baseRecipients)->where('is_excluded', false);

        $uniqueTargeted = (clone $baseRecipients)->count() ?: $campaign->total_targeted_count;
        $eligibleRecipients = (clone $eligibleQuery)->count() ?: $campaign->eligible_recipients_count;
        $uniqueAttempted = (clone $eligibleQuery)->where('attempts_count', '>', 0)->count();
        $totalCallAttempts = $campaign->callAttempts()->where('is_test_call', false)->count();

        $outcomeCounts = (clone $eligibleQuery)
            ->select('final_outcome', DB::raw('COUNT(*) as total'))
            ->whereNotNull('final_outcome')
            ->groupBy('final_outcome')
            ->pluck('total', 'final_outcome')
            ->all();

        $confirmed = (int) ($outcomeCounts[CallOutcome::CONFIRMED->value] ?? 0);
        $cancelled = (int) ($outcomeCounts[CallOutcome::CANCELLED->value] ?? 0);
        $noAnswer = (int) ($outcomeCounts[CallOutcome::NO_ANSWER->value] ?? 0);
        $noResponse = (int) ($outcomeCounts[CallOutcome::NO_RESPONSE->value] ?? 0);
        $busy = (int) ($outcomeCounts[CallOutcome::BUSY->value] ?? 0);
        $failed = (int) ($outcomeCounts[CallOutcome::FAILED->value] ?? 0);
        $carrierCancelled = (int) ($outcomeCounts[CallOutcome::CARRIER_CANCELLED->value] ?? 0);
        $invalidInput = (int) ($outcomeCounts[CallOutcome::INVALID_INPUT->value] ?? 0);
        $broadcastCompleted = (int) ($outcomeCounts[CallOutcome::BROADCAST_COMPLETED->value] ?? 0);
        $requiresReview = (int) ($outcomeCounts[CallOutcome::REQUIRES_REVIEW->value] ?? 0);

        $pending = (clone $eligibleQuery)
            ->whereIn('status', [
                RecipientStatus::PENDING->value,
                RecipientStatus::QUEUED->value,
                RecipientStatus::CALLING->value,
                RecipientStatus::RETRY_SCHEDULED->value,
            ])->count();

        $answeredRecipients = $confirmed + $cancelled + $noResponse + $invalidInput + $broadcastCompleted;

        $confirmationRate = $eligibleRecipients > 0
            ? round(($confirmed / $eligibleRecipients) * 100, 2)
            : null;

        $responseRate = $uniqueAttempted > 0
            ? round((($confirmed + $cancelled) / $uniqueAttempted) * 100, 2)
            : null;

        $answerRate = $uniqueAttempted > 0
            ? round(($answeredRecipients / $uniqueAttempted) * 100, 2)
            : null;

        $totalDurationSeconds = (int) $campaign->callAttempts()->where('is_test_call', false)->sum('duration_seconds');
        $actualCost = $campaign->callAttempts()->where('is_test_call', false)->whereNotNull('actual_cost')->sum('actual_cost');
        $hasActualCost = $campaign->callAttempts()->where('is_test_call', false)->whereNotNull('actual_cost')->exists();
        $verifiedCost = $hasActualCost ? round((float) $actualCost, 4) : null;

        $costPerConfirmedLead = ($verifiedCost !== null && $confirmed > 0)
            ? round($verifiedCost / $confirmed, 4)
            : null;

        $followUpTotal = FollowUpTask::query()->where('campaign_id', $campaign->id)->count();
        $followUpConverted = FollowUpTask::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', [FollowUpStatus::CONTACTED->value, FollowUpStatus::INTERESTED->value, FollowUpStatus::ENROLLED->value])
            ->count();
        $recordedEnrollments = FollowUpTask::query()
            ->where('campaign_id', $campaign->id)
            ->where('status', FollowUpStatus::ENROLLED->value)
            ->count();

        $completedRecipients = max(0, $eligibleRecipients - $pending);
        $progressPercent = $eligibleRecipients > 0 ? round(($completedRecipients / $eligibleRecipients) * 100, 1) : 0.0;

        return [
            'campaign_id' => $campaign->id,
            'campaign_name' => $campaign->name,
            'execution_mode' => $campaign->execution_mode->value,
            'is_simulated' => $campaign->execution_mode === ExecutionMode::MOCK,
            'status' => $campaign->status->value,
            'progress_percent' => $progressPercent,
            'metrics' => [
                'unique_targeted_students' => $uniqueTargeted,
                'eligible_recipients' => $eligibleRecipients,
                'excluded_recipients' => $campaign->excluded_recipients_count,
                'unique_attempted_recipients' => $uniqueAttempted,
                'total_call_attempts' => $totalCallAttempts,
                'answered_recipients' => $answeredRecipients,
                'confirmed_recipients' => $confirmed,
                'cancelled_recipients' => $cancelled,
                'no_answer_recipients' => $noAnswer,
                'no_response_recipients' => $noResponse,
                'busy_recipients' => $busy,
                'failed_recipients' => $failed,
                'carrier_cancelled_recipients' => $carrierCancelled,
                'invalid_input_recipients' => $invalidInput,
                'broadcast_completed_recipients' => $broadcastCompleted,
                'requires_review_recipients' => $requiresReview,
                'pending_recipients' => $pending,
                'follow_up_leads' => $followUpTotal,
                'follow_up_conversions' => $followUpConverted,
                'recorded_enrollments' => $recordedEnrollments,
                'total_call_minutes' => round($totalDurationSeconds / 60, 2),
                'estimated_cost' => $campaign->estimated_cost !== null ? (float) $campaign->estimated_cost : null,
                'actual_cost' => $verifiedCost,
                'confirmation_rate' => $confirmationRate,
                'response_rate' => $responseRate,
                'answer_rate' => $answerRate,
                'cost_per_confirmed_lead' => $costPerConfirmedLead,
            ],
            'outcome_breakdown' => [
                ['outcome' => 'CONFIRMED', 'label' => 'Confirmed (Press 1)', 'count' => $confirmed],
                ['outcome' => 'CANCELLED', 'label' => 'Cancelled (Press 2)', 'count' => $cancelled],
                ['outcome' => 'NO_RESPONSE', 'label' => 'No Keypad Response', 'count' => $noResponse],
                ['outcome' => 'NO_ANSWER', 'label' => 'No Answer', 'count' => $noAnswer],
                ['outcome' => 'BUSY', 'label' => 'Busy', 'count' => $busy],
                ['outcome' => 'FAILED', 'label' => 'Failed', 'count' => $failed],
                ['outcome' => 'CARRIER_CANCELLED', 'label' => 'Carrier Cancelled', 'count' => $carrierCancelled],
                ['outcome' => 'INVALID_INPUT', 'label' => 'Invalid Keypress', 'count' => $invalidInput],
                ['outcome' => 'BROADCAST_COMPLETED', 'label' => 'Broadcast Completed', 'count' => $broadcastCompleted],
                ['outcome' => 'REQUIRES_REVIEW', 'label' => 'Requires Review', 'count' => $requiresReview],
            ],
        ];
    }

    private function buildDailyCallActivity(string $mode, Carbon $start, Carbon $end): array
    {
        $rows = CallAttempt::query()
            ->where('execution_mode', $mode)
            ->where('is_test_call', false)
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at', 'normalized_outcome']);

        $byDate = [];
        foreach ($rows as $row) {
            $day = $row->created_at->timezone(config('nexcall.timezone', 'Asia/Dhaka'))->format('Y-m-d');
            if (! isset($byDate[$day])) {
                $byDate[$day] = ['date' => $day, 'attempts' => 0, 'confirmed' => 0, 'cancelled' => 0, 'unanswered' => 0];
            }
            $byDate[$day]['attempts']++;
            if ($row->normalized_outcome === CallOutcome::CONFIRMED) {
                $byDate[$day]['confirmed']++;
            } elseif ($row->normalized_outcome === CallOutcome::CANCELLED) {
                $byDate[$day]['cancelled']++;
            } elseif (in_array($row->normalized_outcome, [CallOutcome::NO_ANSWER, CallOutcome::BUSY, CallOutcome::FAILED], true)) {
                $byDate[$day]['unanswered']++;
            }
        }

        ksort($byDate);

        return array_values($byDate);
    }

    private function buildCampaignComparison(string $mode, Carbon $start, Carbon $end): array
    {
        return Campaign::query()
            ->active()
            ->where('execution_mode', $mode)
            ->whereBetween('created_at', [$start, $end])
            ->latest()
            ->limit(8)
            ->get()
            ->map(function (Campaign $c) {
                $eligible = $c->recipients()->where('is_excluded', false)->count();
                $confirmed = $c->recipients()->where('final_outcome', CallOutcome::CONFIRMED->value)->count();
                $cancelled = $c->recipients()->where('final_outcome', CallOutcome::CANCELLED->value)->count();
                $noAnswer = $c->recipients()->where('final_outcome', CallOutcome::NO_ANSWER->value)->count();

                return [
                    'id' => $c->id,
                    'name' => mb_strimwidth($c->name, 0, 26, '…'),
                    'eligible' => $eligible,
                    'confirmed' => $confirmed,
                    'cancelled' => $cancelled,
                    'no_answer' => $noAnswer,
                    'confirmation_rate' => $eligible > 0 ? round(($confirmed / $eligible) * 100, 1) : 0,
                ];
            })
            ->values()
            ->all();
    }

    private function buildOutcomeDistribution(array $campaignIds, Carbon $start, Carbon $end): array
    {
        if ($campaignIds === []) {
            return [];
        }

        $counts = CampaignRecipient::query()
            ->whereIn('campaign_id', $campaignIds)
            ->where('is_excluded', false)
            ->whereNotNull('final_outcome')
            ->whereBetween('created_at', [$start, $end])
            ->select('final_outcome', DB::raw('COUNT(*) as total'))
            ->groupBy('final_outcome')
            ->pluck('total', 'final_outcome')
            ->all();

        $palette = [
            'CONFIRMED' => '#16A34A',
            'CANCELLED' => '#DC2626',
            'NO_RESPONSE' => '#D97706',
            'NO_ANSWER' => '#64748B',
            'BUSY' => '#F59E0B',
            'FAILED' => '#991B1B',
            'CARRIER_CANCELLED' => '#94A3B8',
            'INVALID_INPUT' => '#A855F7',
            'BROADCAST_COMPLETED' => '#6366F1',
            'REQUIRES_REVIEW' => '#EA580C',
        ];

        $result = [];
        foreach ($counts as $outcome => $total) {
            $result[] = [
                'name' => str_replace('_', ' ', (string) $outcome),
                'outcome' => (string) $outcome,
                'value' => (int) $total,
                'color' => $palette[$outcome] ?? '#6366F1',
            ];
        }

        return $result;
    }

    public function resolveDateRange(?string $range, ?string $from, ?string $to): array
    {
        $tz = config('nexcall.timezone', 'Asia/Dhaka');
        $now = Carbon::now($tz);

        if ($range === 'custom' && $from && $to) {
            return [
                Carbon::parse($from, $tz)->startOfDay(),
                Carbon::parse($to, $tz)->endOfDay(),
            ];
        }

        return match ($range) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'all' => [Carbon::create(2020, 1, 1, 0, 0, 0, $tz), $now->copy()->endOfDay()],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        };
    }
}
