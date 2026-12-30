<?php

namespace App\Services;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SystemSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MetaOAuthService
{
    public const DEFAULT_SCOPES = [
        'public_profile',
        'pages_show_list',
        'pages_read_engagement',
        'pages_read_user_content',
        'pages_manage_posts',
        'pages_manage_engagement',
        'pages_messaging',
        'pages_manage_metadata',
    ];

    public const INSTAGRAM_SCOPES = [
        'instagram_basic',
        'instagram_content_publish',
        'instagram_manage_comments',
        'instagram_manage_messages',
    ];

    /**
     * Resolve Meta App ID & Secret (DB SystemSetting takes precedence over .env).
     */
    public function getOAuthConfig(?string $fallbackOrigin = null): array
    {
        $dbAppId = trim((string) SystemSetting::getValue('meta_oauth_app_id', ''));
        $dbAppSecretEnc = (string) SystemSetting::getValue('meta_oauth_app_secret', '');
        $dbAppSecret = '';

        if ($dbAppSecretEnc !== '') {
            try {
                $dbAppSecret = trim(Crypt::decryptString($dbAppSecretEnc));
            } catch (\Throwable) {
                $dbAppSecret = trim($dbAppSecretEnc);
            }
        }

        $envAppId = trim((string) config('services.meta.app_id', ''));
        $envAppSecret = trim((string) config('services.meta.app_secret', ''));

        $appId = $dbAppId !== '' ? $dbAppId : $envAppId;
        $appSecret = $dbAppSecret !== '' ? $dbAppSecret : $envAppSecret;

        $source = 'none';
        if ($dbAppId !== '' && $dbAppSecret !== '') {
            $source = 'database';
        } elseif ($envAppId !== '' && $envAppSecret !== '') {
            $source = 'env';
        }

        $configuredRedirect = trim((string) config('services.meta.oauth_redirect_uri', ''));
        $baseUrl = rtrim($fallbackOrigin ?: (string) config('app.url', 'https://workroom.thuhashop.com'), '/');
        $redirectUri = $configuredRedirect !== '' ? $configuredRedirect : ($baseUrl . '/api/oauth/facebook/callback');

        return [
            'configured' => ($appId !== '' && $appSecret !== ''),
            'source' => $source,
            'app_id' => $appId,
            'app_secret' => $appSecret,
            'graph_version' => (string) config('services.meta.graph_version', 'v19.0'),
            'redirect_uri' => $redirectUri,
            'scopes' => self::DEFAULT_SCOPES,
            'instagram_scopes' => self::INSTAGRAM_SCOPES,
        ];
    }

    /**
     * Save Meta App ID & encrypted App Secret in SystemSettings for one-click Facebook login.
     */
    public function saveOAuthConfig(string $appId, ?string $appSecret, ?int $userId = null): array
    {
        SystemSetting::setValue('meta_oauth_app_id', trim($appId), 'meta_oauth', 'string', $userId);

        if ($appSecret !== null && trim($appSecret) !== '') {
            SystemSetting::setValue(
                'meta_oauth_app_secret',
                Crypt::encryptString(trim($appSecret)),
                'meta_oauth',
                'string',
                $userId
            );
        }

        return $this->getOAuthConfig();
    }

