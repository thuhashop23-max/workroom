<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaOAuthConnectorTest extends TestCase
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

    public function test_continue_with_facebook_oauth_connects_selected_pages_and_linked_instagram(): void
    {
        // 1. Save one-time Meta App config
        $this->withToken($this->adminToken)
            ->postJson('/api/oauth/facebook/config', [
                'app_id' => '123456789012345',
                'app_secret' => 'meta_super_secret_abc',
            ])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.has_app_secret', true);

        $cfgRes = $this->withToken($this->adminToken)
            ->getJson('/api/oauth/facebook/config')
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.app_id', '123456789012345');
        $this->assertArrayNotHasKey('app_secret', $cfgRes->json('data'));

        // 2. Start "Continue with Facebook" OAuth flow
        $startRes = $this->withToken($this->adminToken)
            ->postJson('/api/oauth/facebook/start', [
                'return_path' => '/connector/destinations',
                'include_instagram' => true,
            ])
            ->assertOk();

        $authUrl = (string) $startRes->json('data.auth_url');
        $this->assertStringContainsString('facebook.com/', $authUrl);
        $this->assertStringContainsString('pages_manage_posts', $authUrl);
        $this->assertStringContainsString('pages_read_user_content', $authUrl);
        $this->assertStringContainsString('pages_manage_engagement', $authUrl);
        $this->assertStringContainsString('pages_messaging', $authUrl);
        $this->assertStringContainsString('instagram_content_publish', $authUrl);
        $this->assertStringContainsString('instagram_manage_comments', $authUrl);
        $this->assertStringContainsString('instagram_manage_messages', $authUrl);

        parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $queryParams);
        $state = $queryParams['state'] ?? '';
        $this->assertNotEmpty($state);

        // 3. Mock Meta Graph API token exchange + long-lived exchange + /me/accounts + webhooks + posts
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::sequence()
                ->push(['access_token' => 'short_lived_user_token'], 200)
                ->push(['access_token' => 'long_lived_user_token'], 200),
            'graph.facebook.com/*/me/accounts*' => Http::response([
                'data' => [[
                    'id' => '998877665544',
                    'name' => 'Thuhashop Official Page',
                    'username' => 'thuhashopbd',
                    'category' => 'E-commerce',
                    'access_token' => 'EAAP_PERMANENT_PAGE_TOKEN_123',
                    'picture' => ['data' => ['url' => 'https://example.com/fb-avatar.jpg']],
                    'instagram_business_account' => [
                        'id' => '17841400999888',
                        'name' => 'Thuhashop IG',
                        'username' => 'thuhashop.ig',
                        'profile_picture_url' => 'https://example.com/ig-avatar.jpg',
                    ],
                ]],
            ], 200),
            'graph.facebook.com/*/998877665544/subscribed_apps*' => Http::response(['success' => true], 200),
            'graph.facebook.com/*/998877665544/published_posts*' => Http::response([
                'data' => [[
                    'id' => '998877665544_101',
                    'message' => 'Eid Special Offer!',
                    'created_time' => '2026-12-29T08:00:00+0000',
                    'full_picture' => 'https://example.com/post.jpg',
                    'permalink_url' => 'https://facebook.com/998877665544/posts/101',
                ]],
            ], 200),
        ]);

        // 4. Hit OAuth callback -> redirects to /connector/destinations?fb_select=<token>
        $callbackRes = $this->get('/api/oauth/facebook/callback?code=fb_code_xyz&state=' . urlencode($state));
        $callbackRes->assertRedirect();
        $location = (string) $callbackRes->headers->get('Location');
        $this->assertStringContainsString('/connector/destinations?fb_select=', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $redirectParams);
        $selectionToken = $redirectParams['fb_select'] ?? '';
        $this->assertNotEmpty($selectionToken);

        // 5. Fetch pending pages (tokens must NEVER leak to frontend)
        $pendingRes = $this->withToken($this->adminToken)
            ->getJson("/api/oauth/facebook/pending/{$selectionToken}")
            ->assertOk()
            ->assertJsonPath('data.0.page_id', '998877665544')
            ->assertJsonPath('data.0.name', 'Thuhashop Official Page')
            ->assertJsonPath('data.0.instagram.ig_id', '17841400999888');
        $this->assertArrayNotHasKey('access_token', $pendingRes->json('data.0'));

        // 6. Confirm connection for selected page + linked Instagram
        $this->withToken($this->adminToken)
            ->postJson('/api/oauth/facebook/connect-pages', [
                'selection_token' => $selectionToken,
                'page_ids' => ['998877665544'],
                'connect_linked_instagram' => true,
            ])
            ->assertCreated();

        $fbAcc = SocialAccount::where('platform', 'facebook_page')
            ->where('account_id', '998877665544')
            ->first();
        $this->assertNotNull($fbAcc);
        $this->assertSame('connected', $fbAcc->status);
        $this->assertTrue((bool) ($fbAcc->metadata['is_permanent'] ?? false));

        $this->assertDatabaseHas('social_accounts', [
            'platform' => 'instagram_business',
            'account_id' => '17841400999888',
            'status' => 'connected',
        ]);

        $this->assertDatabaseHas('social_posts', [
            'social_account_id' => $fbAcc->id,
            'platform_post_id' => '998877665544_101',
        ]);
    }
}
