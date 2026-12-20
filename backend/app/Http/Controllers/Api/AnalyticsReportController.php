<?php

namespace App\Http\Controllers\Api;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\FollowUpTask;
use App\Models\IntegrationSetting;
use App\Services\AnalyticsService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalyticsReportController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    public function overview(Request $request): JsonResponse
    {
        $dashboard = $this->analytics->getDashboardStats(
            range: $request->query('range', '30d'),
            from: $request->query('from'),
            to: $request->query('to'),
            mode: $request->query('mode')
        );

        $mode = $dashboard['mode'];
        $campaigns = Campaign::query()
            ->active()
            ->where('execution_mode', $mode)
            ->latest()
            ->limit(25)
            ->get()
            ->map(fn (Campaign $c) => $this->analytics->getCampaignAnalytics($c));

        return response()->json([
            'success' => true,
            'data' => [
                'dashboard' => $dashboard,
                'campaigns' => $campaigns,
            ],
        ]);
    }

    public function exportReport(Request $request): BinaryFileResponse
    {
        $type = $request->query('report_type', 'confirmed'); // confirmed, cancelled, no_answer, followup, all
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $mode = $request->query('mode') ?: (IntegrationSetting::epbx()->mode?->value ?? 'mock');
        $campaignId = $request->query('campaign_id');
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        [$start, $end] = $this->analytics->resolveDateRange(
            $request->query('range', '30d'),
            $request->query('from'),
            $request->query('to')
        );

        $writerType = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;

        if ($type === 'followup') {
            $tasks = FollowUpTask::query()
                ->with(['student', 'campaign', 'assignee'])
                ->whereHas('campaign', fn ($q) => $q->where('execution_mode', $mode))
                ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId))
                ->whereBetween('created_at', [$start, $end])
                ->get();

            $headings = ['Lead ID', 'Student', 'Phone', 'Campaign', 'Assigned To', 'Status', 'Next Follow-up', 'Enrolled At'];
            $rows = $tasks->map(fn ($t) => [
                $t->id,
                $t->student?->full_name ?? '',
                $mask ? PhoneNormalizer::mask($t->student?->mobile_number) : ($t->student?->mobile_number ?? ''),
                $t->campaign?->name ?? '',
                $t->assignee?->name ?? 'Unassigned',
                $t->status?->value ?? '',
                $t->next_follow_up_at?->timezone($tz)?->toDateTimeString() ?? '',
                $t->enrolled_at?->timezone($tz)?->toDateTimeString() ?? '',
            ])->all();

            return Excel::download(new ArrayExport($headings, $rows), "nexcall-report-followup.{$format}", $writerType);
        }

        $query = CampaignRecipient::query()
            ->with('campaign:id,name,execution_mode')
            ->where('is_excluded', false)
            ->whereHas('campaign', fn ($q) => $q->where('execution_mode', $mode))
            ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId))
            ->whereBetween('created_at', [$start, $end]);

        if ($type === 'confirmed') {
            $query->where('final_outcome', 'CONFIRMED');
        } elseif ($type === 'cancelled') {
            $query->where('final_outcome', 'CANCELLED');
        } elseif ($type === 'no_answer') {
            $query->where('final_outcome', 'NO_ANSWER');
        }

        $headings = ['Campaign', 'Mode', 'Student Name', 'Phone Number', 'Status', 'Outcome', 'DTMF Digit', 'Attempts', 'Responded At'];
        $rows = $query->get()->map(fn ($r) => [
            $r->campaign?->name ?? '',
            $r->campaign?->execution_mode?->value ?? '',
            $r->student_name_snapshot,
            $mask ? PhoneNormalizer::mask($r->normalized_phone) : $r->normalized_phone,
            $r->status?->value ?? '',
            $r->final_outcome?->value ?? '',
            $r->dtmf_digit ?? '',
            $r->attempts_count,
            $r->responded_at?->timezone($tz)?->toDateTimeString() ?? '',
        ])->all();

        return Excel::download(new ArrayExport($headings, $rows), "nexcall-report-{$type}.{$format}", $writerType);
    }
}
