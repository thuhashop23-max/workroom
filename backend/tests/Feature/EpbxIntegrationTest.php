<?php

namespace Tests\Feature;

use App\Enums\CallAttemptStatus;
use App\Enums\CampaignStatus;
use App\Enums\ConsentStatus;
use App\Enums\ExecutionMode;
use App\Jobs\ProcessCallAttemptJob;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\IntegrationSetting;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EpbxIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('email', 'admin@novonex.local')->firstOrFail();
    }

    public function test_ssrf_allowlist_blocks_untrusted_hosts_and_token_never_leaks(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        // SSRF block
        $this->putJson('/api/integrations/epbx', [
            'mode' => 'live',
            'base_url' => 'https://169.254.169.254/latest/meta-data',
            'calls_per_minute' => 10,
            'max_concurrent_calls' => 1,
            'balance_warning_threshold' => 100,
        ])->assertStatus(422)->assertJsonValidationErrors('base_url');

        // Valid official host + secret token saved encrypted and NEVER returned raw
        $secretToken = 'epbx_live_super_secret_token_987654';
        $res = $this->putJson('/api/integrations/epbx', [
            'mode' => 'live',
            'base_url' => 'https://epbx.bd/api/v1',
            'api_token' => $secretToken,
            'caller_id' => '09612000000',
            'webhook_base_url' => 'https://nexcall.novonex.tech',
            'calls_per_minute' => 15,
            'max_concurrent_calls' => 2,
            'balance_warning_threshold' => 200,
        ])->assertOk();

        $this->assertStringNotContainsString($secretToken, $res->getContent());
        $this->assertTrue($res->json('data.has_api_token'));
        $this->assertStringEndsWith('7654', (string) $res->json('data.masked_api_token'));
    }

    public function test_live_provider_auth_failure_401_pauses_campaign_without_mock_fallback(): void
    {
        Http::fake([
            'https://epbx.bd/api/v1/calls/verify' => Http::response(['message' => 'Unauthorized token'], 401),
        ]);

        [$campaign, $recipient] = $this->setupLiveCampaignAndRecipient();

        app()->call([new ProcessCallAttemptJob($campaign->id, $recipient->id), 'handle']);

        $campaign->refresh();
        $attempt = CallAttempt::query()->where('campaign_id', $campaign->id)->firstOrFail();

        $this->assertSame(CampaignStatus::PAUSED, $campaign->status);
        $this->assertSame(CallAttemptStatus::FAILED, $attempt->status);
        $this->assertSame(401, $attempt->http_status);
    }

    public function test_live_provider_ambiguous_timeout_marks_reconciliation_required_and_does_not_retry(): void
    {
        Http::fake([
            'https://epbx.bd/api/v1/calls/verify' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
        ]);

        [$campaign, $recipient] = $this->setupLiveCampaignAndRecipient();

        app()->call([new ProcessCallAttemptJob($campaign->id, $recipient->id), 'handle']);

        $attempt = CallAttempt::query()->where('campaign_id', $campaign->id)->firstOrFail();
        $this->assertSame(CallAttemptStatus::RECONCILIATION_REQUIRED, $attempt->status);
        $this->assertTrue($attempt->reconciliation_required);
        $this->assertSame(1, CallAttempt::query()->where('campaign_id', $campaign->id)->count());
    }

    public function test_live_provider_429_rate_limit_requeues_safely(): void
    {
        Http::fake([
            'https://epbx.bd/api/v1/calls/verify' => Http::response(['message' => 'Too Many Requests'], 429),
        ]);

        \Illuminate\Support\Facades\Queue::fake();
        [$campaign, $recipient] = $this->setupLiveCampaignAndRecipient();

        app()->call([new ProcessCallAttemptJob($campaign->id, $recipient->id), 'handle']);

        $attempt = CallAttempt::query()->where('campaign_id', $campaign->id)->firstOrFail();
        $this->assertSame(429, $attempt->http_status);
        \Illuminate\Support\Facades\Queue::assertPushed(ProcessCallAttemptJob::class);
    }

    private function setupLiveCampaignAndRecipient(): array
    {
        $setting = IntegrationSetting::epbx();
        $setting->mode = ExecutionMode::LIVE;
        $setting->base_url = 'https://epbx.bd/api/v1';
        $setting->webhook_base_url = 'https://nexcall.novonex.tech';
        $setting->setApiTokenPlain('fake-live-token-for-unit-test');
        $setting->save();

        $student = Student::create([
            'full_name' => 'Live Test Student',
            'mobile_number' => '01740000001',
            'consent_status' => ConsentStatus::VERIFIED,
        ]);

        $campaign = Campaign::create([
            'name' => 'Live HTTP Fake Campaign',
            'execution_mode' => ExecutionMode::LIVE,
            'voice_script' => 'Hello Test',
            'status' => CampaignStatus::RUNNING,
            'calling_window_start' => '00:00',
            'calling_window_end' => '23:59',
            'max_attempts' => 2,
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'student_id' => $student->id,
            'student_name_snapshot' => $student->full_name,
            'normalized_phone' => $student->mobile_number,
            'resolved_script' => 'Hello Test',
            'status' => 'pending',
        ]);

        return [$campaign, $recipient];
    }
}
