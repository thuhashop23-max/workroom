<?php

namespace App\Services\Telephony;

use App\Enums\ExecutionMode;
use App\Models\IntegrationSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Official ePBX Bangladesh REST API (v1) client.
 * Docs: https://epbx.bd/docs/api
 *
 * Strictly enforces:
 * - Host allowlist (SSRF protection)
 * - Token kept strictly on backend (never logged or returned)
 * - Ambiguous timeout detection (marks reconciliation_required; never blind-retries)
 * - Never falls back to mock mode on failure
 */
class EpBxService implements TelephonyProviderInterface
{
    public function mode(): string
    {
        return ExecutionMode::LIVE->value;
    }

    /**
     * Validate ePBX base URL against explicitly trusted hosts to prevent SSRF.
     *
     * @throws ValidationException
     */
    public function validateBaseUrl(string $baseUrl): string
    {
        $trimmed = rtrim(trim($baseUrl), '/');
        $parsed = parse_url($trimmed);

        if (! $parsed || ($parsed['scheme'] ?? '') !== 'https') {
            throw ValidationException::withMessages([
                'base_url' => ['ePBX API base URL must use HTTPS (e.g., https://epbx.bd/api/v1).'],
            ]);
        }

        $host = strtolower((string) ($parsed['host'] ?? ''));
        $allowedHosts = array_map('strtolower', config('epbx.allowed_hosts', ['epbx.bd', 'www.epbx.bd', 'api.epbx.bd', 'sandbox.epbx.bd']));

        $isAllowed = false;
        foreach ($allowedHosts as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                $isAllowed = true;
                break;
            }
        }

        if (! $isAllowed) {
            throw ValidationException::withMessages([
                'base_url' => ["Untrusted ePBX API host '{$host}'. Only official or explicitly allowlisted ePBX tenant hosts are permitted."],
            ]);
        }

