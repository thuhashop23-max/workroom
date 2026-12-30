<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\TelegramChannel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiContentStudioTest extends TestCase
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

    public function test_full_openai_daily_content_studio_workflow_from_references_to_publish(): void
    {
        // Connected targets for publishing
        $fb = SocialAccount::create([
            'platform' => 'facebook_page',
            'account_id' => '555666777',
            'name' => 'EdGenie Official',
            'access_token' => 'EAAP_STUDIO_TEST',
            'is_active' => true,
            'status' => 'connected',
        ]);

        $tg = TelegramChannel::create([
            'chat_id' => '@edgenieadmission',
            'title' => 'EdGenie',
            'bot_username' => 'edgenie_workroom_bot',
            'bot_token' => '123456:TEST_BOT_TOKEN',
            'is_active' => true,
        ]);

        // 1. Save OpenAI API key & models (must never leak raw key)
        $this->withToken($this->adminToken)
            ->postJson('/api/ai-studio/config', [
                'api_key' => 'sk-proj-test-secret-key-987654',
                'text_model' => 'gpt-4o-mini',
                'image_model' => 'gpt-image-1',
            ])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertJsonPath('data.text_model', 'gpt-4o-mini');

        $cfg = $this->withToken($this->adminToken)
            ->getJson('/api/ai-studio/config')
            ->assertOk()
            ->assertJsonPath('data.configured', true);
        $this->assertArrayNotHasKey('api_key', $cfg->json('data'));

        // 2. Create Content Profile
        $profRes = $this->withToken($this->adminToken)
            ->postJson('/api/ai-studio/profiles', [
                'name' => 'EdGenie Medical Daily',
                'niche' => 'Medical & HSC Admission Coaching BD',
                'target_audience' => 'HSC 27 & Medical admission students',
                'language' => 'bangla',
                'daily_post_count' => 2,
                'default_targets' => [
                    ['platform' => 'facebook_page', 'id' => $fb->id, 'name' => $fb->name],
                    ['platform' => 'telegram', 'id' => $tg->id, 'name' => $tg->title],
                ],
            ])
            ->assertCreated();
        $profileId = $profRes->json('data.id');

        // 3. Mock external HTTP calls: YouTube RSS, OpenAI Chat, OpenAI Image, FB Photos, Telegram sendPhoto
        $fakePngB64 = base64_encode(
            hex2bin('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000a49444154789c63000100000500010d0a2db40000000049454e44ae426082')
        );

        Http::fake([
            'www.youtube.com/feeds/videos.xml*' => Http::response(
                '<?xml version="1.0" encoding="UTF-8"?><feed xmlns="http://www.w3.org/2005/Atom"><entry><title>Biology Chapter 1 Rapid Revision</title><published>2026-12-30T10:00:00Z</published></entry></feed>',
                200
            ),
            'api.openai.com/v1/models' => Http::response(['data' => [['id' => 'gpt-4o-mini']]], 200),
            'api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'posts' => [[
                                'topic_title' => 'Biology Rapid Revision Tip',
                                'post_type' => 'Study Tips',
                                'inspiration_source' => 'YouTube Reference: Biology Chapter 1 Rapid Revision',
                                'caption' => 'মেডিকেল এডমিশন বায়োলজি রিভিশনের ৩টি স্মার্ট ট্রিক! আজ থেকেই ফলো করো।',
                                'hashtags' => '#EdGenie #MedicalAdmission #HSC',
                                'image_prompt' => 'Clean modern Bengali educational infographic poster showing 3 biology study tips, navy and crimson palette, 4:5 ratio',
                                'image_aspect_ratio' => '4:5',
                            ]],
                        ]),
                    ],
                ]],
            ], 200),
            'api.openai.com/v1/images/generations' => Http::response([
                'data' => [['b64_json' => $fakePngB64]],
            ], 200),
            'graph.facebook.com/*/555666777/photos*' => Http::response([
                'id' => 'fb_photo_1001',
                'post_id' => '555666777_1001',
            ], 200),
            'api.telegram.org/bot*/sendPhoto' => Http::response([
                'ok' => true,
                'result' => ['message_id' => 42],
            ], 200),
        ]);

        // Test OpenAI connection
        $this->withToken($this->adminToken)
            ->postJson('/api/ai-studio/test-connection')
            ->assertOk();

        // 4. Add YouTube reference channel (auto-fetches RSS!)
        $this->withToken($this->adminToken)
            ->postJson('/api/ai-studio/references', [
                'content_profile_id' => $profileId,
                'type' => 'youtube_channel',
                'title' => 'Ref Bio Channel',
                'url_or_handle' => 'https://www.youtube.com/channel/UC1234567890123456789012',
            ])
            ->assertCreated()
            ->assertJsonPath('data.cached_items.0.title', 'Biology Chapter 1 Rapid Revision');

        // 5. Generate daily static post suggestion
        $genRes = $this->withToken($this->adminToken)
            ->postJson('/api/ai-studio/suggestions/generate', [
                'content_profile_id' => $profileId,
                'count' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('data.0.topic_title', 'Biology Rapid Revision Tip');

        $suggestionId = $genRes->json('data.0.id');

        // 6. Test 1-click AI image generation on suggestion
        $aiImgRes = $this->withToken($this->adminToken)
            ->postJson("/api/ai-studio/suggestions/{$suggestionId}/generate-image")
            ->assertOk()
            ->assertJsonPath('data.image_source', 'ai_generated')
            ->assertJsonPath('data.status', 'ready');

        $aiImagePath = $aiImgRes->json('data.image_path');

        // 7. Also test manual image upload replacement
        $manualImg = UploadedFile::fake()->image('custom-poster.png', 100, 100);
        $upRes = $this->withToken($this->adminToken)
            ->post("/api/ai-studio/suggestions/{$suggestionId}/upload-image", [
                'image' => $manualImg,
            ])
            ->assertOk()
            ->assertJsonPath('data.image_source', 'uploaded');
        $uploadedPath = $upRes->json('data.image_path');

        // 8. Publish directly to Facebook Page + Telegram Channel
        $pubRes = $this->withToken($this->adminToken)
            ->postJson("/api/ai-studio/suggestions/{$suggestionId}/publish", [
                'targets' => [
                    ['platform' => 'facebook_page', 'id' => $fb->id, 'name' => $fb->name],
                    ['platform' => 'telegram', 'id' => $tg->id, 'name' => $tg->title],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $results = collect($pubRes->json('data.published_post.target_results'));
        $this->assertSame('published', $results->firstWhere('platform', 'facebook_page')['status']);
        $this->assertSame('https://t.me/edgenieadmission/42', $results->firstWhere('platform', 'telegram')['permalink']);

        // Cleanup test image files
        foreach ([$aiImagePath, $uploadedPath] as $p) {
            if ($p && file_exists($p)) {
                @unlink($p);
            }
        }
    }
}
