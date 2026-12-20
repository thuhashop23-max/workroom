<?php

namespace App\Console\Commands;

use App\Models\BalanceSnapshot;
use App\Models\IntegrationSetting;
use App\Services\Telephony\TelephonyProviderFactory;
use Illuminate\Console\Command;

class SyncEpbxBalanceCommand extends Command
{
    protected $signature = 'epbx:sync-balance';

    protected $description = 'Synchronize ePBX global and IP wallet balances into balance_snapshots';

    public function handle(TelephonyProviderFactory $factory): int
    {
        $setting = IntegrationSetting::epbx();
        $provider = $factory->forMode($setting->mode);

        $global = $provider->getGlobalBalance($setting);
        $ip = $provider->getIpBalance($setting);

        $ok = $global['ok'] || $ip['ok'];
        $error = ! $ok ? ($global['error'] ?? $ip['error'] ?? 'Unable to synchronize wallet balances.') : null;

        BalanceSnapshot::create([
            'provider' => 'epbx',
            'mode' => $setting->mode,
            'global_balance' => $global['ok'] ? $global['balance'] : null,
            'ip_balance' => $ip['ok'] ? $ip['balance'] : null,
            'currency' => $global['currency'] ?? config('nexcall.currency', 'BDT'),
            'status' => $ok ? 'ok' : 'error',
            'error_message' => $error,
            'raw_summary' => [
                'simulated' => $global['simulated'] ?? false,
                'global_ok' => $global['ok'],
                'ip_ok' => $ip['ok'],
            ],
            'fetched_at' => now(),
        ]);

        $this->info($ok ? 'ePBX balances synchronized.' : "Balance sync error: {$error}");

        return self::SUCCESS;
    }
}
