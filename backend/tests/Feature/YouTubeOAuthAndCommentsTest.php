<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\SocialPost;
use App\Models\YoutubeAccount;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class YouTubeOAuthAndCommentsTest extends TestCase
{
    use RefreshDatabase;

    protected string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $login = $this->postJson('/api/auth/login', [
            'email' => 'admin@novonex.local',
            'password' => 'NexCall@Dev2026!',
        ])->assertOk();

        $this->adminToken = (string) $login->json('data.token');
    }

    public function test_continue_with_google_oauth_syncs_channel_videos_comments_and_posts_live_reply(): void
    {
        // 1. Save one-time Google OAuth App config from UI
        $this->withToken($this->adminToken)
            ->postJson('/api/oauth/youtube/config', [
                'client_id' => 'test-client-id.apps.googleusercontent.com',
                'client_secret' => 'GOCSPX-test-secret-123',
            ])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.has_client_secret', true);

        // Config endpoint must report configured without exposing raw secret
        $cfgRes = $this->withToken($this->adminToken)
            ->getJson('/api/oauth/youtube/config')
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.client_id', 'test-client-id.apps.googleusercontent.com');
        $this->assertArrayNotHasKey('client_secret', $cfgRes->json('data'));

        // 2. Start "Continue with Google" flow
        $startRes = $this->withToken($this->adminToken)
            ->postJson('/api/oauth/youtube/start', ['return_path' => '/publisher'])
            ->assertOk();

        $authUrl = (string) $startRes->json('data.auth_url');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $authUrl);
        $this->assertStringContainsString('youtube.upload', $authUrl);
        $this->assertStringContainsString('youtube.force-ssl', $authUrl);
        $this->assertStringContainsString('access_type=offline', $authUrl);

        parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $queryParams);
        $state = $queryParams['state'] ?? '';
        $this->assertNotEmpty($state);

        // 3. Mock Google OAuth token exchange + YouTube Data API v3 endpoints
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.fake-access-token',
                'refresh_token' => '1//0fake-refresh-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'www.googleapis.com/youtube/v3/channels*' => Http::response([
                'items' => [[
                    'id' => 'UC_THUHASHOP_123',
                    'snippet' => [
                        'title' => 'Thuhashop Official',
                        'customUrl' => '@thuhashop',
                        'thumbnails' => [
                            'high' => ['url' => 'https://yt3.ggpht.com/avatar.jpg'],
                        ],
                    ],
                    'contentDetails' => [
                        'relatedPlaylists' => [
                            'uploads' => 'UU_THUHASHOP_123',
                        ],
                    ],
                ]],
            ], 200),
            'www.googleapis.com/youtube/v3/playlistItems*' => Http::response([
                'items' => [[
                    'contentDetails' => ['videoId' => 'vid_abc123'],
                    'snippet' => [
                        'title' => 'New Product Launch Video',
                        'description' => 'Check out our latest collection!',
                        'publishedAt' => '2026-12-29T10:00:00Z',
                        'thumbnails' => [
                            'high' => ['url' => 'https://i.ytimg.com/vi/vid_abc123/hqdefault.jpg'],
                        ],
                    ],
                ]],
            ], 200),
            'www.googleapis.com/youtube/v3/commentThreads*' => Http::response([
                'items' => [[
                    'snippet' => [
                        'videoId' => 'vid_abc123',
                        'topLevelComment' => [
                            'id' => 'Ugz_YT_COMMENT_1',
                            'snippet' => [
                                'videoId' => 'vid_abc123',
                                'authorDisplayName' => 'Rahim Uddin',
                                'authorChannelId' => ['value' => 'UC_CUSTOMER_999'],
                                'textDisplay' => 'Ei product er dam koto?',
                                'publishedAt' => '2026-12-29T12:00:00Z',
                            ],
                        ],
                    ],
                ]],
            ], 200),
            'www.googleapis.com/youtube/v3/comments*' => Http::response([
                'id' => 'Ugz_YT_REPLY_777',
            ], 200),
        ]);

        // Trigger OAuth callback
        $callbackRes = $this->get('/api/oauth/youtube/callback?code=fake_auth_code&state=' . urlencode($state));
        $callbackRes->assertRedirect();
        $this->assertStringContainsString('youtube_connected=1', (string) $callbackRes->headers->get('Location'));

        // Verify YoutubeAccount + mirrored SocialAccount + Video Post + Comment exist
        $this->assertDatabaseHas('youtube_accounts', [
            'channel_id' => 'UC_THUHASHOP_123',
            'channel_title' => 'Thuhashop Official',
            'is_active' => true,
        ]);

        $socialAccount = SocialAccount::where('platform', 'youtube_channel')
            ->where('account_id', 'UC_THUHASHOP_123')
            ->first();
        $this->assertNotNull($socialAccount);

        $post = SocialPost::where('social_account_id', $socialAccount->id)
            ->where('platform_post_id', 'vid_abc123')
            ->first();
        $this->assertNotNull($post);

        $comment = SocialComment::where('social_post_id', $post->id)
            ->where('platform_comment_id', 'Ugz_YT_COMMENT_1')
            ->first();
        $this->assertNotNull($comment);
        $this->assertSame('Rahim Uddin', $comment->customer_name);

        // 4. Filter posts & comments by platform=youtube_channel
        $this->withToken($this->adminToken)
            ->getJson('/api/posts?platform=youtube_channel')
            ->assertOk()
            ->assertJsonPath('data.data.0.platform_post_id', 'vid_abc123');

        $this->withToken($this->adminToken)
            ->getJson('/api/comments?platform=youtube_channel')
            ->assertOk()
            ->assertJsonPath('data.data.0.platform_comment_id', 'Ugz_YT_COMMENT_1');

        // 5. Reply live to the YouTube comment
        $this->withToken($this->adminToken)
            ->postJson("/api/comments/{$comment->id}/reply", [
                'reply_text' => 'Dam 1250 taka vaiya! Inbox korun order korte.',
            ])
            ->assertOk()
            ->assertJsonPath('data.comment.reply_status', 'replied')
            ->assertJsonPath('data.reply.platform_reply_id', 'Ugz_YT_REPLY_777');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'www.googleapis.com/youtube/v3/comments')
                && ($request['snippet']['parentId'] ?? null) === 'Ugz_YT_COMMENT_1'
                && ($request['snippet']['textOriginal'] ?? null) === 'Dam 1250 taka vaiya! Inbox korun order korte.';
        });

        // 6. Deleting YouTube channel from publisher also removes mirrored SocialAccount
        $yt = YoutubeAccount::where('channel_id', 'UC_THUHASHOP_123')->firstOrFail();
        $this->withToken($this->adminToken)
            ->deleteJson("/api/publisher/youtube/{$yt->id}")
            ->assertOk();

        $this->assertDatabaseMissing('social_accounts', [
            'platform' => 'youtube_channel',
            'account_id' => 'UC_THUHASHOP_123',
        ]);
    }
}
