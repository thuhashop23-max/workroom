<?php

namespace App\Http\Controllers\Api;

use App\Enums\ConsentStatus;
use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use App\Models\SuppressionEntry;
use App\Services\ActivityLogService;
use App\Services\PhoneNormalizer;
use App\Services\StudentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentController extends Controller
{
    public function __construct(
        private readonly StudentService $studentService,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Student::query()->with(['groups', 'suppression']);

        if ($request->boolean('include_archived')) {
            // show all
        } else {
            $query->whereNull('archived_at');
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $normalizedSearch = PhoneNormalizer::normalize($search);
            $query->where(function (Builder $q) use ($search, $normalizedSearch) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('mobile_number', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('student_code', 'like', "%{$search}%");
                if ($normalizedSearch && $normalizedSearch !== $search) {
                    $q->orWhere('mobile_number', 'like', "%{$normalizedSearch}%");
                }
            });
        }

        foreach (['university', 'department', 'batch', 'interested_course', 'lead_source'] as $filter) {
            if ($val = $request->query($filter)) {
                $query->where($filter, $val);
            }
        }

        if ($groupId = $request->query('group_id')) {
            $query->whereHas('groups', fn (Builder $q) => $q->where('student_groups.id', $groupId));
        }

        if ($eligibility = $request->query('eligibility')) {
            if ($eligibility === 'eligible') {
                $query->marketingEligible();
            } elseif ($eligibility === 'ineligible') {
                $query->where(function (Builder $q) {
                    $q->where('consent_status', '!=', ConsentStatus::VERIFIED->value)
                        ->orWhereIn('mobile_number', SuppressionEntry::query()->select('phone_number'));
                });
            } elseif ($eligibility === 'suppressed') {
                $query->whereIn('mobile_number', SuppressionEntry::query()->select('phone_number'));
            }
        }

        $sortBy = in_array($request->query('sort_by'), ['full_name', 'university', 'created_at', 'updated_at'], true)
            ? $request->query('sort_by')
            : 'created_at';
        $sortDir = $request->query('sort_dir') === 'asc' ? 'asc' : 'desc';
        $perPage = min(100, max(5, (int) $request->query('per_page', 20)));

        $paginator = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => StudentResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function filterOptions(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'universities' => Student::query()->active()->whereNotNull('university')->distinct()->orderBy('university')->pluck('university'),
                'departments' => Student::query()->active()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
                'batches' => Student::query()->active()->whereNotNull('batch')->distinct()->orderBy('batch')->pluck('batch'),
                'courses' => Student::query()->active()->whereNotNull('interested_course')->distinct()->orderBy('interested_course')->pluck('interested_course'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'mobile_number' => ['required', 'string', 'max:25'],
            'alt_mobile_number' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:150'],
            'university' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:120'],
            'batch' => ['nullable', 'string', 'max:60'],
            'student_code' => ['nullable', 'string', 'max:60'],
            'interested_course' => ['nullable', 'string', 'max:150'],
            'district' => ['nullable', 'string', 'max:80'],
            'lead_source' => ['nullable', 'string', 'max:100'],
            'consent_status' => ['nullable', 'in:'.implode(',', ConsentStatus::values())],
            'consent_source' => ['nullable', 'string', 'max:120'],
            'consent_notes' => ['nullable', 'string', 'max:500'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => ['integer', 'exists:student_groups,id'],
        ]);

        $student = $this->studentService->create($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Student added successfully.',
            'data' => new StudentResource($student),
        ], 201);
    }

    public function show(Request $request, Student $student): JsonResponse
    {
        $student->load([
            'groups',
            'consents.recorder:id,name',
            'suppression',
            'campaignRecipients.campaign:id,name,type,status,execution_mode',
            'callAttempts.campaign:id,name',
            'followUpTasks.campaign:id,name',
            'followUpTasks.assignee:id,name',
            'followUpNotes.author:id,name',
        ]);

        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        return response()->json([
            'success' => true,
            'data' => [
                'student' => new StudentResource($student),
                'campaign_history' => $student->campaignRecipients->map(fn ($r) => [
                    'id' => $r->id,
                    'campaign_id' => $r->campaign_id,
                    'campaign_name' => $r->campaign?->name,
                    'execution_mode' => $r->campaign?->execution_mode?->value,
                    'status' => $r->status?->value,
                    'final_outcome' => $r->final_outcome?->value,
                    'dtmf_digit' => $r->dtmf_digit,
                    'attempts_count' => $r->attempts_count,
                    'responded_at' => $r->responded_at?->timezone($tz)?->toIso8601String(),
                ]),
                'call_attempts' => $student->callAttempts->map(fn ($a) => [
                    'id' => $a->id,
                    'attempt_uuid' => $a->attempt_uuid,
                    'campaign_name' => $a->campaign?->name,
                    'attempt_number' => $a->attempt_number,
                    'status' => $a->status?->value,
                    'normalized_outcome' => $a->normalized_outcome?->value,
                    'dtmf_digit' => $a->dtmf_digit,
                    'duration_seconds' => $a->duration_seconds,
                    'started_at' => $a->started_at?->timezone($tz)?->toIso8601String(),
                ]),
                'follow_ups' => $student->followUpTasks->map(fn ($t) => [
                    'id' => $t->id,
                    'campaign_name' => $t->campaign?->name,
                    'status' => $t->status?->value,
                    'assignee_name' => $t->assignee?->name,
                    'next_follow_up_at' => $t->next_follow_up_at?->timezone($tz)?->toIso8601String(),
                    'summary' => $t->summary,
                ]),
                'staff_notes' => $student->followUpNotes->map(fn ($n) => [
                    'id' => $n->id,
                    'note' => $n->note,
                    'outcome_tag' => $n->outcome_tag,
                    'author_name' => $n->author?->name,
                    'created_at' => $n->created_at?->timezone($tz)?->toIso8601String(),
                ]),
            ],
        ]);
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:150'],
            'mobile_number' => ['sometimes', 'required', 'string', 'max:25'],
            'alt_mobile_number' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:150'],
            'university' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:120'],
            'batch' => ['nullable', 'string', 'max:60'],
            'student_code' => ['nullable', 'string', 'max:60'],
            'interested_course' => ['nullable', 'string', 'max:150'],
            'district' => ['nullable', 'string', 'max:80'],
            'lead_source' => ['nullable', 'string', 'max:100'],
            'consent_status' => ['nullable', 'in:'.implode(',', ConsentStatus::values())],
            'consent_source' => ['nullable', 'string', 'max:120'],
            'consent_notes' => ['nullable', 'string', 'max:500'],
            'tags' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'group_ids' => ['nullable', 'array'],
            'group_ids.*' => ['integer', 'exists:student_groups,id'],
        ]);

        $updated = $this->studentService->update($student, $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Student updated successfully.',
            'data' => new StudentResource($updated),
        ]);
    }

    public function destroy(Request $request, Student $student): JsonResponse
    {
        $student->update(['archived_at' => now()]);
        $this->activityLog->log('student.archived', "Archived student {$student->full_name}.", $request->user(), $student);

        return response()->json([
            'success' => true,
            'message' => 'Student archived successfully.',
        ]);
    }

    public function bulkArchive(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        $count = Student::query()->whereIn('id', $validated['student_ids'])->update(['archived_at' => now()]);
        $this->activityLog->log('student.bulk_archived', "Archived {$count} students.", $request->user(), null, ['count' => $count]);

        return response()->json([
            'success' => true,
            'message' => "{$count} student(s) archived.",
            'data' => ['archived_count' => $count],
        ]);
    }

    public function bulkVerifyConsent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'consent_source' => ['nullable', 'string', 'max:120'],
        ]);

        $source = $validated['consent_source'] ?? 'Admin Bulk Verification';
        $students = Student::query()->whereIn('id', $validated['student_ids'])->get();
        $updated = 0;

        foreach ($students as $student) {
            if ($student->isSuppressed()) {
                continue;
            }
            $this->studentService->update($student, [
                'consent_status' => ConsentStatus::VERIFIED->value,
                'consent_source' => $source,
                'consent_notes' => 'Verified via bulk admin approval.',
            ], $request->user());
            $updated++;
        }

        return response()->json([
            'success' => true,
            'message' => "{$updated} student(s) marked as Verified & Eligible.",
            'data' => ['verified_count' => $updated],
        ]);
    }

    public function merge(Request $request, Student $student): JsonResponse
    {
        $validated = $request->validate([
            'secondary_student_id' => ['required', 'integer', 'exists:students,id'],
        ]);

        $secondary = Student::query()->findOrFail($validated['secondary_student_id']);
        $merged = $this->studentService->merge($student, $secondary, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Students merged safely.',
            'data' => new StudentResource($merged),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $ids = array_filter(explode(',', (string) $request->query('ids', '')));
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();

        $students = Student::query()
            ->active()
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('id')
            ->get();

        $headings = ['ID', 'Full Name', 'Mobile Number', 'Email', 'University', 'Department', 'Batch', 'Interested Course', 'Consent Status', 'Eligible'];
        $rows = $students->map(fn (Student $s) => [
            $s->id,
            $s->full_name,
            $mask ? PhoneNormalizer::mask($s->mobile_number) : $s->mobile_number,
            $s->email ?? '',
            $s->university ?? '',
            $s->department ?? '',
            $s->batch ?? '',
            $s->interested_course ?? '',
            $s->consent_status?->value ?? '',
            $s->isMarketingEligible() ? 'Yes' : 'No',
        ])->all();

        $this->activityLog->log('student.exported', 'Exported '.count($rows)." student rows as {$format}.", $request->user());

        $writerType = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;

        return Excel::download(new ArrayExport($headings, $rows), "nexcall-students.{$format}", $writerType);
    }
}
