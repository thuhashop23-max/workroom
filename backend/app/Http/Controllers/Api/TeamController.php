<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class TeamController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog) {}

    public function index(): JsonResponse
    {
        $users = User::query()
            ->whereNull('archived_at')
            ->with('roles.permissions')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => UserResource::collection($users),
        ]);
    }

    public function roles(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Role::query()->with('permissions:id,name,display_name,group')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:25'],
            'password' => ['required', Password::min(8)->mixedCase()->numbers()],
            'role' => ['required', 'string', 'exists:roles,name'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => Str::lower(trim($validated['email'])),
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'is_active' => $validated['is_active'] ?? true,
            'timezone' => config('nexcall.timezone', 'Asia/Dhaka'),
        ]);

        $role = Role::query()->where('name', $validated['role'])->firstOrFail();
        $user->roles()->sync([$role->id]);

        $this->activityLog->log('team.user_created', "Created admin account {$user->email} with role {$role->name}.", $request->user(), $user);

        return response()->json([
            'success' => true,
            'message' => 'Team member created.',
            'data' => new UserResource($user->load('roles.permissions')),
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:25'],
            'role' => ['sometimes', 'required', 'string', 'exists:roles,name'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', Password::min(8)->mixedCase()->numbers()],
        ]);

        if ($user->id === $request->user()->id && array_key_exists('is_active', $validated) && ! $validated['is_active']) {
            return response()->json(['success' => false, 'message' => 'You cannot deactivate your own account.'], 422);
        }

        $updates = collect($validated)->only(['name', 'phone', 'is_active'])->toArray();
        if (! empty($validated['password'])) {
            $updates['password'] = Hash::make($validated['password']);
        }
        $user->update($updates);

        if (! empty($validated['role'])) {
            $role = Role::query()->where('name', $validated['role'])->firstOrFail();
            $user->roles()->sync([$role->id]);
        }

        $this->activityLog->log('team.user_updated', "Updated team member {$user->email}.", $request->user(), $user);

        return response()->json([
            'success' => true,
            'message' => 'Team member updated.',
            'data' => new UserResource($user->fresh('roles.permissions')),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'You cannot archive your own account.'], 422);
        }

        $user->update(['is_active' => false, 'archived_at' => now()]);
        $user->tokens()->delete();

        $this->activityLog->log('team.user_archived', "Archived team member {$user->email}.", $request->user(), $user);

        return response()->json([
            'success' => true,
            'message' => 'Team member archived and sessions revoked.',
        ]);
    }
}
