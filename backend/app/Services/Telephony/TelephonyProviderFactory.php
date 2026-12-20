<?php

namespace App\Services\Telephony;

use App\Enums\ExecutionMode;
use App\Models\IntegrationSetting;

class TelephonyProviderFactory
{
    public function __construct(
        private readonly MockEpBxService $mockService,
        private readonly EpBxService $liveService,
    ) {}

    /**
     * Resolve provider strictly according to mode.
     * NEVER silently falls back from live to mock.
     */
    public function forMode(?ExecutionMode $mode = null): TelephonyProviderInterface
    {
        $resolved = $mode ?? IntegrationSetting::epbx()->mode ?? ExecutionMode::MOCK;

        return match ($resolved) {
            ExecutionMode::LIVE => $this->liveService,
            ExecutionMode::MOCK => $this->mockService,
        };
    }
}
