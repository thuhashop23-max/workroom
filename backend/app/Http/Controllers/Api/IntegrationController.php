<?php

namespace App\Http\Controllers\Api;

use App\Enums\ExecutionMode;
use App\Http\Controllers\Controller;
use App\Models\BalanceSnapshot;
use App\Models\CallAttempt;
use App\Models\IntegrationSetting;
use App\Services\ActivityLogService;
use App\Services\CampaignService;
use App\Services\Telephony\EpBxService;
use App\Services\Telephony\TelephonyProviderFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntegrationController extends Controller
{
    public function __construct(
        private readonly EpBxService $epbxService,
        private readonly TelephonyProviderFactory $providerFactory,
        private readonly CampaignService $campaignService,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function show(): JsonResponse
    {
        $setting = IntegrationSetting::epbx();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');
        $latestBalance = BalanceSnapshot::query()->where('mode', $setting->mode?->value ?? 'mock')->latest('fetched_at')->first();

        $webhookBase = rtrim($setting->webhook_base_url ?: config('epbx.webhook_base_url', config('app.url')), '/');

        return response()->json([
            'success' => true,
            'data' => [
                'provider' => $setting->provider,
                'mode' => $setting->mode?->value ?? 'mock',
                'base_url' => $setting->base_url,
                'has_api_token' => $setting->hasApiToken(),
                'masked_api_token' => $setting->getMaskedToken(),
                'caller_id' => $setting->caller_id,
                'webhook_base_url' => $webhookBase,
                'webhook_endpoint_url' => "{$webhookBase}/api/webhooks/epbx",
                'calls_per_minute' => $setting->calls_per_minute,
                'max_concurrent_calls' => $setting->max_concurrent_calls,
                'balance_warning_threshold' => (float) $setting->balance_warning_threshold,
                'estimated_rate_per_minute' => $setting->estimated_rate_per_minute !== null ? (float) $setting->estimated_rate_per_minute : null,
                'retry_enabled_default' => (bool) $setting->retry_enabled_default,
                'retry_max_attempts_default' => $setting->retry_max_attempts_default,
                'retry_delay_minutes_default' => $setting->retry_delay_minutes_default,
                'last_connection_status' => $setting->last_connection_status,
                'last_connection_tested_at' => $setting->last_connection_tested_at?->timezone($tz)?->toIso8601String(),
                'last_connection_error' => $setting->last_connection_error,
                'last_webhook_received_at' => $setting->last_webhook_received_at?->timezone($tz)?->toIso8601String(),
                'live_test_call_verified_at' => $setting->live_test_call_verified_at?->timezone($tz)?->toIso8601String(),
                'live_test_call_phone' => $setting->live_test_call_phone,
                'latest_balance' => $latestBalance,
                'worker_health' => [
                    'queue_connection' => config('queue.default'),
                    'pending_jobs' => DB::table('jobs')->count(),
                    'failed_jobs' => DB::table('failed_jobs')->count(),
                ],
                'allowed_hosts' => config('epbx.allowed_hosts'),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:'.implode(',', ExecutionMode::values())],
            'base_url' => ['required', 'url', 'max:255'],
            'api_token' => ['nullable', 'string', 'max:500'],
            'caller_id' => ['nullable', 'string', 'max:40'],
            'webhook_base_url' => ['nullable', 'url', 'max:255'],
            'calls_per_minute' => ['required', 'integer', 'min:1', 'max:120'],
            'max_concurrent_calls' => ['required', 'integer', 'min:1', 'max:50'],
            'balance_warning_threshold' => ['required', 'numeric', 'min:0'],
            'estimated_rate_per_minute' => ['nullable', 'numeric', 'min:0'],
            'retry_enabled_default' => ['sometimes', 'boolean'],
            'retry_max_attempts_default' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'retry_delay_minutes_default' => ['sometimes', 'integer', 'min:5', 'max:1440'],
        ]);

        // Enforce SSRF allowlist on ePBX base URL
        $cleanBaseUrl = $this->epbxService->validateBaseUrl($validated['base_url']);

        $setting = IntegrationSetting::epbx();
        $setting->fill([
            'mode' => ExecutionMode::from($validated['mode']),
            'base_url' => $cleanBaseUrl,
            'caller_id' => $validated['caller_id'] ?? null,
            'webhook_base_url' => isset($validated['webhook_base_url']) ? rtrim($validated['webhook_base_url'], '/') : $setting->webhook_base_url,
            'calls_per_minute' => $validated['calls_per_minute'],
            'max_concurrent_calls' => $validated['max_concurrent_calls'],
            'balance_warning_threshold' => $validated['balance_warning_threshold'],
            'estimated_rate_per_minute' => $validated['estimated_rate_per_minute'] ?? null,
            'retry_enabled_default' => (bool) ($validated['retry_enabled_default'] ?? $setting->retry_enabled_default),
            'retry_max_attempts_default' => (int) ($validated['retry_max_attempts_default'] ?? $setting->retry_max_attempts_default),
            'retry_delay_minutes_default' => (int) ($validated['retry_delay_minutes_default'] ?? $setting->retry_delay_minutes_default),
            'updated_by' => $request->user()?->id,
        ]);

        $tokenRotated = false;
        if (! empty($validated['api_token'])) {
            $setting->setApiTokenPlain($validated['api_token']);
            $tokenRotated = true;
        }

        $setting->save();

        $this->activityLog->log(
            'integration.epbx_updated',
            "Updated ePBX integration settings (mode: {$setting->mode->value}".($tokenRotated ? ', API token rotated' : '').').',
            $request->user(),
            $setting,
            ['mode' => $setting->mode->value, 'token_rotated' => $tokenRotated]
        );

        return $this->show();
    }

    public function testConnection(Request $request): JsonResponse
    {
        $setting = IntegrationSetting::epbx();
        $provider = $this->providerFactory->forMode($setting->mode);
        $result = $provider->testConnection($setting);

        $setting->forceFill([
            'last_connection_status' => $result['ok'] ? 'ok' : 'error',
            'last_connection_tested_at' => now(),
            'last_connection_error' => $result['ok'] ? null : ($result['message'] ?? 'Connection test failed.'),
        ])->save();

        if ($result['ok'] && isset($result['balance'])) {
            BalanceSnapshot::create([
                'provider' => 'epbx',
                'mode' => $setting->mode,
                'global_balance' => $result['balance']['global_balance'],
                'ip_balance' => $result['balance']['ip_balance'],
                'currency' => $result['balance']['currency'] ?? 'BDT',
                'status' => 'ok',
                'raw_summary' => ['simulated' => $result['simulated'] ?? false],
                'fetched_at' => now(),
            ]);
        }

        $this->activityLog->log('integration.epbx_tested', "Tested ePBX connection ({$setting->mode->value}): ".($result['ok'] ? 'OK' : 'FAILED'), $request->user(), $setting);

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'data' => $result,
        ], $result['ok'] ? 200 : 422);
    }

    public function refreshBalance(Request $request): JsonResponse
    {
        $setting = IntegrationSetting::epbx();
        $provider = $this->providerFactory->forMode($setting->mode);

        $global = $provider->getGlobalBalance($setting);
        $ip = $provider->getIpBalance($setting);
        $ok = $global['ok'] || $ip['ok'];

        $snapshot = BalanceSnapshot::create([
            'provider' => 'epbx',
            'mode' => $setting->mode,
            'global_balance' => $global['ok'] ? $global['balance'] : null,
            'ip_balance' => $ip['ok'] ? $ip['balance'] : null,
            'currency' => $global['currency'] ?? config('nexcall.currency', 'BDT'),
            'status' => $ok ? 'ok' : 'error',
            'error_message' => ! $ok ? ($global['error'] ?? $ip['error']) : null,
            'raw_summary' => [
                'simulated' => $global['simulated'] ?? false,
                'global_ok' => $global['ok'],
                'ip_ok' => $ip['ok'],
            ],
            'fetched_at' => now(),
        ]);

        return response()->json([
            'success' => $ok,
            'message' => $ok ? 'Balance refreshed.' : ($snapshot->error_message ?? 'Failed to fetch balance.'),
            'data' => $snapshot,
        ], $ok ? 200 : 502);
    }

    public function sendTestCall(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone_number' => ['required', 'string', 'max:25'],
            'confirm_test_call' => ['required', 'boolean'],
            'custom_text' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $this->campaignService->sendAuthorizedTestCall(
            null,
            $validated['phone_number'],
            (bool) $validated['confirm_test_call'],
            $validated['custom_text'] ?? null,
            $request->user()
        );

        return response()->json([
            'success' => $result['accepted'],
            'message' => $result['accepted'] ? 'Authorized test call submitted.' : ($result['error'] ?? 'Test call failed.'),
            'data' => $result,
        ], $result['accepted'] ? 200 : 422);
    }

    public function walletUsage(Request $request): JsonResponse
    {
        $setting = IntegrationSetting::epbx();
        $mode = $request->query('mode') ?: ($setting->mode?->value ?? 'mock');

        $latest = BalanceSnapshot::query()->where('mode', $mode)->latest('fetched_at')->first();
        $history = BalanceSnapshot::query()->where('mode', $mode)->latest('fetched_at')->limit(20)->get();

        $actualBilled = (float) CallAttempt::query()->where('execution_mode', $mode)->whereNotNull('actual_cost')->sum('actual_cost');
        $estimatedCharges = (float) CallAttempt::query()->where('execution_mode', $mode)->whereNotNull('estimated_cost')->sum('estimated_cost');
        $totalMinutes = round(((int) CallAttempt::query()->where('execution_mode', $mode)->sum('duration_seconds')) / 60, 2);

        $lowBalanceWarning = $latest && $latest->global_balance !== null
            && (float) $latest->global_balance <= (float) $setting->balance_warning_threshold;

        return response()->json([
            'success' => true,
            'data' => [
                'mode' => $mode,
                'is_simulated' => $mode === ExecutionMode::MOCK->value,
                'latest_snapshot' => $latest,
                'balance_warning_threshold' => (float) $setting->balance_warning_threshold,
                'estimated_rate_per_minute' => $setting->estimated_rate_per_minute !== null ? (float) $setting->estimated_rate_per_minute : null,
                'low_balance_warning' => $lowBalanceWarning,
                'usage' => [
                    'confirmed_actual_charges' => round($actualBilled, 4),
                    'estimated_charges' => round($estimatedCharges, 4),
                    'total_call_minutes' => $totalMinutes,
                    'currency' => $latest?->currency ?? config('nexcall.currency', 'BDT'),
                ],
                'history' => $history,
            ],
        ]);
    }
}
