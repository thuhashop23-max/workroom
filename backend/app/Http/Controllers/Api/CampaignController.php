<?php

namespace App\Http\Controllers\Api;

use App\Enums\CallingMode;
use App\Enums\CampaignType;
use App\Enums\ExecutionMode;
use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Services\ActivityLogService;
use App\Services\AnalyticsService;
use App\Services\CampaignService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CampaignController extends Controller
{
    public function __construct(
        private readonly CampaignService $campaignService,
        private readonly AnalyticsService $analytics,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Campaign::query()
            ->active()
            ->with(['creator:id,name', 'voiceTemplate:id,name'])
            ->withCount([
                'recipients as eligible_count' => fn ($q) => $q->where('is_excluded', false),
                'recipients as attempted_count' => fn ($q) => $q->where('is_excluded', false)->where('attempts_count', '>', 0),
                'recipients as confirmed_count' => fn ($q) => $q->where('final_outcome', 'CONFIRMED'),
                'recipients as cancelled_count' => fn ($q) => $q->where('final_outcome', 'CANCELLED'),
                'callAttempts as total_attempts_count' => fn ($q) => $q->where('is_test_call', false),
            ]);

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where('name', 'like', "%{$search}%");
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }
        if ($mode = $request->query('execution_mode')) {
            $query->where('execution_mode', $mode);
        }

        $paginator = $query->latest()->paginate(min(100, max(5, (int) $request->query('per_page', 15))));

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function estimateAudience(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'audience_config' => ['required', 'array'],
            'max_recipients' => ['nullable', 'integer', 'min:1'],
        ]);

        $estimate = $this->campaignService->estimateAudience(
            $validated['audience_config'],
            $validated['max_recipients'] ?? null
        );

        return response()->json([
            'success' => true,
            'data' => $estimate,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', 'in:'.implode(',', CampaignType::values())],
            'description' => ['nullable', 'string', 'max:2000'],
            'execution_mode' => ['nullable', 'in:'.implode(',', ExecutionMode::values())],
            'calling_mode' => ['required', 'in:'.implode(',', CallingMode::values())],
            'language' => ['required', 'in:bn,en'],
            'voice_template_id' => ['nullable', 'integer', 'exists:voice_templates,id'],
            'voice_script' => ['required', 'string', 'max:2000'],
            'confirm_message' => ['nullable', 'string', 'max:1000'],
            'cancel_message' => ['nullable', 'string', 'max:1000'],
            'custom_audio_url' => ['nullable', 'url', 'max:500'],
            'key_1_label' => ['nullable', 'string', 'max:80'],
            'key_2_label' => ['nullable', 'string', 'max:80'],
            'play_count' => ['nullable', 'integer', 'min:1', 'max:3'],
            'ivr_timeout' => ['nullable', 'integer', 'min:3', 'max:30'],
            'audience_config' => ['required', 'array'],
            'script_context' => ['nullable', 'array'],
            'scheduled_at' => ['nullable', 'date'],
            'calling_window_start' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'calling_window_end' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'retry_enabled' => ['sometimes', 'boolean'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:5'],
            'retry_delay_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'retry_outcomes' => ['nullable', 'array'],
            'calls_per_minute' => ['nullable', 'integer', 'min:1', 'max:120'],
            'concurrent_call_limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'max_recipients' => ['nullable', 'integer', 'min:1'],
            'budget_limit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $campaign = $this->campaignService->create($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Campaign draft created. Review and confirm explicitly to launch.',
            'data' => $campaign,
        ], 201);
    }

    public function show(Campaign $campaign): JsonResponse
    {
        $campaign->load(['creator:id,name', 'voiceTemplate:id,name']);

        return response()->json([
            'success' => true,
            'data' => [
                'campaign' => $campaign,
                'analytics' => $this->analytics->getCampaignAnalytics($campaign),
            ],
        ]);
    }

    public function update(Request $request, Campaign $campaign): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:180'],
            'type' => ['sometimes', 'required', 'in:'.implode(',', CampaignType::values())],
            'description' => ['nullable', 'string', 'max:2000'],
            'calling_mode' => ['sometimes', 'required', 'in:'.implode(',', CallingMode::values())],
            'language' => ['sometimes', 'required', 'in:bn,en'],
            'voice_template_id' => ['nullable', 'integer', 'exists:voice_templates,id'],
            'voice_script' => ['sometimes', 'required', 'string', 'max:2000'],
            'confirm_message' => ['nullable', 'string', 'max:1000'],
            'cancel_message' => ['nullable', 'string', 'max:1000'],
            'custom_audio_url' => ['nullable', 'url', 'max:500'],
            'key_1_label' => ['nullable', 'string', 'max:80'],
            'key_2_label' => ['nullable', 'string', 'max:80'],
            'play_count' => ['nullable', 'integer', 'min:1', 'max:3'],
            'ivr_timeout' => ['nullable', 'integer', 'min:3', 'max:30'],
            'audience_config' => ['nullable', 'array'],
            'script_context' => ['nullable', 'array'],
            'scheduled_at' => ['nullable', 'date'],
            'calling_window_start' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'calling_window_end' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'retry_enabled' => ['sometimes', 'boolean'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:5'],
            'retry_delay_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'retry_outcomes' => ['nullable', 'array'],
            'calls_per_minute' => ['nullable', 'integer', 'min:1', 'max:120'],
            'concurrent_call_limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'max_recipients' => ['nullable', 'integer', 'min:1'],
            'budget_limit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $updated = $this->campaignService->updateDraft($campaign, $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Campaign updated.',
            'data' => $updated,
        ]);
    }

    public function destroy(Request $request, Campaign $campaign): JsonResponse
    {
        $campaign->update(['archived_at' => now()]);
        $this->activityLog->log('campaign.archived', "Archived campaign '{$campaign->name}'.", $request->user(), $campaign);

        return response()->json([
            'success' => true,
            'message' => 'Campaign archived.',
        ]);
    }

    public function testCall(Request $request, Campaign $campaign): JsonResponse
    {
        $validated = $request->validate([
            'phone_number' => ['required', 'string', 'max:25'],
            'confirm_test_call' => ['required', 'boolean'],
        ]);

        $result = $this->campaignService->sendAuthorizedTestCall(
            $campaign,
            $validated['phone_number'],
            (bool) $validated['confirm_test_call'],
            null,
            $request->user()
        );

        return response()->json([
            'success' => $result['accepted'],
            'message' => $result['accepted']
                ? 'Authorized test call submitted.'
                : ($result['error'] ?? 'Test call failed.'),
            'data' => $result,
        ], $result['accepted'] ? 200 : 422);
    }

    public function launch(Request $request, Campaign $campaign): JsonResponse
    {
        $validated = $request->validate([
            'confirm_launch' => ['required', 'boolean'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $launched = $this->campaignService->launch(
            $campaign,
            (bool) $validated['confirm_launch'],
            $validated['scheduled_at'] ?? null,
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => $launched->status->value === 'scheduled'
                ? 'Campaign scheduled successfully.'
                : 'Campaign launched. Call attempts queued for background processing.',
            'data' => $launched,
        ]);
    }

    public function pause(Request $request, Campaign $campaign): JsonResponse
    {
        $updated = $this->campaignService->pause($campaign, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Campaign paused. No new calls will be dispatched.',
            'data' => $updated,
        ]);
    }

    public function resume(Request $request, Campaign $campaign): JsonResponse
    {
        $updated = $this->campaignService->resume($campaign, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Campaign resumed.',
            'data' => $updated,
        ]);
    }

    public function stop(Request $request, Campaign $campaign): JsonResponse
    {
        $updated = $this->campaignService->stop($campaign, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Campaign stopped. Pending future calls cancelled.',
            'data' => $updated,
        ]);
    }

    public function duplicate(Request $request, Campaign $campaign): JsonResponse
    {
        $copy = $this->campaignService->duplicate($campaign, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Campaign duplicated as draft.',
            'data' => $copy,
        ], 201);
    }

    public function analytics(Campaign $campaign): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->analytics->getCampaignAnalytics($campaign),
        ]);
    }

    public function recipients(Request $request, Campaign $campaign): JsonResponse
    {
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $query = $campaign->recipients()->with('student:id,full_name,university,department');

        if ($outcome = $request->query('outcome')) {
            $query->where('final_outcome', $outcome);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('student_name_snapshot', 'like', "%{$search}%")
                    ->orWhere('normalized_phone', 'like', "%{$search}%");
            });
        }

        $paginator = $query->orderBy('id')->paginate(25);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn ($r) => [
                'id' => $r->id,
                'student_id' => $r->student_id,
                'student_name' => $r->student_name_snapshot,
                'phone_number' => $mask ? PhoneNormalizer::mask($r->normalized_phone) : $r->normalized_phone,
                'status' => $r->status?->value,
                'final_outcome' => $r->final_outcome?->value,
                'dtmf_digit' => $r->dtmf_digit,
                'attempts_count' => $r->attempts_count,
                'is_excluded' => $r->is_excluded,
                'exclusion_reason' => $r->exclusion_reason,
                'last_attempt_at' => $r->last_attempt_at?->timezone($tz)?->toIso8601String(),
                'responded_at' => $r->responded_at?->timezone($tz)?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function export(Request $request, Campaign $campaign): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $filter = $request->query('filter', 'all');
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();

        $query = $campaign->recipients()->where('is_excluded', false);
        if ($filter === 'confirmed') {
            $query->where('final_outcome', 'CONFIRMED');
        } elseif ($filter === 'cancelled') {
            $query->where('final_outcome', 'CANCELLED');
        } elseif ($filter === 'no_answer') {
            $query->where('final_outcome', 'NO_ANSWER');
        }

        $rows = $query->orderBy('id')->get()->map(fn ($r) => [
            $r->student_name_snapshot,
            $mask ? PhoneNormalizer::mask($r->normalized_phone) : $r->normalized_phone,
            $r->status?->value ?? '',
            $r->final_outcome?->value ?? '',
            $r->dtmf_digit ?? '',
            $r->attempts_count,
            $r->responded_at?->timezone(config('nexcall.timezone', 'Asia/Dhaka'))?->toDateTimeString() ?? '',
        ])->all();

        $headings = ['Student Name', 'Mobile Number', 'Status', 'Final Outcome', 'DTMF Digit', 'Attempts', 'Responded At (Asia/Dhaka)'];
        $writerType = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;

        $this->activityLog->log('campaign.exported', "Exported campaign '{$campaign->name}' ({$filter}) as {$format}.", $request->user(), $campaign);

        return Excel::download(new ArrayExport($headings, $rows), "campaign-{$campaign->id}-{$filter}.{$format}", $writerType);
    }
}
