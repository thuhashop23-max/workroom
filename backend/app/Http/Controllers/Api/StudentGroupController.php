<?php

namespace App\Http\Controllers\Api;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\StudentGroup;
use App\Services\ActivityLogService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentGroupController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog) {}

    public function index(Request $request): JsonResponse
    {
        $groups = StudentGroup::query()
            ->active()
            ->withCount([
                'students as members_count' => fn ($q) => $q->whereNull('students.archived_at'),
                'students as eligible_members_count' => fn ($q) => $q->marketingEligible(),
            ])
            ->when($request->query('search'), fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $groups,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['nullable', 'string', 'max:20'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        $baseSlug = Str::slug($validated['name']) ?: 'group';
        $slug = $baseSlug;
        $counter = 1;
        while (StudentGroup::query()->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        $group = StudentGroup::create([
            'name' => trim($validated['name']),
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'color' => $validated['color'] ?? '#6366F1',
            'created_by' => $request->user()?->id,
        ]);

        if (! empty($validated['student_ids'])) {
            $pivot = [];
            foreach ($validated['student_ids'] as $sid) {
                $pivot[$sid] = ['added_by' => $request->user()?->id];
            }
            $group->students()->syncWithoutDetaching($pivot);
        }

        $this->activityLog->log('group.created', "Created student group '{$group->name}'.", $request->user(), $group);

        return response()->json([
            'success' => true,
            'message' => 'Student group created.',
            'data' => $group->loadCount('students as members_count'),
        ], 201);
    }

    public function show(Request $request, StudentGroup $group): JsonResponse
    {
        $membersQuery = $group->students()
            ->whereNull('students.archived_at')
            ->with(['suppression', 'groups']);

        if ($search = trim((string) $request->query('search', ''))) {
            $membersQuery->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('mobile_number', 'like', "%{$search}%");
            });
        }

        $members = $membersQuery->orderBy('full_name')->paginate(25);

        return response()->json([
            'success' => true,
            'data' => [
                'group' => $group->loadCount([
                    'students as members_count' => fn ($q) => $q->whereNull('students.archived_at'),
                    'students as eligible_members_count' => fn ($q) => $q->marketingEligible(),
                ]),
                'members' => StudentResource::collection($members->items()),
                'meta' => [
                    'current_page' => $members->currentPage(),
                    'last_page' => $members->lastPage(),
                    'total' => $members->total(),
                ],
            ],
        ]);
    }

    public function update(Request $request, StudentGroup $group): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $group->update($validated);
        $this->activityLog->log('group.updated', "Updated student group '{$group->name}'.", $request->user(), $group);

        return response()->json([
            'success' => true,
            'message' => 'Group updated.',
            'data' => $group,
        ]);
    }

    public function destroy(Request $request, StudentGroup $group): JsonResponse
    {
        $group->update(['archived_at' => now()]);
        $this->activityLog->log('group.archived', "Archived student group '{$group->name}'.", $request->user(), $group);

        return response()->json([
            'success' => true,
            'message' => 'Group archived.',
        ]);
    }

    public function addMembers(Request $request, StudentGroup $group): JsonResponse
    {
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        $pivot = [];
        foreach ($validated['student_ids'] as $sid) {
            $pivot[$sid] = ['added_by' => $request->user()?->id];
        }
        $group->students()->syncWithoutDetaching($pivot);

        $this->activityLog->log('group.members_added', 'Added '.count($validated['student_ids'])." member(s) to '{$group->name}'.", $request->user(), $group);

        return response()->json([
            'success' => true,
            'message' => 'Members added to group.',
            'data' => ['members_count' => $group->students()->whereNull('students.archived_at')->count()],
        ]);
    }

    public function removeMember(Request $request, StudentGroup $group, int $studentId): JsonResponse
    {
        $group->students()->detach($studentId);

        return response()->json([
            'success' => true,
            'message' => 'Member removed from group.',
        ]);
    }

    public function export(Request $request, StudentGroup $group): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();

        $members = $group->students()->whereNull('students.archived_at')->get();
        $headings = ['ID', 'Full Name', 'Mobile Number', 'University', 'Department', 'Batch', 'Interested Course', 'Consent Status'];
        $rows = $members->map(fn ($s) => [
            $s->id,
            $s->full_name,
            $mask ? PhoneNormalizer::mask($s->mobile_number) : $s->mobile_number,
            $s->university ?? '',
            $s->department ?? '',
            $s->batch ?? '',
            $s->interested_course ?? '',
            $s->consent_status?->value ?? '',
        ])->all();

        $writerType = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;

        return Excel::download(new ArrayExport($headings, $rows), "group-{$group->slug}.{$format}", $writerType);
    }
}
