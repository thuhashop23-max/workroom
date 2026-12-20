<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SuppressionEntry;
use App\Services\ActivityLogService;
use App\Services\PhoneNormalizer;
use App\Services\StudentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuppressionController extends Controller
{
    public function __construct(
        private readonly StudentService $studentService,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $query = SuppressionEntry::query()->with(['student:id,full_name', 'addedBy:id,name']);

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where('phone_number', 'like', "%{$search}%")
                ->orWhere('reason', 'like', "%{$search}%");
        }

        $paginator = $query->latest('suppressed_at')->paginate(25);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (SuppressionEntry $e) => [
                'id' => $e->id,
                'phone_number' => $mask ? PhoneNormalizer::mask($e->phone_number) : $e->phone_number,
                'student_id' => $e->student_id,
                'student_name' => $e->student?->full_name,
                'reason' => $e->reason,
                'source' => $e->source,
                'scope' => $e->scope,
                'added_by' => $e->addedBy?->name,
                'suppressed_at' => $e->suppressed_at?->timezone($tz)?->toIso8601String(),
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
            'phone_number' => ['required', 'string', 'max:25'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $entry = $this->studentService->addToSuppression(
            $validated['phone_number'],
            $validated['reason'],
            'manual',
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Phone number added to global suppression list.',
            'data' => $entry,
        ], 201);
    }

    public function destroy(Request $request, SuppressionEntry $suppression): JsonResponse
    {
        $phone = $suppression->phone_number;
        $suppression->delete();
        $this->activityLog->log('suppression.removed', "Removed {$phone} from suppression list.", $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Removed from suppression list.',
        ]);
    }
}
