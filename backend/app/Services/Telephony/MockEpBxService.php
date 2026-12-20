<?php

namespace App\Services\Telephony;

use App\Enums\CallOutcome;
use App\Enums\ExecutionMode;
use App\Models\IntegrationSetting;
use Illuminate\Support\Str;

/**
 * Fully network-isolated simulated ePBX provider for MOCK MODE.
 * Never places real calls or makes external HTTP requests.
 */
class MockEpBxService implements TelephonyProviderInterface
{
    public static ?CallOutcome $forcedOutcome = null;

    public function mode(): string
    {
        return ExecutionMode::MOCK->value;
    }

    public function testConnection(IntegrationSetting $setting): array
    {
        return [
            'ok' => true,
            'mode' => $this->mode(),
            'status_code' => 200,
            'message' => 'Mock Mode active — simulated ePBX connection verified (no real calls will be placed).',
            'simulated' => true,
            'balance' => [
                'global_balance' => 2500.00,
                'ip_balance' => 1250.00,
                'currency' => config('nexcall.currency', 'BDT'),
            ],
        ];
    }

    public function initiateVerificationCall(IntegrationSetting $setting, array $payload): CallSubmissionResult
    {
        $providerCallId = 'MOCK-'.strtoupper(Str::random(10));
        $outcome = $this->chooseOutcome($payload);

        return new CallSubmissionResult(
            accepted: true,
            providerCallId: $providerCallId,
            httpStatus: 200,
            responseRedacted: [
                'simulated' => true,
                'status' => 'queued',
                'call_id' => $providerCallId,
                'phone_number' => $payload['phone_number'] ?? null,
                'is_ivr' => (bool) ($payload['is_ivr'] ?? true),
            ],
            immediateMockOutcome: $outcome,
        );
    }

    public function getCallHistory(IntegrationSetting $setting, array $filters = []): array
    {
        return [
            'ok' => true,
            'simulated' => true,
            'records' => [],
            'pagination' => ['page' => 1, 'per_page' => 50, 'total' => 0],
        ];
    }

    public function getGlobalBalance(IntegrationSetting $setting): array
    {
        return [
            'ok' => true,
            'simulated' => true,
            'balance' => 2500.00,
            'currency' => config('nexcall.currency', 'BDT'),
            'raw' => ['simulated' => true, 'balance' => 2500.00],
        ];
    }

    public function getIpBalance(IntegrationSetting $setting): array
    {
        return [
            'ok' => true,
            'simulated' => true,
            'balance' => 1250.00,
            'currency' => config('nexcall.currency', 'BDT'),
            'raw' => ['simulated' => true, 'balance' => 1250.00],
        ];
    }

    private function chooseOutcome(array $payload): CallOutcome
    {
        if (self::$forcedOutcome !== null) {
            return self::$forcedOutcome;
        }

        if (isset($payload['is_ivr']) && $payload['is_ivr'] === false) {
            return CallOutcome::BROADCAST_COMPLETED;
        }

        // Deterministic weighted distribution based on phone hash so demos & tests look realistic
        $phone = (string) ($payload['phone_number'] ?? '01700000000');
        $bucket = abs(crc32($phone)) % 10;

        return match (true) {
            $bucket <= 4 => CallOutcome::CONFIRMED,    // 50% Press 1
            $bucket <= 6 => CallOutcome::CANCELLED,    // 20% Press 2
            $bucket === 7 => CallOutcome::NO_ANSWER,   // 10% No Answer
            $bucket === 8 => CallOutcome::BUSY,        // 10% Busy
            default => CallOutcome::NO_RESPONSE,       // 10% Answered, no keypress
        };
    }
}
