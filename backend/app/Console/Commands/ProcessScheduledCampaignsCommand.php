<?php

namespace App\Console\Commands;

use App\Enums\CampaignStatus;
use App\Jobs\DispatchCampaignBatchJob;
use App\Models\Campaign;
use Illuminate\Console\Command;

class ProcessScheduledCampaignsCommand extends Command
{
    protected $signature = 'campaigns:process-scheduled';

    protected $description = 'Transition due scheduled campaigns into running state when their calling window is open';

    public function handle(): int
    {
        $due = Campaign::query()
            ->where('status', CampaignStatus::SCHEDULED->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->get();

        $launched = 0;
        foreach ($due as $campaign) {
            if (! $campaign->isWithinCallingWindow()) {
                continue;
            }

            $campaign->forceFill([
                'status' => CampaignStatus::RUNNING,
                'launched_at' => now(),
                'status_reason' => null,
            ])->save();

            DispatchCampaignBatchJob::dispatch($campaign->id);
            $launched++;
        }

        $this->info("Launched {$launched} scheduled campaign(s).");

        return self::SUCCESS;
    }
}
