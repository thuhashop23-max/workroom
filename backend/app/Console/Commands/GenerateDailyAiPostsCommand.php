<?php

namespace App\Console\Commands;

use App\Models\ContentProfile;
use App\Services\OpenAiContentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class GenerateDailyAiPostsCommand extends Command
{
    protected $signature = 'ai-studio:generate-daily';

    protected $description = 'Automatically generate daily static post ideas & image prompts for active Content Profiles';

    public function handle(OpenAiContentService $openAi): int
    {
        $cfg = $openAi->getConfig();
        if (! $cfg['configured']) {
            return self::SUCCESS;
        }

        $nowDhaka = now('Asia/Dhaka');
        $todayStr = $nowDhaka->toDateString();
        $currentHourMin = $nowDhaka->format('H:i');

        $profiles = ContentProfile::where('is_active', true)
            ->where('auto_generate_enabled', true)
            ->get();

        $generatedTotal = 0;

        foreach ($profiles as $profile) {
            $alreadyRanToday = $profile->last_generated_at
                && $profile->last_generated_at->copy()->setTimezone('Asia/Dhaka')->toDateString() === $todayStr;

            if ($alreadyRanToday) {
                continue;
            }

            $scheduledTime = trim((string) ($profile->schedule_time ?: '09:00'));
            if ($currentHourMin < $scheduledTime) {
                continue;
            }

            try {
                $created = $openAi->generateSuggestions($profile, (int) ($profile->daily_post_count ?: 2));
                $generatedTotal += count($created);
                $this->info("Generated " . count($created) . " daily posts for profile '{$profile->name}'.");
            } catch (\Throwable $e) {
                Log::warning("Daily AI post generation failed for profile {$profile->id}: " . $e->getMessage());
                $this->warn("Failed for '{$profile->name}': {$e->getMessage()}");
            }
        }

        $this->info("Daily AI Content Studio run complete ({$generatedTotal} total suggestions created).");

        return self::SUCCESS;
    }
}
