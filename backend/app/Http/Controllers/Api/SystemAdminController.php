<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemAdminController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog) {}

    public function activityLogs(Request $request): JsonResponse
    {
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $query = ActivityLog::query()
            ->with('user:id,name,email')
            ->when($request->query('action'), fn ($q, $a) => $q->where('action', 'like', "%{$a}%"))
            ->when($request->query('user_id'), fn ($q, $u) => $q->where('user_id', (int) $u))
            ->when($request->query('search'), fn ($q, $s) => $q->where('description', 'like', "%{$s}%"));

        $paginator = $query->latest('created_at')->paginate(30);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (ActivityLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'description' => $l->description,
                'user' => $l->user ? ['id' => $l->user->id, 'name' => $l->user->name, 'email' => $l->user->email] : null,
                'subject_type' => $l->subject_type ? class_basename($l->subject_type) : null,
                'subject_id' => $l->subject_id,
                'properties' => $l->properties,
                'ip_address' => $l->ip_address,
                'created_at' => $l->created_at?->timezone($tz)?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function getSettings(): JsonResponse
    {
        $settings = SystemSetting::query()->orderBy('group')->orderBy('key')->get();

        return response()->json([
            'success' => true,
            'data' => $settings,
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*.key' => ['required', 'string', 'max:100'],
            'settings.*.value' => ['nullable'],
        ]);

        foreach ($validated['settings'] as $item) {
            $existing = SystemSetting::query()->where('key', $item['key'])->first();
            if ($existing) {
                $existing->update([
                    'value' => is_bool($item['value']) ? ($item['value'] ? '1' : '0') : (string) ($item['value'] ?? ''),
                    'updated_by' => $request->user()?->id,
                ]);
            }
        }

        $this->activityLog->log('settings.updated', 'Updated system settings.', $request->user());

        return $this->getSettings();
    }
}
