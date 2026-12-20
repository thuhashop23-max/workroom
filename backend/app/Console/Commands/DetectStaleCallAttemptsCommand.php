<?php

namespace App\Console\Commands;

use App\Enums\CallAttemptStatus;
use App\Models\CallAttempt;
use Illuminate\Console\Command;

class DetectStaleCallAttemptsCommand extends Command
{
    protected $signature = 'calls:detect-stale';

    protected $description = 'Flag submitted call attempts that never received an ePBX webhook within the stale threshold';

    public function handle(): int
    {
        $minutes = max(5, (int) config('epbx.stale_attempt_minutes', 15));
        $cutoff = now()->subMinutes($minutes);

        $affected = CallAttempt::query()
            ->whereIn('status', [CallAttemptStatus::SUBMITTED->value, CallAttemptStatus::SUBMITTING->value])
            ->whereNull('callback_received_at')
            ->where('started_at', '<=', $cutoff)
            ->update([
                'status' => CallAttemptStatus::STALE->value,
                'reconciliation_required' => true,
                'error_message' => "No webhook callback received within {$minutes} minutes; flagged for CDR reconciliation.",
            ]);

        $this->info("Flagged {$affected} stale call attempt(s) for reconciliation.");

        return self::SUCCESS;
    }
}