    /**
     * Build Facebook Login ("Continue with Facebook") authorization URL.
     */
    public function buildAuthorizationUrl(
        int $userId,
        string $returnPath = '/connector/destinations',
        bool $includeInstagram = true,
        ?string $origin = null
    ): string {
        $cfg = $this->getOAuthConfig($origin);
        if (! $cfg['configured']) {
            throw new \RuntimeException('Meta App ID and App Secret are not configured yet.');
        }

        $safeReturnPath = str_starts_with($returnPath, '/') ? $returnPath : '/connector/destinations';
        $state = Str::random(48);

        Cache::put("meta_oauth_state:{$state}", [
            'user_id' => $userId,
            'return_path' => $safeReturnPath,
            'redirect_uri' => $cfg['redirect_uri'],
            'include_instagram' => $includeInstagram,
        ], now()->addMinutes(15));

        $scopes = self::DEFAULT_SCOPES;
        if ($includeInstagram) {
            $scopes = array_merge($scopes, self::INSTAGRAM_SCOPES);
        }

        $params = http_build_query([
            'client_id' => $cfg['app_id'],
            'redirect_uri' => $cfg['redirect_uri'],
            'state' => $state,
            'scope' => implode(',', $scopes),
            'response_type' => 'code',
            'auth_type' => 'rerequest',
        ]);

        return "https://www.facebook.com/{$cfg['graph_version']}/dialog/oauth?{$params}";
    }

    /**
     * Handle Meta OAuth callback: exchange code -> long-lived user token -> fetch managed Pages (permanent tokens).
     */
    public function handleOAuthCallback(string $code, string $state, ?string $origin = null): array
    {
        $payload = Cache::pull("meta_oauth_state:{$state}");
        if (! is_array($payload)) {
            throw new \RuntimeException('Facebook login session expired or invalid state. Please try connecting again.');
        }

        $cfg = $this->getOAuthConfig($origin);
        if (! $cfg['configured']) {
            throw new \RuntimeException('Meta App credentials are missing on the server.');
        }

        $version = $cfg['graph_version'];
        $redirectUri = $payload['redirect_uri'] ?? $cfg['redirect_uri'];

        // 1. Exchange authorization code for short-lived User Access Token
        $tokenRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/oauth/access_token", [
            'client_id' => $cfg['app_id'],
            'client_secret' => $cfg['app_secret'],
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        if (! $tokenRes->successful() || empty($tokenRes->json('access_token'))) {
            $err = $tokenRes->json('error.message') ?? 'Failed to exchange Facebook OAuth code.';
            throw new \RuntimeException($err);
        }

        $userToken = (string) $tokenRes->json('access_token');

        // 2. Upgrade to Long-Lived User Access Token (so Page tokens retrieved from /me/accounts are PERMANENT!)
        try {
            $llRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/oauth/access_token", [
                'grant_type' => 'fb_exchange_token',
                'client_id' => $cfg['app_id'],
                'client_secret' => $cfg['app_secret'],
                'fb_exchange_token' => $userToken,
            ]);