        return $trimmed;
    }

    private function client(IntegrationSetting $setting): PendingRequest
    {
        $baseUrl = $this->validateBaseUrl($setting->base_url ?: config('epbx.base_url', 'https://epbx.bd/api/v1'));
        $token = $setting->getApiTokenPlain();

        if (! $token) {
            throw new \RuntimeException('ePBX API token is not configured.');
        }

        return Http::baseUrl($baseUrl)
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->connectTimeout((int) config('epbx.connect_timeout_seconds', 5))
            ->timeout((int) config('epbx.http_timeout_seconds', 15));
    }

    public function testConnection(IntegrationSetting $setting): array
    {
        try {
            $global = $this->getGlobalBalance($setting);
            if (! $global['ok']) {
                return [
                    'ok' => false,
                    'mode' => $this->mode(),
                    'status_code' => $global['status_code'] ?? null,
                    'message' => $global['error'] ?? 'Failed to authenticate with ePBX API.',
                ];
            }

            $ip = $this->getIpBalance($setting);

            return [
                'ok' => true,
                'mode' => $this->mode(),
                'status_code' => 200,
                'message' => 'Connected to ePBX API successfully.',
                'balance' => [
                    'global_balance' => $global['balance'],
                    'ip_balance' => $ip['ok'] ? $ip['balance'] : null,
                    'currency' => $global['currency'],
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'mode' => $this->mode(),
                'status_code' => null,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function initiateVerificationCall(IntegrationSetting $setting, array $payload): CallSubmissionResult
    {
        try {
            // Only forward officially documented fields
            $body = array_filter([
                'phone_number' => $payload['phone_number'],
                'is_ivr' => (bool) ($payload['is_ivr'] ?? true),
                'custom_text' => $payload['custom_text'] ?? null,
                'confirm_text' => $payload['confirm_text'] ?? null,
                'cancel_text' => $payload['cancel_text'] ?? null,
                'custom_audio_url' => $payload['custom_audio_url'] ?? null,
                'play_count' => (int) ($payload['play_count'] ?? 1),
                'ivr_timeout' => (int) ($payload['ivr_timeout'] ?? 10),
                'caller_id' => $payload['caller_id'] ?? ($setting->caller_id ?: null),
                'webhook_url' => $payload['webhook_url'],
            ], fn ($v) => $v !== null && $v !== '');

            $response = $this->client($setting)->post('/calls/verify', $body);
            $status = $response->status();
            $json = is_array($response->json()) ? $response->json() : ['raw' => substr($response->body(), 0, 500)];

            if ($status === 401 || $status === 403) {
                return new CallSubmissionResult(
                    accepted: false,
                    httpStatus: $status,
                    authFailed: true,
                    errorMessage: $json['message'] ?? 'ePBX authentication failed (invalid or expired Bearer token).',
                    responseRedacted: $this->redactResponse($json),
                );
            }

            if ($status === 429) {
                return new CallSubmissionResult(
                    accepted: false,
                    httpStatus: $status,
                    rateLimited: true,
                    errorMessage: $json['message'] ?? 'ePBX API rate limit exceeded.',
                    responseRedacted: $this->redactResponse($json),
                );
            }

            if ($response->successful()) {
                $providerCallId = $json['call_id']
                    ?? $json['id']
                    ?? $json['data']['call_id']
                    ?? $json['data']['id']
                    ?? $json['uuid']
                    ?? null;

                return new CallSubmissionResult(
                    accepted: true,
                    providerCallId: $providerCallId ? (string) $providerCallId : null,
                    httpStatus: $status,
                    responseRedacted: $this->redactResponse($json),
                );
            }

            return new CallSubmissionResult(
                accepted: false,
                httpStatus: $status,
                errorMessage: $json['message'] ?? $json['error'] ?? "ePBX rejected call request with HTTP {$status}.",
                responseRedacted: $this->redactResponse($json),
            );
        } catch (ConnectionException $e) {
            // CRITICAL: Connection timeout may mean ePBX already initiated the call.
            // Mark for reconciliation instead of blindly retrying!
            return new CallSubmissionResult(
                accepted: false,
                ambiguousTimeout: true,
                errorMessage: 'Connection timed out while submitting to ePBX. Marked for reconciliation to prevent duplicate calls: '.$e->getMessage(),
            );
        } catch (\Throwable $e) {
            return new CallSubmissionResult(
                accepted: false,
                errorMessage: $e->getMessage(),
            );
        }
    }

    public function getCallHistory(IntegrationSetting $setting, array $filters = []): array
    {
        try {
            $query = array_filter([
                'page' => $filters['page'] ?? 1,
                'per_page' => $filters['per_page'] ?? 50,
                'phone' => $filters['phone'] ?? null,
                'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            $response = $this->client($setting)->get('/calls/history', $query);
            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'records' => [],
                    'error' => "ePBX CDR fetch failed with HTTP {$response->status()}.",
                ];
            }

            $json = $response->json();
            $records = $json['data'] ?? $json['calls'] ?? (is_array($json) ? $json : []);

            return [
                'ok' => true,
                'records' => is_array($records) ? $records : [],
                'pagination' => $json['meta'] ?? $json['pagination'] ?? null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'records' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    public function getGlobalBalance(IntegrationSetting $setting): array
    {
        return $this->fetchBalanceEndpoint($setting, '/balance/global');
    }

    public function getIpBalance(IntegrationSetting $setting): array
    {
        return $this->fetchBalanceEndpoint($setting, '/balance/ip');
    }

    private function fetchBalanceEndpoint(IntegrationSetting $setting, string $endpoint): array
    {
        try {
            $response = $this->client($setting)->get($endpoint);
            $status = $response->status();
            $json = is_array($response->json()) ? $response->json() : [];

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'status_code' => $status,
                    'balance' => null,
                    'currency' => config('nexcall.currency', 'BDT'),
                    'error' => $json['message'] ?? "Balance endpoint {$endpoint} returned HTTP {$status}.",
                ];
            }

            $rawBalance = $json['balance']
                ?? $json['data']['balance']
                ?? $json['amount']
                ?? $json['data']['amount']
                ?? null;

            $currency = (string) ($json['currency'] ?? $json['data']['currency'] ?? config('nexcall.currency', 'BDT'));

            return [
                'ok' => true,
                'status_code' => $status,
                'balance' => is_numeric($rawBalance) ? (float) $rawBalance : null,
                'currency' => $currency,
                'raw' => $this->redactResponse($json),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'status_code' => null,
                'balance' => null,
                'currency' => config('nexcall.currency', 'BDT'),
                'error' => $e->getMessage(),
            ];
        }
    }

    private function redactResponse(array $data): array
    {
        unset($data['token'], $data['api_token'], $data['authorization']);

        return $data;
    }
}
