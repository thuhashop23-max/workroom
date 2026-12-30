<?php

namespace App\Jobs;

use App\Models\PublishedPost;
use App\Services\SocialPublisherService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PublishSocialPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 460;

    public function __construct(public int $publishedPostId) {}

    public function handle(SocialPublisherService $publisherService): void
    {
        @set_time_limit(0);

        $post = PublishedPost::find($this->publishedPostId);
        if (! $post) {
            return;
        }

        $publisherService->publishPost($post);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('PublishSocialPostJob failed', [
            'published_post_id' => $this->publishedPostId,
            'error' => $exception->getMessage(),
        ]);

        $post = PublishedPost::find($this->publishedPostId);
        if ($post && $post->status === 'publishing') {
            $post->targetResults()
                ->whereIn('status', ['pending', 'publishing'])
                ->update([
                    'status' => 'failed',
                    'error_message' => $exception->getMessage(),
                ]);
            $post->update(['status' => 'failed']);
        }
    }
}
