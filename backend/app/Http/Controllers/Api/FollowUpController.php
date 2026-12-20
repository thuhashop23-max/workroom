<?php

namespace App\Http\Controllers\Api;

use App\Enums\FollowUpStatus;
use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\FollowUpNote;
use App\Models\FollowUpTask;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FollowUpController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $mask = (bool) $user?->shouldMaskPhoneNumbers();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $query = FollowUpTask::query()
            ->with([
                'student:id,full_name,mobile_number,email,university,department,interested_course',
                'campaign:id,name,type,execution_mode',
                'assignee:id,name,email',
                'notes.author:id,name',
            ]);

        // Follow-up agents without manager/admin privileges see only assigned leads
        if ($user->hasRole('follow_up_agent') && ! $user->hasRole(['super_admin', 'campaign_manager'])) {
            $query->where('assigned_to', $user->id);
        } elseif ($assignedTo = $request->query('assigned_to')) {
            if ($assignedTo === 'unassigned') {
                $query->whereNull('assigned_to');
            } else {
                $query->where('assigned_to', (int) $assignedTo);
            }
        }

        if ($campaignId = $request->query('campaign_id')) {
            $query->where('campaign_id', (int) $campaignId);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($due = $request->query('due')) {
            if ($due === 'overdue') {
                $query->whereNotNull('next_follow_up_at')
                    ->where('next_follow_up_at', '<', now())
                    ->whereNotIn('status', ['enrolled', 'not_interested', 'closed']);
            } elseif ($due === 'today') {
                $query->whereDate('next_follow_up_at', now()->timezone($tz)->toDateString());
            } elseif ($due === 'upcoming') {
                $query->where('next_follow_up_at', '>=', now());
            }
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->whereHas('student', function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('mobile_number', 'like', "%{$search}%");
            });
        }

        $paginator = $query->latest()->paginate(25);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (FollowUpTask $t) => [
                'id' => $t->id,
                'campaign_id' => $t->campaign_id,
                'campaign_name' => $t->campaign?->name,
                'execution_mode' => $t->campaign?->execution_mode?->value,
                'student_id' => $t->student_id,
                'student' => $t->student ? [
                    'id' => $t->student->id,
                    'full_name' => $t->student->full_name,
                    'mobile_number' => $mask ? PhoneNormalizer::mask($t->student->mobile_number) : $t->student->mobile_number,
                    'email' => $t->student->email,
                    'university' => $t->student->university,
                    'department' => $t->student->department,
                    'interested_course' => $t->student->interested_course,
                ] : null,
                'assigned_to' => $t->assigned_to,
                'assignee' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name] : null,
                'status' => $t->status?->value,
                'priority' => $t->priority,
                'next_follow_up_at' => $t->next_follow_up_at?->timezone($tz)?->toIso8601String(),
                'last_contacted_at' => $t->last_contacted_at?->timezone($tz)?->toIso8601String(),
                'enrolled_at' => $t->enrolled_at?->timezone($tz)?->toIso8601String(),
                'summary' => $t->summary,
                'notes' => $t->notes->map(fn ($n) => [
                    'id' => $n->id,
                    'note' => $n->note,
                    'outcome_tag' => $n->outcome_tag,
                    'author_name' => $n->author?->name,
                    'created_at' => $n->created_at?->timezone($tz)?->toIso8601String(),
                ]),
                'created_at' => $t->created_at?->timezone($tz)?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', 'in:'.implode(',', FollowUpStatus::values())],
            'priority' => ['nullable', 'in:low,normal,high'],
            'next_follow_up_at' => ['nullable', 'date'],
            'summary' => ['nullable', 'string', 'max:1000'],
        ]);

        $task = FollowUpTask::firstOrCreate(
            [
                'campaign_id' => $validated['campaign_id'],
                'student_id' => $validated['student_id'],
            ],
            [
                'assigned_to' => $validated['assigned_to'] ?? null,
                'status' => $validated['status'] ?? ($validated['assigned_to'] ? FollowUpStatus::ASSIGNED : FollowUpStatus::NEW_LEAD),
                'priority' => $validated['priority'] ?? 'normal',
                'next_follow_up_at' => $validated['next_follow_up_at'] ?? null,
                'summary' => $validated['summary'] ?? null,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Follow-up lead saved.',
            'data' => $task->load(['student', 'campaign', 'assignee']),
        ], 201);
    }

    public function update(Request $request, FollowUpTask $followUp): JsonResponse
    {
        $user = $request->user();

        if ($user->hasRole('follow_up_agent') && ! $user->hasRole(['super_admin', 'campaign_manager']) && $followUp->assigned_to !== $user->id) {
            return response()->json(['success' => false, 'message' => 'You can only update leads assigned to you.'], 403);
        }

        $validated = $request->validate([
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['sometimes', 'in:'.implode(',', FollowUpStatus::values())],
            'priority' => ['sometimes', 'in:low,normal,high'],
            'next_follow_up_at' => ['nullable', 'date'],
            'summary' => ['nullable', 'string', 'max:1000'],
        ]);

        if (array_key_exists('assigned_to', $validated) && ! $user->hasPermission('followups.assign')) {
            unset($validated['assigned_to']);
        }

        if (isset($validated['status'])) {
            if (in_array($validated['status'], ['contacted', 'interested', 'follow_up_required'], true)) {
                $validated['last_contacted_at'] = now();
            }
            if ($validated['status'] === FollowUpStatus::ENROLLED->value && $followUp->enrolled_at === null) {
                $validated['enrolled_at'] = now();
            }
        } elseif (! empty($validated['assigned_to']) && $followUp->status === FollowUpStatus::NEW_LEAD) {
            $validated['status'] = FollowUpStatus::ASSIGNED->value;
        }

        $followUp->update($validated);

        $this->activityLog->log('followup.updated', "Updated follow-up task #{$followUp->id} (status: {$followUp->status->value}).", $user, $followUp);

        return response()->json([
            'success' => true,
            'message' => 'Follow-up task updated.',
            'data' => $followUp->fresh(['student', 'campaign', 'assignee', 'notes.author']),
        ]);
    }

    public function addNote(Request $request, FollowUpTask $followUp): JsonResponse
    {
        $user = $request->user();
        if ($user->hasRole('follow_up_agent') && ! $user->hasRole(['super_admin', 'campaign_manager']) && $followUp->assigned_to !== $user->id) {
            return response()->json(['success' => false, 'message' => 'You can only add notes to leads assigned to you.'], 403);
        }

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
            'outcome_tag' => ['nullable', 'string', 'max:50'],
        ]);

        $note = FollowUpNote::create([
            'follow_up_task_id' => $followUp->id,
            'student_id' => $followUp->student_id,
            'user_id' => $user->id,
            'note' => trim($validated['note']),
            'outcome_tag' => $validated['outcome_tag'] ?? null,
        ]);

        $followUp->update(['last_contacted_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Follow-up note added.',
            'data' => $note->load('author:id,name'),
        ], 201);
    }

    public function workload(): JsonResponse
    {
        $agents = User::query()
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['follow_up_agent', 'campaign_manager', 'super_admin']))
            ->withCount([
                'assignedFollowUps as total_assigned',
                'assignedFollowUps as open_count' => fn ($q) => $q->whereNotIn('status', ['enrolled', 'not_interested', 'closed']),
                'assignedFollowUps as overdue_count' => fn ($q) => $q->whereNotIn('status', ['enrolled', 'not_interested', 'closed'])
                    ->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<', now()),
                'assignedFollowUps as enrolled_count' => fn ($q) => $q->where('status', 'enrolled'),
            ])
            ->get(['id', 'name', 'email']);

        return response()->json([
            'success' => true,
            'data' => $agents,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $tasks = FollowUpTask::query()
            ->with(['student', 'campaign', 'assignee'])
            ->when($request->query('campaign_id'), fn ($q, $c) => $q->where('campaign_id', $c))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->get();

        $headings = ['Lead ID', 'Student Name', 'Mobile Number', 'University', 'Course', 'Campaign', 'Assigned Agent', 'Status', 'Next Follow-up', 'Summary'];
        $rows = $tasks->map(fn (FollowUpTask $t) => [
            $t->id,
            $t->student?->full_name ?? '',
            $mask ? PhoneNormalizer::mask($t->student?->mobile_number) : ($t->student?->mobile_number ?? ''),
            $t->student?->university ?? '',
            $t->student?->interested_course ?? '',
            $t->campaign?->name ?? '',
            $t->assignee?->name ?? 'Unassigned',
            $t->status?->value ?? '',
            $t->next_follow_up_at?->timezone($tz)?->toDateTimeString() ?? '',
            $t->summary ?? '',
        ])->all();

        $writerType = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;

        return Excel::download(new ArrayExport($headings, $rows), "nexcall-interested-students.{$format}", $writerType);
    }
}
