<?php

namespace App\Services;

use App\Models\PublishedPost;
use App\Models\PublishedPostTarget;
use App\Models\SocialAccount;
use App\Models\TelegramChannel;
use App\Models\YoutubeAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SocialPublisherService
{
    public function publishPost(PublishedPost $post): PublishedPost
    {
        $post->update(['status' => 'publishing']);
        $targets = $post->targetResults()->whereIn('status', ['pending', 'failed'])->get();

        foreach ($targets as $target) {
            $target->update(['status' => 'publishing', 'error_message' => null]);

            try {
                if ($target->platform === 'facebook_page') {
                    $account = SocialAccount::find($target->social_account_id);
                    if (! $account || ! $account->is_active) {
                        throw new \RuntimeException('Facebook Page account is missing or disconnected.');
                    }
                    $this->publishToFacebook($post, $account, $target);
                } elseif ($target->platform === 'instagram_business') {
                    $account = SocialAccount::find($target->social_account_id);
                    if (! $account || ! $account->is_active) {
                        throw new \RuntimeException('Instagram account is missing or disconnected.');
                    }
                    $this->publishToInstagram($post, $account, $target);
                } elseif ($target->platform === 'youtube') {
                    $yt = YoutubeAccount::find($target->social_account_id);
                    if (! $yt || ! $yt->is_active) {
                        throw new \RuntimeException('YouTube channel is missing or disconnected.');
                    }
                    $this->publishToYouTube($post, $yt, $target);
                } elseif ($target->platform === 'telegram') {
                    $tg = TelegramChannel::find($target->social_account_id);
                    if (! $tg || ! $tg->is_active) {
                        throw new \RuntimeException('Telegram channel is missing or disconnected.');
                    }
                    $this->publishToTelegram($post, $tg, $target);
                }
            } catch (\Throwable $e) {
                Log::error('SocialPublisher target failed', [
                    'post_id' => $post->id,
                    'target_id' => $target->id,
                    'platform' => $target->platform,
                    'error' => $e->getMessage(),
                ]);
                $target->update([
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                ]);
            }
        }

        $all = $post->targetResults()->get();
        $publishedCount = $all->where('status', 'published')->count();
        $failedCount = $all->where('status', 'failed')->count();

        $overall = 'failed';
        if ($publishedCount > 0 && $failedCount === 0) {
            $overall = 'published';
        } elseif ($publishedCount > 0 && $failedCount > 0) {
            $overall = 'partial';
        }

        $post->update([
            'status' => $overall,
            'published_at' => $publishedCount > 0 ? now() : null,
        ]);

        return $post->fresh(['targetResults']);
    }

    protected function publishToFacebook(PublishedPost $post, SocialAccount $account, PublishedPostTarget $target): void
    {
        $version = config('services.meta.graph_version', 'v19.0');
        $pageId = $account->account_id;
        $token = $account->access_token;
        $caption = $post->fullCaption();

        if ($post->media_type === 'image') {
            $payload = [
                'caption' => $caption,
                'access_token' => $token,
            ];
            if ($post->media_path && file_exists($post->media_path)) {
                $res = Http::timeout(60)
                    ->attach('source', file_get_contents($post->media_path), basename($post->media_path))
                    ->post("https://graph.facebook.com/{$version}/{$pageId}/photos", $payload);
            } else {
                $payload['url'] = $post->media_url;
                $res = Http::timeout(60)->post("https://graph.facebook.com/{$version}/{$pageId}/photos", $payload);
            }
        } elseif ($post->media_type === 'video') {
            $payload = [
                'description' => $caption,
                'title' => $post->title ?: mb_substr($caption, 0, 80),
                'access_token' => $token,
            ];
            if ($post->media_path && file_exists($post->media_path)) {
                $res = Http::timeout(180)
                    ->attach('source', fopen($post->media_path, 'r'), basename($post->media_path))
                    ->post("https://graph-video.facebook.com/{$version}/{$pageId}/videos", $payload);
            } else {
                $payload['file_url'] = $post->media_url;
                $res = Http::timeout(180)->post("https://graph-video.facebook.com/{$version}/{$pageId}/videos", $payload);
            }
        } else {
            $res = Http::timeout(30)->post("https://graph.facebook.com/{$version}/{$pageId}/feed", [
                'message' => $caption,
                'access_token' => $token,
            ]);
        }

        if (! $res->successful()) {
            $err = $res->json('error.message') ?? ('Facebook Graph API HTTP ' . $res->status());
            throw new \RuntimeException($err);
        }

        $postId = (string) ($res->json('post_id') ?? $res->json('id') ?? '');
        $target->update([
            'status' => 'published',
            'platform_post_id' => $postId,
            'permalink' => $postId ? "https://www.facebook.com/{$postId}" : null,
            'published_at' => now(),
        ]);
    }

    protected function publishToInstagram(PublishedPost $post, SocialAccount $account, PublishedPostTarget $target): void
    {
        if ($post->media_type === 'text' || empty($post->media_url)) {
            $target->update([
                'status' => 'skipped',
                'error_message' => 'Instagram requires an image or video. Text-only posts are skipped.',
            ]);
            return;
        }

        $version = config('services.meta.graph_version', 'v19.0');
        $igId = $account->account_id;
        $token = $account->access_token;
        $caption = $post->fullCaption();

        $containerPayload = [
            'caption' => $caption,
            'access_token' => $token,
        ];

        if ($post->media_type === 'video') {
            $containerPayload['media_type'] = 'REELS';
            $containerPayload['video_url'] = $post->media_url;
        } else {
            $containerPayload['image_url'] = $post->media_url;
        }

        $createRes = Http::timeout(60)->post("https://graph.facebook.com/{$version}/{$igId}/media", $containerPayload);
        if (! $createRes->successful()) {
            $err = $createRes->json('error.message') ?? ('Instagram container HTTP ' . $createRes->status());
            throw new \RuntimeException($err);
        }

        $creationId = (string) $createRes->json('id');

        // For videos, poll briefly until container finishes processing
        if ($post->media_type === 'video') {
            $ready = false;
            for ($i = 0; $i < 12; $i++) {
                sleep(3);
                $statusRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/{$creationId}", [
                    'fields' => 'status_code',
                    'access_token' => $token,
                ]);
                $code = strtoupper((string) $statusRes->json('status_code'));
                if ($code === 'FINISHED') {
                    $ready = true;
                    break;
                }
                if ($code === 'ERROR' || $code === 'EXPIRED') {
                    throw new \RuntimeException("Instagram video processing failed ({$code}).");
                }
            }
            if (! $ready) {
                throw new \RuntimeException('Instagram video is still processing. Please retry in a minute.');
            }
        }

        $pubRes = Http::timeout(60)->post("https://graph.facebook.com/{$version}/{$igId}/media_publish", [
            'creation_id' => $creationId,
            'access_token' => $token,
        ]);

        if (! $pubRes->successful()) {
            $err = $pubRes->json('error.message') ?? ('Instagram publish HTTP ' . $pubRes->status());
            throw new \RuntimeException($err);
        }

        $igMediaId = (string) $pubRes->json('id');
        $permalink = null;
        try {
            $pRes = Http::timeout(10)->get("https://graph.facebook.com/{$version}/{$igMediaId}", [
                'fields' => 'permalink',
                'access_token' => $token,
            ]);
            $permalink = $pRes->json('permalink');
        } catch (\Throwable) {
            // Non-blocking
        }

        $target->update([
            'status' => 'published',
            'platform_post_id' => $igMediaId,
            'permalink' => $permalink,
            'published_at' => now(),
        ]);
    }

    protected function publishToYouTube(PublishedPost $post, YoutubeAccount $ytAccount, PublishedPostTarget $target): void
    {
        if ($post->media_type !== 'video' || empty($post->media_path) || ! file_exists($post->media_path)) {
            $target->update([
                'status' => 'skipped',
                'error_message' => 'YouTube Data API only supports video & Shorts uploads (static images/text are skipped).',
            ]);
            return;
        }

        // Refresh OAuth 2.0 access token
        $tokenRes = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $ytAccount->client_id,
            'client_secret' => $ytAccount->client_secret,
            'refresh_token' => $ytAccount->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if (! $tokenRes->successful() || empty($tokenRes->json('access_token'))) {
            $err = $tokenRes->json('error_description') ?? $tokenRes->json('error') ?? 'Failed to refresh YouTube OAuth token.';
            $ytAccount->update(['last_error' => $err]);
            throw new \RuntimeException($err);
        }

        $accessToken = (string) $tokenRes->json('access_token');
        $ytAccount->update([
            'access_token' => $accessToken,
            'token_expires_at' => now()->addSeconds((int) ($tokenRes->json('expires_in') ?? 3500)),
            'last_error' => null,
        ]);

        $title = trim((string) ($post->title ?: mb_substr($post->caption ?: 'New Video', 0, 95)));
        $description = $post->fullCaption();
        if ($post->youtube_is_short && ! str_contains(strtolower($title . ' ' . $description), '#shorts')) {
            $title = mb_substr($title . ' #Shorts', 0, 100);
        }

        $fileSize = filesize($post->media_path);
        $mimeType = mime_content_type($post->media_path) ?: 'video/mp4';

        // 1. Initialize Resumable Upload Session
        $initRes = Http::withToken($accessToken)
            ->withHeaders([
                'X-Upload-Content-Length' => (string) $fileSize,
                'X-Upload-Content-Type' => $mimeType,
            ])
            ->timeout(30)
            ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                'snippet' => [
                    'title' => $title,
                    'description' => $description,
                    'categoryId' => '22',
                ],
                'status' => [
                    'privacyStatus' => $post->youtube_visibility ?: 'public',
                    'selfDeclaredMadeForKids' => false,
                ],
            ]);

        if (! $initRes->successful()) {
            $err = $initRes->json('error.message') ?? ('YouTube upload init HTTP ' . $initRes->status());
            throw new \RuntimeException($err);
        }

        $uploadUrl = $initRes->header('Location');
        if (empty($uploadUrl)) {
            throw new \RuntimeException('YouTube did not return a resumable upload Location URL.');
        }

        // 2. Upload video bytes
        $stream = fopen($post->media_path, 'rb');
        $uploadRes = Http::withHeaders([
            'Content-Type' => $mimeType,
            'Content-Length' => (string) $fileSize,
        ])
            ->timeout(300)
            ->withBody($stream, $mimeType)
            ->put($uploadUrl);

        if (is_resource($stream)) {
            fclose($stream);
        }

        if (! $uploadRes->successful()) {
            $err = $uploadRes->json('error.message') ?? ('YouTube video upload HTTP ' . $uploadRes->status());
            throw new \RuntimeException($err);
        }

        $videoId = (string) $uploadRes->json('id');
        $permalink = $videoId ? "https://www.youtube.com/watch?v={$videoId}" : null;

        // Also register the newly published YouTube video in SocialPost so comments sync cleanly
        if ($videoId !== '') {
            try {
                $ytSocial = SocialAccount::where('platform', 'youtube_channel')
                    ->where('account_id', $ytAccount->channel_id)
                    ->first();
                if ($ytSocial) {
                    \App\Models\SocialPost::updateOrCreate(
                        [
                            'social_account_id' => $ytSocial->id,
                            'platform_post_id' => $videoId,
                        ],
                        [
                            'message' => trim($title . ($description !== '' ? "\n\n" . $description : '')),
                            'media_url' => "https://i.ytimg.com/vi/{$videoId}/hqdefault.jpg",
                            'permalink' => $permalink,
                            'published_at' => now(),
                            'is_auto_reply_enabled' => true,
                        ]
                    );
                }
            } catch (\Throwable) {
                // Non-blocking
            }
        }

        $target->update([
            'status' => 'published',
            'platform_post_id' => $videoId,
            'permalink' => $permalink,
            'published_at' => now(),
        ]);
    }

    protected function publishToTelegram(PublishedPost $post, TelegramChannel $tg, PublishedPostTarget $target): void
    {
        $botToken = $tg->bot_token;
        $chatId = $tg->chat_id;
        $caption = $post->fullCaption();
        $baseUrl = "https://api.telegram.org/bot{$botToken}";

        if ($post->media_type === 'image') {
            if ($post->media_path && file_exists($post->media_path)) {
                $res = Http::timeout(60)
                    ->attach('photo', file_get_contents($post->media_path), basename($post->media_path))
                    ->post("{$baseUrl}/sendPhoto", [
                        'chat_id' => $chatId,
                        'caption' => mb_substr($caption, 0, 1024),
                    ]);
            } else {
                $res = Http::timeout(60)->post("{$baseUrl}/sendPhoto", [
                    'chat_id' => $chatId,
                    'photo' => $post->media_url,
                    'caption' => mb_substr($caption, 0, 1024),
                ]);
            }
        } elseif ($post->media_type === 'video') {
            if ($post->media_path && file_exists($post->media_path)) {
                $res = Http::timeout(180)
                    ->attach('video', fopen($post->media_path, 'r'), basename($post->media_path))
                    ->post("{$baseUrl}/sendVideo", [
                        'chat_id' => $chatId,
                        'caption' => mb_substr($caption, 0, 1024),
                        'supports_streaming' => 'true',
                    ]);
            } else {
                $res = Http::timeout(180)->post("{$baseUrl}/sendVideo", [
                    'chat_id' => $chatId,
                    'video' => $post->media_url,
                    'caption' => mb_substr($caption, 0, 1024),
                ]);
            }
        } else {
            $res = Http::timeout(30)->post("{$baseUrl}/sendMessage", [
                'chat_id' => $chatId,
                'text' => mb_substr($caption, 0, 4096),
            ]);
        }

        if (! $res->successful() || ! $res->json('ok')) {
            $err = $res->json('description') ?? ('Telegram API HTTP ' . $res->status());
            $tg->update(['last_error' => $err]);
            throw new \RuntimeException($err);
        }

        $messageId = (string) ($res->json('result.message_id') ?? '');
        $permalink = null;
        if ($messageId && str_starts_with($chatId, '@')) {
            $username = ltrim($chatId, '@');
            $permalink = "https://t.me/{$username}/{$messageId}";
        }

        $tg->update(['last_error' => null]);

        $target->update([
            'status' => 'published',
            'platform_post_id' => $messageId,
            'permalink' => $permalink,
            'published_at' => now(),
        ]);
    }
}
