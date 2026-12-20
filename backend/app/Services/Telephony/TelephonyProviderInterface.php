<?php

namespace App\Services\Telephony;

use App\Models\IntegrationSetting;

interface TelephonyProviderInterface
{
    public function mode(): string;

    /**
     * Test API authentication and reachability.
     *
     * @return array{ok: bool, mode: string, status_code: ?int, message: string, balance?: array|null}
     */
    public function testConnection(IntegrationSetting $setting): array;

    /**
     * Submit an outbound AI verification or broadcast call to ePBX.
     */
    public function initiateVerificationCall(IntegrationSetting $setting, array $payload): CallSubmissionResult;

    /**
     * Fetch Call Detail Records (CDR) from GET /api/v1/calls/history.
     *
     * @return array{ok: bool, records: array<int, array>, pagination?: array, error?: string}
     */
    public function getCallHistory(IntegrationSetting $setting, array $filters = []): array;

    /**
     * Fetch main global balance from GET /api/v1/balance/global.
     *
     * @return array{ok: bool, balance: ?float, currency: string, raw?: array, error?: string}
     */
    public function getGlobalBalance(IntegrationSetting $setting): array;

    /**
     * Fetch SIP trunk / IP balance from GET /api/v1/balance/ip.
     *
     * @return array{ok: bool, balance: ?float, currency: string, raw?: array, error?: string}
     */
    public function getIpBalance(IntegrationSetting $setting): array;
}
