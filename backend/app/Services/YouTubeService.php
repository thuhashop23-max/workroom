<?php

namespace App\Services;

use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\SocialPost;
use App\Models\SystemSetting;
use App\Models\YoutubeAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class YouTubeService
{
    public const OAUTH_SCOPES = [
        'https://www.googleapis.com/auth/youtube.upload',
        'https://www.googleapis.com/auth/youtube.readonly',
        'https://www.googleapis.com/auth/youtube.force-ssl',
    ];

    /**
     * Resolve Google OAuth App credentials (DB SystemSetting takes precedence over .env).
     */
    public function getOAuthConfig(?string $fallbackOrigin = null): array
    {
        $dbClientId = trim((string) SystemSetting::getValue('google_oauth_client_id', ''));
        $dbClientSecretEnc = (string) SystemSetting::getValue('google_oauth_client_secret', '');
        $dbClientSecret = '';

        if ($dbClientSecretEnc !== '') {
            try {
                $dbClientSecret = trim(Crypt::decryptString($dbClientSecretEnc));
            } catch (\Throwable) {
                $dbClientSecret = trim($dbClientSecretEnc);
            }
        }

        $envClientId = trim((string) config('services.google.client_id', ''));
        $envClientSecret = trim((string) config('services.google.client_secret', ''));

        $clientId = $dbClientId !== '' ? $dbClientId : $envClientId;
        $clientSecret = $dbClientSecret !== '' ? $dbClientSecret : $envClientSecret;

        $source = 'none';
        if ($dbClientId !== '' && $dbClientSecret !== '') {
            $source = 'database';
        } elseif ($envClientId !== '' && $envClientSecret !== '') {
            $source = 'env';
        }

        $configuredRedirect = trim((string) config('services.google.youtube_redirect_uri', ''));
        $baseUrl = rtrim($fallbackOrigin ?: (string) config('app.url', 'https://workroom.thuhashop.com'), '/');
        $redirectUri = $configuredRedirect !== '' ? $configuredRedirect : ($baseUrl . '/api/oauth/youtube/callback');

        return [
            'configured' => ($clientId !== '' && $clientSecret !== ''),
            'source' => $source,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'scopes' => self::OAUTH_SCOPES,
        ];
    }

    /**
     * Save Google OAuth Client ID & Secret into encrypted SystemSettings.
     */
    public function saveOAuthConfig(string $clientId, ?string $clientSecret, ?int $userId = null): array
    {
        SystemSetting::setValue('google_oauth_client_id', trim($clientId), 'google_oauth', 'string', $userId);

        if ($clientSecret !== null && trim($clientSecret) !== '') {
            SystemSetting::setValue(
                'google_oauth_client_secret',
                Crypt::encryptString(trim($clientSecret)),
                'google_oauth',
                'string',
                $userId
            );
        }

        return $this->getOAuthConfig();
    }

    /**
     * Build Google OAuth 2.0 authorization URL ("Continue with Google").
     */
    public function buildAuthorizationUrl(int $userId, string $returnPath = '/publisher', ?string $origin = null): string
    {
        $cfg = $this->getOAuthConfig($origin);
        if (! $cfg['configured']) {
            throw new \RuntimeException('Google OAuth Client ID and Client Secret are not configured yet.');
        }

        $safeReturnPath = str_starts_with($returnPath, '/') ? $returnPath : '/publisher';
        $state = Str::random(48);

        Cache::put("youtube_oauth_state:{$state}", [
            'user_id' => $userId,
            'return_path' => $safeReturnPath,
            'redirect_uri' => $cfg['redirect_uri'],
        ], now()->addMinutes(15));

        $params = http_build_query([
            'client_id' => $cfg['client_id'],
            'redirect_uri' => $cfg['redirect_uri'],
            'response_type' => 'code',
            'scope' => implode(' ', self::OAUTH_SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $params;
    }

    /**
     * Exchange OAuth authorization code for tokens, connect YouTube channel, mirror to SocialAccount & sync.
     */
    public function handleOAuthCallback(string $code, string $state, ?string $origin = null): array
    {
        $payload = Cache::pull("youtube_oauth_state:{$state}");
        if (! is_array($payload)) {
            throw new \RuntimeException('OAuth session expired or invalid state token. Please try connecting again.');
        }

        $cfg = $this->getOAuthConfig($origin);
        if (! $cfg['configured']) {
            throw new \RuntimeException('Google OAuth credentials are missing on the server.');
        }

        $redirectUri = $payload['redirect_uri'] ?? $cfg['redirect_uri'];

        $tokenRes = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
        ]);

        if (! $tokenRes->successful() || empty($tokenRes->json('access_token'))) {
            $err = $tokenRes->json('error_description') ?? $tokenRes->json('error') ?? 'Failed to exchange Google OAuth code.';
            throw new \RuntimeException($err);
        }

        $accessToken = (string) $tokenRes->json('access_token');
        $refreshToken = (string) ($tokenRes->json('refresh_token') ?? '');
        $expiresIn = (int) ($tokenRes->json('expires_in') ?? 3500);

        // Fetch channel details (snippet + uploads playlist)
        $chRes = Http::withToken($accessToken)->timeout(15)->get('https://www.googleapis.com/youtube/v3/channels', [
            'part' => 'snippet,contentDetails',
            'mine' => 'true',
        ]);

        if (! $chRes->successful()) {
            $err = $chRes->json('error.message') ?? 'Failed to read YouTube channel details. Ensure YouTube Data API v3 is enabled.';
            throw new \RuntimeException($err);
        }

        $item = $chRes->json('items.0');
        if (empty($item['id'])) {
            throw new \RuntimeException('No YouTube channel found on this Google account. Please create a YouTube channel first or pick the Brand Account that owns your channel.');
        }

        $channelId = (string) $item['id'];
        $channelTitle = (string) ($item['snippet']['title'] ?? 'YouTube Channel');
        $customUrl = isset($item['snippet']['customUrl']) ? ltrim((string) $item['snippet']['customUrl'], '@') : null;
        $thumbnail = $item['snippet']['thumbnails']['high']['url']
            ?? $item['snippet']['thumbnails']['medium']['url']
            ?? $item['snippet']['thumbnails']['default']['url']
            ?? null;
        $uploadsPlaylistId = $item['contentDetails']['relatedPlaylists']['uploads'] ?? null;

        $existing = YoutubeAccount::where('channel_id', $channelId)->first();
        if ($refreshToken === '' && $existing && ! empty($existing->refresh_token)) {
            $refreshToken = $existing->refresh_token;
        }

        if ($refreshToken === '') {
            throw new \RuntimeException('Google did not return a permanent refresh token. Please revoke app access in your Google Account and reconnect.');
        }

        $yt = YoutubeAccount::updateOrCreate(
            ['channel_id' => $channelId],
            [
                'channel_title' => $channelTitle,
                'thumbnail_url' => $thumbnail,
                'client_id' => $cfg['client_id'],
                'client_secret' => $cfg['client_secret'],
                'refresh_token' => $refreshToken,
                'access_token' => $accessToken,
                'token_expires_at' => now()->addSeconds($expiresIn),
                'is_active' => true,
                'last_error' => null,
            ]
        );

        $socialAccount = $this->syncToSocialAccount($yt, $customUrl, $uploadsPlaylistId);

        // Kick off initial lightweight sync of recent videos & comments (non-blocking if it errors)
        $syncSummary = ['videos_synced' => 0, 'comments_synced' => 0];
        try {
            $syncSummary = $this->syncChannelVideosAndComments($yt, 25, 100);
        } catch (\Throwable $e) {
            Log::warning('Initial YouTube sync warning after OAuth: ' . $e->getMessage());
        }

        return [
            'youtube_account' => $yt,
            'social_account' => $socialAccount,
            'return_path' => $payload['return_path'] ?? '/publisher',
            'sync' => $syncSummary,
        ];
    }

    /**
     * Mirror a YoutubeAccount into SocialAccount (platform = youtube_channel) so Social Channels & Social Comments work seamlessly.
     */
    public function syncToSocialAccount(YoutubeAccount $yt, ?string $customUrl = null, ?string $uploadsPlaylistId = null): SocialAccount
    {
        $existing = SocialAccount::where('platform', 'youtube_channel')
            ->where('account_id', $yt->channel_id)
            ->first();

        $metadata = $existing?->metadata ?? [];
        $metadata['youtube_account_id'] = $yt->id;
        $metadata['is_permanent'] = true;
        $metadata['token_type'] = 'GOOGLE_OAUTH';
        if ($uploadsPlaylistId) {
            $metadata['uploads_playlist_id'] = $uploadsPlaylistId;
        }

        return SocialAccount::updateOrCreate(
            [
                'platform' => 'youtube_channel',
                'account_id' => $yt->channel_id,
            ],
            [
                'name' => $yt->channel_title,
                'username' => $customUrl ?: ($existing?->username ?? $yt->channel_id),
                'profile_picture_url' => $yt->thumbnail_url ?: $existing?->profile_picture_url,
                'access_token' => $yt->access_token ?: $yt->refresh_token,
                'refresh_token' => $yt->refresh_token,
                'token_expires_at' => null, // Permanent via Google OAuth refresh token
                'is_active' => (bool) $yt->is_active,
                'status' => $yt->is_active ? 'connected' : 'disconnected',
                'webhook_verified' => true,
                'last_synced_at' => now(),
                'last_error' => $yt->last_error,
                'permissions' => [
                    'youtube_upload' => 'granted',
                    'youtube_readonly' => 'granted',
                    'youtube_comments' => 'granted',
                ],
                'settings' => $existing?->settings ?? [
                    'ai_mode' => 'auto',
                    'default_tone' => 'friendly',
                ],
                'metadata' => $metadata,
            ]
        );
    }

    /**
     * Resolve YoutubeAccount for a given SocialAccount (platform = youtube_channel).
     */
    public function resolveYoutubeAccount(SocialAccount $socialAccount): ?YoutubeAccount
    {
        $ytId = $socialAccount->metadata['youtube_account_id'] ?? null;
        if ($ytId) {
            $yt = YoutubeAccount::find($ytId);
            if ($yt) {
                return $yt;
            }
        }

        return YoutubeAccount::where('channel_id', $socialAccount->account_id)->first();
    }

    /**
     * Get a fresh valid Google OAuth access token for a YoutubeAccount.
     */
    public function getValidAccessToken(YoutubeAccount $yt, bool $forceRefresh = false): string
    {
        if (! $forceRefresh && ! empty($yt->access_token) && $yt->token_expires_at && $yt->token_expires_at->gt(now()->addMinutes(2))) {
            return (string) $yt->access_token;
        }

        $tokenRes = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $yt->client_id,
            'client_secret' => $yt->client_secret,
            'refresh_token' => $yt->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if (! $tokenRes->successful() || empty($tokenRes->json('access_token'))) {
            $err = $tokenRes->json('error_description') ?? $tokenRes->json('error') ?? 'Failed to refresh YouTube OAuth token.';
            $yt->update(['last_error' => $err]);
            SocialAccount::where('platform', 'youtube_channel')
                ->where('account_id', $yt->channel_id)
                ->update(['status' => 'expired', 'last_error' => $err]);
            throw new \RuntimeException($err);
        }

        $accessToken = (string) $tokenRes->json('access_token');
        $expiresAt = now()->addSeconds((int) ($tokenRes->json('expires_in') ?? 3500));

        $yt->update([
            'access_token' => $accessToken,
            'token_expires_at' => $expiresAt,
            'last_error' => null,
        ]);

        SocialAccount::where('platform', 'youtube_channel')
            ->where('account_id', $yt->channel_id)
            ->update([
                'access_token' => $accessToken,
                'status' => 'connected',
                'last_error' => null,
                'last_synced_at' => now(),
            ]);

        return $accessToken;
    }

    /**
     * Inspect/verify a YouTube channel connection health.
     */
    public function inspectConnection(SocialAccount $socialAccount): array
    {
        $yt = $this->resolveYoutubeAccount($socialAccount);
        if (! $yt) {
            return [
                'is_valid' => false,
                'is_permanent' => false,
                'expires_at' => null,
                'type' => 'GOOGLE_OAUTH',
                'error' => 'Linked YouTube credentials not found. Please reconnect with Google.',
            ];
        }

        try {
            $token = $this->getValidAccessToken($yt, true);
            $chRes = Http::withToken($token)->timeout(10)->get('https://www.googleapis.com/youtube/v3/channels', [
                'part' => 'snippet',
                'mine' => 'true',
            ]);

            if (! $chRes->successful()) {
                $err = $chRes->json('error.message') ?? 'YouTube API rejected the token.';
                return [
                    'is_valid' => false,
                    'is_permanent' => false,
                    'expires_at' => null,
                    'type' => 'GOOGLE_OAUTH',
                    'error' => $err,
                ];
            }

            return [
                'is_valid' => true,
                'is_permanent' => true,
                'expires_at' => null,
                'type' => 'GOOGLE_OAUTH',
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'is_valid' => false,
                'is_permanent' => false,
                'expires_at' => null,
                'type' => 'GOOGLE_OAUTH',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Sync channel videos/Shorts into SocialPost and channel comments into SocialComment.
     */
    public function syncChannelVideosAndComments(YoutubeAccount $yt, int $maxVideos = 30, int $maxCommentThreads = 100): array
    {
        $accessToken = $this->getValidAccessToken($yt);
        $socialAccount = $this->syncToSocialAccount($yt);

        $uploadsPlaylistId = $socialAccount->metadata['uploads_playlist_id'] ?? null;

        // Fetch uploads playlist ID if not cached yet
        if (! $uploadsPlaylistId) {
            $chRes = Http::withToken($accessToken)->timeout(12)->get('https://www.googleapis.com/youtube/v3/channels', [
                'part' => 'snippet,contentDetails',
                'mine' => 'true',
            ]);
            if ($chRes->successful() && ! empty($chRes->json('items.0'))) {
                $item = $chRes->json('items.0');
                $uploadsPlaylistId = $item['contentDetails']['relatedPlaylists']['uploads'] ?? null;
                $customUrl = isset($item['snippet']['customUrl']) ? ltrim((string) $item['snippet']['customUrl'], '@') : null;
                $socialAccount = $this->syncToSocialAccount($yt, $customUrl, $uploadsPlaylistId);
            }
        }

        $videosSynced = 0;
        $commentsSynced = 0;

        // 1. Sync recent channel videos / Shorts from Uploads playlist
        if ($uploadsPlaylistId) {
            $nextPageToken = null;
            $fetched = 0;

            while ($fetched < $maxVideos) {
                $batchSize = min(50, $maxVideos - $fetched);
                $params = [
                    'part' => 'snippet,contentDetails',
                    'playlistId' => $uploadsPlaylistId,
                    'maxResults' => $batchSize,
                ];
                if ($nextPageToken) {
                    $params['pageToken'] = $nextPageToken;
                }

                $plRes = Http::withToken($accessToken)->timeout(15)->get('https://www.googleapis.com/youtube/v3/playlistItems', $params);
                if (! $plRes->successful()) {
                    Log::warning("YouTube playlistItems sync failed for {$yt->channel_id}: " . $plRes->body());
                    break;
                }

                $items = $plRes->json('items') ?? [];
                if (empty($items)) {
                    break;
                }

                foreach ($items as $item) {
                    $snippet = $item['snippet'] ?? [];
                    $videoId = (string) ($item['contentDetails']['videoId'] ?? $snippet['resourceId']['videoId'] ?? '');
                    if ($videoId === '') {
                        continue;
                    }

                    $title = trim((string) ($snippet['title'] ?? 'YouTube Video'));
                    $desc = trim((string) ($snippet['description'] ?? ''));
                    $message = $desc !== '' ? ($title . "\n\n" . Str::limit($desc, 500)) : $title;
                    $thumb = $snippet['thumbnails']['high']['url']
                        ?? $snippet['thumbnails']['medium']['url']
                        ?? $snippet['thumbnails']['default']['url']
                        ?? null;
                    $publishedAt = isset($snippet['publishedAt']) ? Carbon::parse($snippet['publishedAt']) : now();

                    SocialPost::updateOrCreate(
                        [
                            'social_account_id' => $socialAccount->id,
                            'platform_post_id' => $videoId,
                        ],
                        [
                            'message' => $message,
                            'media_url' => $thumb,
                            'permalink' => "https://www.youtube.com/watch?v={$videoId}",
                            'published_at' => $publishedAt,
                            'is_auto_reply_enabled' => true,
                        ]
                    );
                    $videosSynced++;
                    $fetched++;
                }

                $nextPageToken = $plRes->json('nextPageToken');
                if (! $nextPageToken) {
                    break;
                }
            }
        }

        // 2. Sync all recent comment threads across the entire channel (1 quota unit per call!)
        $ctRes = Http::withToken($accessToken)->timeout(15)->get('https://www.googleapis.com/youtube/v3/commentThreads', [
            'part' => 'snippet,replies',
            'allThreadsRelatedToChannelId' => $yt->channel_id,
            'maxResults' => min(100, $maxCommentThreads),
            'order' => 'time',
            'textFormat' => 'plainText',
        ]);

        if ($ctRes->successful()) {
            $threads = $ctRes->json('items') ?? [];
            foreach ($threads as $thread) {
                $top = $thread['snippet']['topLevelComment'] ?? null;
                if (! $top || empty($top['id'])) {
                    continue;
                }

                $topSnippet = $top['snippet'] ?? [];
                $videoId = (string) ($thread['snippet']['videoId'] ?? $topSnippet['videoId'] ?? '');
                if ($videoId === '') {
                    continue;
                }

                $post = SocialPost::firstOrCreate(
                    [
                        'social_account_id' => $socialAccount->id,
                        'platform_post_id' => $videoId,
                    ],
                    [
                        'message' => 'YouTube Video #' . $videoId,
                        'media_url' => "https://i.ytimg.com/vi/{$videoId}/hqdefault.jpg",
                        'permalink' => "https://www.youtube.com/watch?v={$videoId}",
                        'published_at' => isset($topSnippet['publishedAt']) ? Carbon::parse($topSnippet['publishedAt']) : now(),
                        'is_auto_reply_enabled' => true,
                    ]
                );

                $authorChannelId = (string) ($topSnippet['authorChannelId']['value'] ?? '');
                $isPageOwned = ($authorChannelId !== '' && $authorChannelId === $yt->channel_id);

                // Check if the channel owner already replied on YouTube
                $ownerReplyText = null;
                foreach ($thread['replies']['comments'] ?? [] as $rep) {
                    $repAuthorChannelId = (string) ($rep['snippet']['authorChannelId']['value'] ?? '');
                    if ($repAuthorChannelId === $yt->channel_id) {
                        $ownerReplyText = (string) ($rep['snippet']['textDisplay'] ?? '');
                    }
                }

                $existingComment = SocialComment::where('social_post_id', $post->id)
                    ->where('platform_comment_id', (string) $top['id'])
                    ->first();

                $replyStatus = $existingComment?->reply_status ?? 'unanswered';
                $replyText = $existingComment?->reply_text;

                if ($ownerReplyText !== null && $replyStatus !== 'replied') {
                    $replyStatus = 'replied';
                    $replyText = $ownerReplyText;
                }

                SocialComment::updateOrCreate(
                    [
                        'social_post_id' => $post->id,
                        'platform_comment_id' => (string) $top['id'],
                    ],
                    [
                        'customer_name' => (string) ($topSnippet['authorDisplayName'] ?? 'YouTube User'),
                        'platform_user_id' => $authorChannelId ?: null,
                        'message' => (string) ($topSnippet['textDisplay'] ?? ''),
                        'reply_status' => $isPageOwned ? 'ignored' : $replyStatus,
                        'reply_text' => $replyText,
                        'is_page_owned' => $isPageOwned,
                    ]
                );
                $commentsSynced++;
            }
        } else {
            Log::warning("YouTube commentThreads sync failed for {$yt->channel_id}: " . $ctRes->body());
        }

        $socialAccount->update(['last_synced_at' => now(), 'last_error' => null]);

        return [
            'videos_synced' => $videosSynced,
            'comments_synced' => $commentsSynced,
        ];
    }

    /**
     * Sync all active YouTube channels.
     */
    public function syncAllActiveChannels(): array
    {
        $channels = YoutubeAccount::where('is_active', true)->get();
        $totalVideos = 0;
        $totalComments = 0;
        $errors = [];

        foreach ($channels as $yt) {
            try {
                $res = $this->syncChannelVideosAndComments($yt);
                $totalVideos += $res['videos_synced'];
                $totalComments += $res['comments_synced'];
            } catch (\Throwable $e) {
                $errors[] = "{$yt->channel_title}: {$e->getMessage()}";
                Log::warning("YouTube sync failed for channel {$yt->channel_id}: " . $e->getMessage());
            }
        }

        return [
            'channels_count' => $channels->count(),
            'videos_synced' => $totalVideos,
            'comments_synced' => $totalComments,
            'errors' => $errors,
        ];
    }

    /**
     * Publish a live reply to a YouTube comment via YouTube Data API v3 (comments.insert).
     */
    public function replyToComment(SocialAccount $socialAccount, SocialComment $comment, string $replyText): string
    {
        $yt = $this->resolveYoutubeAccount($socialAccount);
        if (! $yt || ! $yt->is_active) {
            throw new \RuntimeException('Connected YouTube channel credentials not found or inactive.');
        }

        if (empty($comment->platform_comment_id)) {
            throw new \RuntimeException('Missing YouTube comment ID.');
        }

        $accessToken = $this->getValidAccessToken($yt);

        $res = Http::withToken($accessToken)->timeout(15)->post('https://www.googleapis.com/youtube/v3/comments?part=snippet', [
            'snippet' => [
                'parentId' => (string) $comment->platform_comment_id,
                'textOriginal' => $replyText,
            ],
        ]);

        if (! $res->successful()) {
            $err = $res->json('error.message') ?? ('YouTube reply API HTTP ' . $res->status());
            if ($res->status() === 403 && str_contains(strtolower($err), 'insufficient')) {
                throw new \RuntimeException('YouTube comment reply permission missing. Please reconnect YouTube using "Continue with Google" to grant youtube.force-ssl permission.');
            }
            throw new \RuntimeException($err);
        }

        return (string) ($res->json('id') ?? ('yt_reply_' . uniqid()));
    }
}
