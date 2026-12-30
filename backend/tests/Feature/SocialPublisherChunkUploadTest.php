<?php

namespace Tests\Feature;

use App\Models\YoutubeAccount;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialPublisherChunkUploadTest extends TestCase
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

    public function test_chunked_video_upload_assembles_file_and_publishes_to_youtube(): void
    {
        $yt = YoutubeAccount::create([
            'channel_id' => 'UC_CHUNK_TEST_1',
            'channel_title' => 'Chunk Test Channel',
            'client_id' => 'cid',
            'client_secret' => 'csec',
            'refresh_token' => 'rtok',
            'access_token' => 'atok',
            'token_expires_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $part1 = UploadedFile::fake()->createWithContent('demo.mp4', str_repeat('A', 1024));
        $part2 = UploadedFile::fake()->createWithContent('demo.mp4', str_repeat('B', 1024));

        // 1. Upload chunk 0
        $this->withToken($this->adminToken)
            ->post('/api/publisher/upload-chunk', [
                'upload_id' => 'test_upload_123',
                'chunk_index' => 0,
                'total_chunks' => 2,
                'total_size' => 2048,
                'filename' => 'demo.mp4',
                'mime_type' => 'video/mp4',
                'chunk' => $part1,
            ])
            ->assertOk()
            ->assertJsonPath('data.done', false);

        // 2. Upload final chunk 1
        $finalChunkRes = $this->withToken($this->adminToken)
            ->post('/api/publisher/upload-chunk', [
                'upload_id' => 'test_upload_123',
                'chunk_index' => 1,
                'total_chunks' => 2,
                'total_size' => 2048,
                'filename' => 'demo.mp4',
                'mime_type' => 'video/mp4',
                'chunk' => $part2,
            ])
            ->assertCreated()
            ->assertJsonPath('data.done', true)
            ->assertJsonPath('data.media_type', 'video')
            ->assertJsonPath('data.size_bytes', 2048);

        $uploadToken = (string) $finalChunkRes->json('data.upload_token');
        $this->assertNotEmpty($uploadToken);

        // 3. Reject total_size > 5 GB
        $this->withToken($this->adminToken)
            ->postJson('/api/publisher/upload-chunk', [
                'upload_id' => 'too_big_upload',
                'chunk_index' => 0,
                'total_chunks' => 1,
                'total_size' => 6000000000, // > 5 GB
                'filename' => 'huge.mp4',
                'chunk' => $part1,
            ])
            ->assertStatus(422);

        // 4. Publish using upload_token to YouTube (mocking resumable upload)
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.fresh',
                'expires_in' => 3600,
            ], 200),
            'www.googleapis.com/upload/youtube/v3/videos*' => Http::response(
                [],
                200,
                ['Location' => 'https://upload.example.test/yt-session-1']
            ),
            'upload.example.test/yt-session-1' => Http::response([
                'id' => 'yt_vid_5gb_test',
            ], 200),
        ]);

        $pubRes = $this->withToken($this->adminToken)
            ->post('/api/publisher/posts', [
                'title' => '5GB Ready Video',
                'caption' => 'Chunked upload test',
                'upload_token' => $uploadToken,
                'publish_now' => '1',
                'targets' => json_encode([
                    ['platform' => 'youtube', 'id' => $yt->id, 'name' => $yt->channel_title],
                ]),
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.target_results.0.platform_post_id', 'yt_vid_5gb_test');

        // Cleanup generated test file
        $postId = $pubRes->json('data.id');
        if ($postId) {
            $this->withToken($this->adminToken)->deleteJson("/api/publisher/posts/{$postId}")->assertOk();
        }
        $chunkDir = public_path('uploads/publisher/chunks');
        if (File::isDirectory($chunkDir)) {
            File::cleanDirectory($chunkDir);
        }
    }
}