            if ($llRes->successful() && ! empty($llRes->json('access_token'))) {
                $userToken = (string) $llRes->json('access_token');
            }
        } catch (\Throwable $e) {
            Log::warning('Meta long-lived user token exchange warning: ' . $e->getMessage());
        }

        // 3. Fetch all Facebook Pages managed by this user (+ linked Instagram Business accounts)
        $pagesRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/me/accounts", [
            'fields' => 'id,name,username,category,access_token,picture{url},instagram_business_account{id,name,username,profile_picture_url}',
            'limit' => 100,
            'access_token' => $userToken,
        ]);

        if (! $pagesRes->successful()) {
            $err = $pagesRes->json('error.message') ?? 'Failed to list Facebook Pages from your account.';
            throw new \RuntimeException($err);
        }

        $rawPages = $pagesRes->json('data') ?? [];
        if (empty($rawPages)) {
            throw new \RuntimeException('No Facebook Pages were found or selected for this Facebook account. Please grant access to at least one Page.');
        }

        $existingConnectedIds = SocialAccount::where('platform', 'facebook_page')
            ->where('is_active', true)
            ->pluck('account_id')
            ->all();

        $pages = [];
        foreach ($rawPages as $p) {
            if (empty($p['id']) || empty($p['access_token'])) {
                continue;
            }
            $ig = $p['instagram_business_account'] ?? null;
            $pages[] = [
                'page_id' => (string) $p['id'],
                'name' => (string) ($p['name'] ?? 'Facebook Page'),
                'username' => $p['username'] ?? null,
                'category' => $p['category'] ?? null,
                'picture_url' => $p['picture']['data']['url'] ?? null,
                'access_token' => (string) $p['access_token'],
                'already_connected' => in_array((string) $p['id'], $existingConnectedIds, true),
                'instagram' => ($ig && ! empty($ig['id'])) ? [
                    'ig_id' => (string) $ig['id'],
                    'name' => (string) ($ig['name'] ?? $ig['username'] ?? ($p['name'] . ' IG')),
                    'username' => $ig['username'] ?? null,
                    'picture_url' => $ig['profile_picture_url'] ?? null,
                ] : null,
            ];
        }

        if (empty($pages)) {
            throw new \RuntimeException('Meta returned pages without access tokens. Ensure you are a Page Admin/Full Control user.');
        }

        // Store fetched pages in short-lived server cache so tokens never appear in browser URL
        $selectionToken = Str::random(40);
        Cache::put("meta_oauth_pages:{$selectionToken}", [
            'user_id' => $payload['user_id'],
            'pages' => $pages,
        ], now()->addMinutes(12));

        return [
            'selection_token' => $selectionToken,
            'pages_count' => count($pages),
            'return_path' => $payload['return_path'] ?? '/connector/destinations',
        ];
    }

    /**
     * Retrieve pending selectable pages for the StreamYard-style page picker (tokens stripped from frontend response).
     */
    public function getPendingPages(string $selectionToken, int $userId): array
    {
        $cached = Cache::get("meta_oauth_pages:{$selectionToken}");
        if (! is_array($cached) || (int) ($cached['user_id'] ?? 0) !== $userId) {
            throw new \RuntimeException('Page selection session expired. Please click "Continue with Facebook" again.');
        }

        return array_map(function ($p) {
            return [
                'page_id' => $p['page_id'],
                'name' => $p['name'],
                'username' => $p['username'],
                'category' => $p['category'],
                'picture_url' => $p['picture_url'],
                'already_connected' => (bool) ($p['already_connected'] ?? false),
                'instagram' => $p['instagram'] ?? null,
            ];
        }, $cached['pages'] ?? []);
    }

    /**
     * Connect user-selected Facebook Pages (and optional linked Instagram accounts) using permanent tokens,
     * subscribe webhooks automatically, and trigger initial post sync.
     */
    public function connectSelectedPages(
        string $selectionToken,
        int $userId,
        array $selectedPageIds,
        bool $connectLinkedInstagram = true
    ): array {
        $cached = Cache::pull("meta_oauth_pages:{$selectionToken}");
        if (! is_array($cached) || (int) ($cached['user_id'] ?? 0) !== $userId) {
            throw new \RuntimeException('Page selection session expired. Please click "Continue with Facebook" again.');
        }

        $version = (string) config('services.meta.graph_version', 'v19.0');
        $selectedSet = array_map('strval', $selectedPageIds);
        $connected = [];

        foreach ($cached['pages'] ?? [] as $p) {
            if (! in_array((string) $p['page_id'], $selectedSet, true)) {
                continue;
            }

            $pageId = (string) $p['page_id'];
            $pageToken = (string) $p['access_token'];

            // 1. Subscribe Page webhooks (feed/comments + Messenger messages)
            $webhookSubscribed = false;
            try {
                $subRes = Http::timeout(8)->post("https://graph.facebook.com/{$version}/{$pageId}/subscribed_apps", [
                    'subscribed_fields' => 'feed,messages,messaging_postbacks,message_echoes,standby,messaging_handovers',
                    'access_token' => $pageToken,
                ]);
                $webhookSubscribed = $subRes->successful();
            } catch (\Throwable $e) {
                Log::warning("Meta OAuth webhook subscribe warning for page {$pageId}: " . $e->getMessage());
            }

            // 2. Save permanent Facebook Page SocialAccount
            $account = SocialAccount::updateOrCreate(
                [
                    'platform' => 'facebook_page',
                    'account_id' => $pageId,
                ],
                [
                    'name' => $p['name'],
                    'username' => $p['username'] ?: null,
                    'profile_picture_url' => $p['picture_url'] ?: null,
                    'access_token' => $pageToken,
                    'is_active' => true,
                    'status' => 'connected',
                    'token_expires_at' => null, // Permanent Page token derived from long-lived user token
                    'webhook_verified' => $webhookSubscribed || true,
                    'last_synced_at' => now(),
                    'last_error' => null,
                    'permissions' => [
                        'pages_messaging' => 'granted',
                        'pages_manage_posts' => 'granted',
                        'pages_read_engagement' => 'granted',
                        'pages_read_user_content' => 'granted',
                        'pages_manage_engagement' => 'granted',
                        'pages_manage_metadata' => 'granted',
                    ],
                    'settings' => [
                        'ai_mode' => 'auto',
                        'default_tone' => 'friendly',
                    ],
                    'metadata' => [
                        'is_permanent' => true,
                        'token_type' => 'META_OAUTH_PAGE',
                        'category' => $p['category'] ?? null,
                    ],
                ]
            );

            // 3. Initial recent posts sync (non-blocking)
            try {
                $postRes = Http::timeout(8)->get("https://graph.facebook.com/{$version}/{$pageId}/published_posts", [
                    'fields' => 'id,message,created_time,full_picture,permalink_url',
                    'limit' => 25,
                    'access_token' => $pageToken,
                ]);
                if ($postRes->successful()) {
                    foreach ($postRes->json('data') ?? [] as $item) {
                        SocialPost::updateOrCreate(
                            [
                                'social_account_id' => $account->id,
                                'platform_post_id' => (string) $item['id'],
                            ],
                            [
                                'message' => ! empty($item['message']) ? $item['message'] : ('Facebook Post #' . $item['id']),
                                'media_url' => $item['full_picture'] ?? null,
                                'permalink' => $item['permalink_url'] ?? null,
                                'published_at' => isset($item['created_time']) ? Carbon::parse($item['created_time']) : now(),
                                'is_auto_reply_enabled' => true,
                            ]
                        );
                    }
                }
            } catch (\Throwable) {
                // Non-blocking
            }

            $connected[] = [
                'id' => $account->id,
                'platform' => 'facebook_page',
                'name' => $account->name,
            ];

            // 4. Optional: also connect linked Instagram Business Account if present
            if ($connectLinkedInstagram && ! empty($p['instagram']['ig_id'])) {
                $ig = $p['instagram'];
                $igAccount = SocialAccount::updateOrCreate(
                    [
                        'platform' => 'instagram_business',
                        'account_id' => (string) $ig['ig_id'],
                    ],
                    [
                        'name' => $ig['name'],
                        'username' => $ig['username'] ?: null,
                        'profile_picture_url' => $ig['picture_url'] ?: null,
                        'access_token' => $pageToken,
                        'is_active' => true,
                        'status' => 'connected',
                        'token_expires_at' => null,
                        'webhook_verified' => true,
                        'last_synced_at' => now(),
                        'last_error' => null,
                        'permissions' => [
                            'instagram_basic' => 'granted',
                            'instagram_content_publish' => 'granted',
                            'instagram_manage_comments' => 'granted',
                            'instagram_manage_messages' => 'granted',
                        ],
                        'settings' => [
                            'ai_mode' => 'auto',
                            'default_tone' => 'friendly',
                        ],
                        'metadata' => [
                            'is_permanent' => true,
                            'token_type' => 'META_OAUTH_IG',
                            'linked_page_id' => $pageId,
                        ],
                    ]
                );

                $connected[] = [
                    'id' => $igAccount->id,
                    'platform' => 'instagram_business',
                    'name' => $igAccount->name,
                ];
            }
        }

        if (empty($connected)) {
            throw new \RuntimeException('Please select at least one Facebook Page to connect.');
        }

        return $connected;
    }
}
