<?php

namespace App\Jobs;

use App\Enums\CampaignStatus;
use App\Enums\ExecutionMode;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\IntegrationSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Fans out pending campaign recipients into rate-paced ProcessCallAttemptJob queue items.
 */
class DispatchCampaignBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $campaignId) {}

    public function handle(): void
    {
        $campaign = Campaign::query()->find($this->campaignId);
        if (! $campaign || ! $campaign->status->allowsDispatch()) {
            return;
        }

        $setting = IntegrationSetting::epbx();
        $cpm = max(1, min(
            (int) ($campaign->calls_per_minute ?: 10),
            (int) ($setting->calls_per_minute ?: 10),
            120 // Official ePBX rate ceiling
        ));

        $delayStepSeconds = $campaign->execution_mode === ExecutionMode::MOCK
            ? 0
            : max(1, (int) ceil(60 / $cpm));

        $index = 0;
        CampaignRecipient::query()
            ->where('campaign_id', $campaign->id)
            ->where('is_excluded', false)
            ->where('status', RecipientStatus::PENDING->value)
            ->orderBy('id')
            ->chunkById(100, function ($recipients) use ($campaign, $delayStepSeconds, &$index) {
                $campaign->refresh();
                if (! $campaign->status->allowsDispatch()) {
                    return false;
                }

                foreach ($recipients as $recipient) {
                    $recipient->update(['status' => RecipientStatus::QUEUED]);
                    $delaySeconds = $delayStepSeconds * $index;

                    $job = ProcessCallAttemptJob::dispatch($campaign->id, $recipient->id);
                    if ($delaySeconds > 0) {
                        $job->delay(now()->addSeconds($delaySeconds));
                    }
                    $index++;
                }

                return true;
            });

        // If no eligible recipients remain, complete campaign cleanly
        if ($index === 0) {
            $open = $campaign->recipients()
                ->where('is_excluded', false)
                ->whereIn('status', [
                    RecipientStatus::PENDING->value,
                    RecipientStatus::QUEUED->value,
                    RecipientStatus::CALLING->value,
                    RecipientStatus::RETRY_SCHEDULED->value,
                ])->count();

            if ($open === 0 && $campaign->status === CampaignStatus::RUNNING) {
                $campaign->forceFill([
                    'status' => CampaignStatus::COMPLETED,
                    'completed_at' => now(),
                ])->save();
            }
        }
    }
}
