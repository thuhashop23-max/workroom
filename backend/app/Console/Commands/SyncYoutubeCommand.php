<?php

namespace App\Console\Commands;

use App\Services\YouTubeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncYoutubeCommand extends Command
{
    protected $signature = 'youtube:sync';

    protected $description = 'Automatically pull recent YouTube channel videos/Shorts and comments into Social Comments';

    public function handle(YouTubeService $youtubeService): int
    {
        try {
            $summary = $youtubeService->syncAllActiveChannels();
            $this->info("YouTube sync complete: {$summary['videos_synced']} videos, {$summary['comments_synced']} comments across {$summary['channels_count']} channel(s).");

            if (! empty($summary['errors'])) {
                $this->warn('Warnings: ' . implode(' | ', $summary['errors']));
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('Scheduled YouTube Sync failed: ' . $e->getMessage());
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
