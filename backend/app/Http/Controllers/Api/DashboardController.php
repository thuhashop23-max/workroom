<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\FollowUpTask;
use App\Models\IntegrationSetting;
use App\Services\AnalyticsService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    public function stats(Request $request): JsonResponse
    {
        $data = $this->analytics->getDashboardStats(
            range: $request->query('range', '30d'),
            from: $request->query('from'),
            to: $request->query('to'),
            mode: $request->query('mode')
        );

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function activity(Request $request): JsonResponse
    {
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $mode = $request->query('mode') ?: (IntegrationSetting::epbx()->mode?->value ?? 'mock');
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $recentCampaigns = Campaign::query()
            ->active()
            ->where('execution_mode', $mode)
            ->withCount([
                'recipients as eligible_count' => fn ($q) => $q->where('is_excluded', false),
                'recipients as confirmed_count' => fn ($q) => $q->where('final_outcome', 'CONFIRMED'),
                'recipients as cancelled_count' => fn ($q) => $q->where('final_outcome', 'CANCELLED'),
            ])
            ->latest()
            ->limit(6)
            ->get()
            ->map(fn (Campaign $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type?->value,
                'status' => $c->status?->value,
                'execution_mode' => $c->execution_mode?->value,
                'eligible_count' => $c->eligible_count,
                'confirmed_count' => $c->confirmed_count,
                'cancelled_count' => $c->cancelled_count,
                'launched_at' => $c->launched_at?->timezone($tz)?->toIso8601String(),
                'created_at' => $c->created_at?->timezone($tz)?->toIso8601String(),
            ]);

        $recentCalls = CallAttempt::query()
            ->where('execution_mode', $mode)
            ->with(['student:id,full_name', 'campaign:id,name'])
            ->latest('started_at')
            ->limit(10)
            ->get()
            ->map(fn (CallAttempt $a) => [
                'id' => $a->id,
                'attempt_uuid' => $a->attempt_uuid,
                'student_name' => $a->student?->full_name ?? ($a->is_test_call ? 'Test Call' : 'Student'),
                'phone_number' => $mask ? PhoneNormalizer::mask($a->phone_number) : $a->phone_number,
                'campaign_name' => $a->campaign?->name ?? 'Test Call',
                'attempt_number' => $a->attempt_number,
                'status' => $a->status?->value,
                'normalized_outcome' => $a->normalized_outcome?->value,
                'dtmf_digit' => $a->dtmf_digit,
                'started_at' => $a->started_at?->timezone($tz)?->toIso8601String(),
            ]);

        $followUpsQuery = FollowUpTask::query()
            ->with(['student:id,full_name,mobile_number', 'campaign:id,name', 'assignee:id,name'])
            ->whereNotIn('status', ['enrolled', 'not_interested', 'closed']);

        if ($request->user()?->hasRole('follow_up_agent') && ! $request->user()?->hasRole(['super_admin', 'campaign_manager'])) {
            $followUpsQuery->where('assigned_to', $request->user()->id);
        }

        $todayFollowUps = $followUpsQuery
            ->orderByRaw('CASE WHEN next_follow_up_at IS NULL THEN 1 ELSE 0 END, next_follow_up_at ASC')
            ->limit(8)
            ->get()
            ->map(fn (FollowUpTask $t) => [
                'id' => $t->id,
                'student_name' => $t->student?->full_name,
                'phone_number' => $mask ? PhoneNormalizer::mask($t->student?->mobile_number) : $t->student?->mobile_number,
                'campaign_name' => $t->campaign?->name,
                'assignee_name' => $t->assignee?->name,
                'status' => $t->status?->value,
                'priority' => $t->priority,
                'next_follow_up_at' => $t->next_follow_up_at?->timezone($tz)?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'recent_campaigns' => $recentCampaigns,
                'recent_calls' => $recentCalls,
                'todays_follow_ups' => $todayFollowUps,
            ],
        ]);
    }
}
