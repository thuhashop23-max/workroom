<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\PublishSocialPostJob;
use App\Models\PublishedPost;
use App\Models\PublishedPostTarget;
use App\Models\SocialAccount;
use App\Models\TelegramChannel;
use App\Models\YoutubeAccount;
use App\Services\SocialPublisherService;
use App\Services\YouTubeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SocialPublisherController extends Controller
{
    public const MAX_UPLOAD_BYTES = 5368709120; // 5 GB
    public const MAX_UPLOAD_KB = 5242880; // 5 GB in KB
    public const ASYNC_PUBLISH_THRESHOLD_BYTES = 26214400; // 25 MB

    public function __construct(
        protected SocialPublisherService $publisherService,
        protected YouTubeService $youtubeService
    ) {}

    /**
     * List connected Facebook Pages, Instagram accounts & YouTube Channels.
     */
    public function accounts(): JsonResponse
    {
        $metaAccounts = SocialAccount::where('is_active', true)
            ->whereIn('platform', ['facebook_page', 'instagram_business'])
            ->orderBy('platform')
            ->orderBy('name')
            ->get(['id', 'platform', 'account_id', 'name', 'username', 'profile_picture_url', 'status']);

        $ytAccounts = YoutubeAccount::where('is_active', true)
            ->orderBy('channel_title')
            ->get(['id', 'channel_id', 'channel_title', 'thumbnail_url', 'is_active', 'last_error']);

        $tgAccounts = TelegramChannel::where('is_active', true)
            ->orderBy('title')
            ->get(['id', 'chat_id', 'title', 'bot_username', 'is_active', 'last_error']);

        return response()->json([
            'status' => 'success',
            'data' => [
                'facebook' => $metaAccounts->where('platform', 'facebook_page')->values(),
                'instagram' => $metaAccounts->where('platform', 'instagram_business')->values(),
                'youtube' => $ytAccounts,
                'telegram' => $tgAccounts,
            ],
        ]);
    }

    /**
     * Connect or update a YouTube Channel using OAuth 2.0 refresh token.
     */
    public function connectYoutube(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'channel_title' => 'required|string|max:255',
            'channel_id' => 'nullable|string|max:100',
            'client_id' => 'required|string',
            'client_secret' => 'required|string',
            'refresh_token' => 'required|string',
        ]);

        // Validate refresh token with Google OAuth
        $tokenRes = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $validated['client_id'],
            'client_secret' => $validated['client_secret'],
            'refresh_token' => $validated['refresh_token'],
            'grant_type' => 'refresh_token',
        ]);

        if (! $tokenRes->successful() || empty($tokenRes->json('access_token'))) {
            $err = $tokenRes->json('error_description') ?? $tokenRes->json('error') ?? 'Invalid Google OAuth credentials or refresh token.';
            return response()->json([
                'status' => 'error',
                'message' => 'YouTube connection failed: ' . $err,
            ], 422);
        }

        $accessToken = (string) $tokenRes->json('access_token');
        $channelId = $validated['channel_id'] ?? null;
        $channelTitle = $validated['channel_title'];
        $thumbnail = null;

        // Fetch channel info from YouTube Data API v3
        try {
            $chRes = Http::withToken($accessToken)->timeout(10)->get('https://www.googleapis.com/youtube/v3/channels', [
                'part' => 'snippet',
                'mine' => 'true',
            ]);
            if ($chRes->successful() && ! empty($chRes->json('items.0.id'))) {
                $item = $chRes->json('items.0');
                $channelId = $item['id'];
                $channelTitle = $item['snippet']['title'] ?? $channelTitle;
                $thumbnail = $item['snippet']['thumbnails']['default']['url'] ?? null;
            }
        } catch (\Throwable) {
            // Keep provided title/id
        }

        $channelId = $channelId ?: ('yt_' . Str::random(10));

        $yt = YoutubeAccount::updateOrCreate(
            ['channel_id' => $channelId],
            [
                'channel_title' => $channelTitle,
                'thumbnail_url' => $thumbnail,
                'client_id' => $validated['client_id'],
                'client_secret' => $validated['client_secret'],
                'refresh_token' => $validated['refresh_token'],
                'access_token' => $accessToken,
                'token_expires_at' => now()->addSeconds((int) ($tokenRes->json('expires_in') ?? 3500)),
                'is_active' => true,
                'last_error' => null,
            ]
        );

        // Mirror into SocialAccount & kick off initial videos/comments sync
        $this->youtubeService->syncToSocialAccount($yt);
        try {
            $this->youtubeService->syncChannelVideosAndComments($yt, 25, 100);
        } catch (\Throwable) {
            // Non-blocking
        }

        return response()->json([
            'status' => 'success',
            'message' => "YouTube channel '{$yt->channel_title}' connected successfully.",
            'data' => $yt,
        ], 201);
    }

    /**
     * Disconnect a YouTube Channel.
     */
    public function deleteYoutube(YoutubeAccount $youtubeAccount): JsonResponse
    {
        $title = $youtubeAccount->channel_title;
        $channelId = $youtubeAccount->channel_id;
        $youtubeAccount->delete();

        SocialAccount::where('platform', 'youtube_channel')
            ->where('account_id', $channelId)
            ->delete();

        return response()->json([
            'status' => 'success',
            'message' => "YouTube channel '{$title}' removed.",
        ]);
    }

    /**
     * Connect or update a Telegram Channel/Group via Bot Token.
     */
    public function connectTelegram(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'chat_id' => 'required|string|max:120',
            'title' => 'nullable|string|max:255',
            'bot_token' => 'required|string',
        ]);

        $botToken = trim($validated['bot_token']);
        $chatId = trim($validated['chat_id']);

        $meRes = Http::timeout(12)->get("https://api.telegram.org/bot{$botToken}/getMe");
        if (! $meRes->successful() || ! $meRes->json('ok')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid Telegram Bot Token. Please double-check with @BotFather.',
            ], 422);
        }

        $botUsername = $meRes->json('result.username');
        $title = trim((string) ($validated['title'] ?? ''));

        // Try fetching channel/group title automatically
        try {
            $chatRes = Http::timeout(12)->get("https://api.telegram.org/bot{$botToken}/getChat", [
                'chat_id' => $chatId,
            ]);
            if ($chatRes->successful() && $chatRes->json('ok')) {
                $title = $chatRes->json('result.title') ?: ($title ?: $chatId);
            }
        } catch (\Throwable) {
            // Keep manual title
        }

        $title = $title ?: $chatId;

        $tg = TelegramChannel::updateOrCreate(
            ['chat_id' => $chatId],
            [
                'title' => $title,
                'bot_username' => $botUsername,
                'bot_token' => $botToken,
                'is_active' => true,
                'last_error' => null,
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => "Telegram destination '{$tg->title}' connected!",
            'data' => $tg,
        ], 201);
    }

    /**
     * Disconnect a Telegram Channel.
     */
    public function deleteTelegram(TelegramChannel $telegramChannel): JsonResponse
    {
        $title = $telegramChannel->title;
        $telegramChannel->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Telegram destination '{$title}' removed.",
        ]);
    }

    /**
     * List published/scheduled posts with per-platform results.
     */
    public function index(Request $request): JsonResponse
    {
        $posts = PublishedPost::with(['user:id,name', 'targetResults'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $posts->items(),
            'meta' => [
                'current_page' => $posts->currentPage(),
                'last_page' => $posts->lastPage(),
                'total' => $posts->total(),
            ],
        ]);
    }

    /**
     * Receive a chunk of a large media upload (supports up to 5 GB cleanly through proxies/Cloudflare).
     */
    public function uploadChunk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'chunk_index' => 'required|integer|min:0',
            'total_chunks' => 'required|integer|min:1|max:5000',
            'total_size' => 'required|integer|min:1|max:' . self::MAX_UPLOAD_BYTES,
            'filename' => 'required|string|max:255',
            'mime_type' => 'nullable|string|max:120',
            'chunk' => 'required|file|max:65536', // Up to 64 MB per chunk
        ]);

        $ext = strtolower(pathinfo($validated['filename'], PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'mov', 'webm', 'm4v', 'mkv', 'avi'];
        if (! in_array($ext, $allowedExts, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unsupported file type. Allowed: JPG, PNG, WEBP, GIF, MP4, MOV, WEBM, M4V, MKV, AVI.',
            ], 422);
        }

        $chunksDir = public_path('uploads/publisher/chunks');
        if (! File::isDirectory($chunksDir)) {
            File::makeDirectory($chunksDir, 0755, true, true);
        }

        $partPath = $chunksDir . DIRECTORY_SEPARATOR . $validated['upload_id'] . '.part';
        $chunkIndex = (int) $validated['chunk_index'];
        $totalChunks = (int) $validated['total_chunks'];

        $mode = $chunkIndex === 0 ? 'wb' : 'ab';
        $in = fopen($request->file('chunk')->getRealPath(), 'rb');
        $out = fopen($partPath, $mode);

        if (! $in || ! $out) {
            if (is_resource($in)) fclose($in);
            if (is_resource($out)) fclose($out);
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to write uploaded chunk on server.',
            ], 500);
        }

        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        clearstatcache(true, $partPath);
        $currentSize = filesize($partPath) ?: 0;
        if ($currentSize > self::MAX_UPLOAD_BYTES) {
            @unlink($partPath);
            return response()->json([
                'status' => 'error',
                'message' => 'File exceeds the 5 GB maximum upload limit.',
            ], 422);
        }

        if ($chunkIndex < $totalChunks - 1) {
            return response()->json([
                'status' => 'success',
                'data' => [
                    'done' => false,
                    'chunk_index' => $chunkIndex,
                    'received_bytes' => $currentSize,
                ],
            ]);
        }

        // Final chunk received -> move into uploads/publisher
        $targetDir = public_path('uploads/publisher');
        if (! File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true, true);
        }

        $finalFilename = 'pub_' . time() . '_' . Str::random(8) . '.' . $ext;
        $finalPath = $targetDir . DIRECTORY_SEPARATOR . $finalFilename;
        if (! @rename($partPath, $finalPath)) {
            File::move($partPath, $finalPath);
        }

        $videoExts = ['mp4', 'mov', 'webm', 'm4v', 'mkv', 'avi'];
        $mime = (string) ($validated['mime_type'] ?? (mime_content_type($finalPath) ?: ''));
        $mediaType = (str_starts_with($mime, 'video/') || in_array($ext, $videoExts, true)) ? 'video' : 'image';
        $mediaUrl = url("uploads/publisher/{$finalFilename}");

        $uploadToken = 'upl_' . Str::random(36);
        Cache::put("publisher_upload:{$uploadToken}", [
            'user_id' => $request->user()?->id,
            'media_path' => $finalPath,
            'media_url' => $mediaUrl,
            'media_type' => $mediaType,
            'size_bytes' => $currentSize,
        ], now()->addHours(2));

        return response()->json([
            'status' => 'success',
            'data' => [
                'done' => true,
                'upload_token' => $uploadToken,
                'media_type' => $mediaType,
                'media_url' => $mediaUrl,
                'size_bytes' => $currentSize,
            ],
        ], 201);
    }

    /**
     * Upload media and create/publish a multi-platform post (supports up to 5 GB).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'caption' => 'nullable|string|max:5000',
            'hashtags' => 'nullable|string|max:1000',
            'post_format' => 'nullable|in:post,video,reel',
            'youtube_visibility' => 'nullable|in:public,unlisted,private',
            'youtube_is_short' => 'nullable|boolean',
            'targets' => 'required|string', // JSON array from FormData
            'media' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,mp4,mov,webm,m4v,mkv,avi|max:' . self::MAX_UPLOAD_KB,
            'upload_token' => 'nullable|string|max:100',
            'publish_now' => 'nullable|boolean',
        ]);

        $targets = json_decode($validated['targets'], true);
        if (! is_array($targets) || empty($targets)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please select at least one destination (Facebook Page, Instagram, or YouTube).',
            ], 422);
        }

        $mediaType = 'text';
        $mediaUrl = null;
        $mediaPath = null;
        $mediaSize = 0;

        if (! empty($validated['upload_token'])) {
            $cached = Cache::pull('publisher_upload:' . $validated['upload_token']);
            if (! is_array($cached) || empty($cached['media_path']) || ! file_exists($cached['media_path'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Uploaded media session expired or missing. Please upload the file again.',
                ], 422);
            }
            $mediaType = $cached['media_type'];
            $mediaPath = $cached['media_path'];
            $mediaUrl = $cached['media_url'];
            $mediaSize = (int) ($cached['size_bytes'] ?? filesize($mediaPath) ?: 0);
        } elseif ($request->hasFile('media') && $request->file('media')->isValid()) {
            $file = $request->file('media');
            $mime = (string) $file->getMimeType();
            $ext = strtolower($file->getClientOriginalExtension() ?: (str_starts_with($mime, 'video/') ? 'mp4' : 'jpg'));
            $videoExts = ['mp4', 'mov', 'webm', 'm4v', 'mkv', 'avi'];
            $mediaType = (str_starts_with($mime, 'video/') || in_array($ext, $videoExts, true)) ? 'video' : 'image';

            $targetDir = public_path('uploads/publisher');
            if (! File::isDirectory($targetDir)) {
                File::makeDirectory($targetDir, 0755, true, true);
            }

            $filename = 'pub_' . time() . '_' . Str::random(8) . '.' . $ext;
            $file->move($targetDir, $filename);

            $mediaPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
            $mediaUrl = url("uploads/publisher/{$filename}");
            $mediaSize = filesize($mediaPath) ?: 0;
        }

        if ($mediaType === 'text' && empty(trim((string) ($validated['caption'] ?? '')))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please enter a caption or upload an image/video.',
            ], 422);
        }

        $defaultFormat = $validated['post_format'] ?? ($mediaType === 'video' ? 'video' : 'post');
        if ($mediaType !== 'video' && in_array($defaultFormat, ['video', 'reel'], true)) {
            $defaultFormat = 'post';
        }

        $post = PublishedPost::create([
            'user_id' => $request->user()?->id,
            'title' => $validated['title'] ?? null,
            'caption' => $validated['caption'] ?? '',
            'hashtags' => $validated['hashtags'] ?? null,
            'media_type' => $mediaType,
            'post_format' => $defaultFormat,
            'media_url' => $mediaUrl,
            'media_path' => $mediaPath,
            'youtube_visibility' => $validated['youtube_visibility'] ?? 'public',
            'youtube_is_short' => $request->boolean('youtube_is_short', $defaultFormat === 'reel'),
            'targets' => $targets,
            'status' => 'draft',
        ]);

        foreach ($targets as $t) {
            $platform = $t['platform'] ?? null;
            $accountId = $t['id'] ?? null;
            $name = $t['name'] ?? 'Unknown';
            if (! in_array($platform, ['facebook_page', 'instagram_business', 'youtube', 'telegram'], true)) {
                continue;
            }

            $targetFormat = $t['format'] ?? $defaultFormat;
            if (! in_array($targetFormat, ['post', 'video', 'reel'], true)) {
                $targetFormat = $defaultFormat;
            }
            if ($mediaType !== 'video' && in_array($targetFormat, ['video', 'reel'], true)) {
                $targetFormat = 'post';
            }

            PublishedPostTarget::create([
                'published_post_id' => $post->id,
                'platform' => $platform,
                'post_format' => $targetFormat,
                'social_account_id' => $accountId,
                'account_name' => $name,
                'status' => 'pending',
            ]);
        }

        $publishNow = $request->has('publish_now') ? $request->boolean('publish_now') : true;
        $queuedForBackground = false;

        if ($publishNow) {
            // Queue large video uploads (> 25 MB) so the browser never times out while uploading to YouTube/Facebook
            if ($mediaType === 'video' && $mediaSize > self::ASYNC_PUBLISH_THRESHOLD_BYTES) {
                $post->update(['status' => 'publishing']);
                PublishSocialPostJob::dispatch($post->id);
                $post->load('targetResults');
                $queuedForBackground = true;
            } else {
                $post = $this->publisherService->publishPost($post);
            }
        } else {
            $post->load('targetResults');
        }

        return response()->json([
            'status' => 'success',
            'message' => $queuedForBackground
                ? 'Video uploaded! Publishing to selected platforms in the background — status will update automatically below.'
                : ($publishNow
                    ? ($post->status === 'published'
                        ? 'Published to all selected platforms!'
                        : ($post->status === 'partial'
                            ? 'Published with some warnings/failures. Check platform statuses below.'
                            : 'Publishing finished with errors. Check platform details below.'))
                    : 'Draft saved successfully.'),
            'data' => $post,
        ], 201);
    }

    /**
     * Retry publishing failed or pending targets of an existing post.
     */
    public function publish(PublishedPost $publishedPost): JsonResponse
    {
        $mediaSize = ($publishedPost->media_path && file_exists($publishedPost->media_path))
            ? (filesize($publishedPost->media_path) ?: 0)
            : 0;

        if ($publishedPost->media_type === 'video' && $mediaSize > self::ASYNC_PUBLISH_THRESHOLD_BYTES) {
            $publishedPost->update(['status' => 'publishing']);
            PublishSocialPostJob::dispatch($publishedPost->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Large video retry queued in the background — status will update automatically.',
                'data' => $publishedPost->fresh(['targetResults']),
            ]);
        }

        $post = $this->publisherService->publishPost($publishedPost);

        return response()->json([
            'status' => 'success',
            'message' => 'Publish attempt completed.',
            'data' => $post,
        ]);
    }

    /**
     * Delete a published post record and local media file.
     */
    public function destroy(PublishedPost $publishedPost): JsonResponse
    {
        if ($publishedPost->media_path && File::exists($publishedPost->media_path)) {
            File::delete($publishedPost->media_path);
        }

        $publishedPost->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Post removed from history.',
        ]);
    }
}
