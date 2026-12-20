<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $throttleKey = Str::transliterate(Str::lower($validated['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'success' => false,
                'message' => "Too many login attempts. Please try again in {$seconds} seconds.",
                'retry_after' => $seconds,
            ], 429);
        }

        /** @var User|null $user */
        $user = User::query()
            ->with('roles.permissions')
            ->where('email', Str::lower(trim($validated['email'])))
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => ['Invalid email address or password.'],
            ]);
        }

        if (! $user->is_active || $user->archived_at !== null) {
            return response()->json([
                'success' => false,
                'message' => 'This account is inactive. Please contact a Super Admin.',
            ], 403);
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $deviceName = $validated['device_name'] ?? ('web-'.substr((string) $request->userAgent(), 0, 40));
        $token = $user->createToken($deviceName)->plainTextToken;

        $this->activityLog->log('auth.login', "User {$user->email} logged in.", $user, $user, [], $request);

        return response()->json([
            'success' => true,
            'message' => 'Logged in successfully.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => new UserResource($user),
                'epbx_mode' => IntegrationSetting::epbx()->mode?->value ?? 'mock',
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles.permissions');

        return response()->json([
            'success' => true,
            'data' => [
                'user' => new UserResource($user),
                'epbx_mode' => IntegrationSetting::epbx()->mode?->value ?? 'mock',
                'organization_name' => config('nexcall.organization_name', 'NovoNex'),
                'timezone' => config('nexcall.timezone', 'Asia/Dhaka'),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        $this->activityLog->log('auth.logout', "User {$user?->email} logged out.", $user, $user, [], $request);

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
            'revoke_other_sessions' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        if (! empty($validated['revoke_other_sessions'])) {
            $currentId = $user->currentAccessToken()?->id;
            $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();
        }

        $this->activityLog->log('auth.password_changed', "User {$user->email} updated their password.", $user, $user, [], $request);

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $mailer = config('mail.default');
        $emailConfigured = ! in_array($mailer, ['log', 'array', null, ''], true);

        if ($emailConfigured) {
            try {
                Password::sendResetLink(['email' => Str::lower($validated['email'])]);
            } catch (\Throwable) {
                // Avoid leaking mail internals or user existence
            }
        }

        return response()->json([
            'success' => true,
            'mail_configured' => $emailConfigured,
            'message' => $emailConfigured
                ? 'If an active account matches that email, a password reset link has been sent.'
                : 'Email delivery is not configured on this server. Contact a Super Admin to reset your password.',
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentId = $user->currentAccessToken()?->id;

        $sessions = $user->tokens()
            ->latest('last_used_at')
            ->get()
            ->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'is_current' => $currentId !== null && $token->id === $currentId,
                'last_used_at' => $token->last_used_at?->timezone(config('nexcall.timezone', 'Asia/Dhaka'))?->toIso8601String(),
                'created_at' => $token->created_at?->timezone(config('nexcall.timezone', 'Asia/Dhaka'))?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => $sessions,
        ]);
    }

    public function revokeSession(Request $request, int $tokenId): JsonResponse
    {
        $deleted = $request->user()->tokens()->where('id', $tokenId)->delete();

        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Session not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Session revoked.',
        ]);
    }
}
