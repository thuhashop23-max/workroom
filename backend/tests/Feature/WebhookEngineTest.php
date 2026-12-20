<?php

namespace Tests\Feature;

use App\Enums\CallAttemptStatus;
use App\Enums\CallOutcome;
use App\Enums\CampaignStatus;
use App\Enums\ConsentStatus;
use App\Enums\ExecutionMode;
use App\Enums\RecipientStatus;
use App\Jobs\ProcessCallAttemptJob;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\FollowUpTask;
use App\Models\Student;
use App\Models\User;
use App\Models\WebhookEvent;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebhookEngineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('email', 'admin@novonex.local')->firstOrFail();
    }

    public function test_invalid_token_and_phone_mismatch_are_rejected(): void
    {
        [$campaign, $recipient, $attempt, $rawToken] = $this->createAttempt('01750000001');

        // Wrong token
        $this->getJson("/api/webhooks/epbx?attempt_id={$attempt->attempt_uuid}&token=wrong-token&phone=01750000001&status=confirmed&digit=1")
            ->assertStatus(401);

        // Phone mismatch
        $this->getJson("/api/webhooks/epbx?attempt_id={$attempt->attempt_uuid}&token={$rawToken}&phone=01899999999&status=confirmed&digit=1")
            ->assertStatus(422);

        $this->assertSame(2, WebhookEvent::query()->where('processing_status', 'rejected')->count());
        $this->assertNull($attempt->fresh()->normalized_outcome);
    }

    public function test_press_1_get_webhook_confirms_creates_followup_and_ignores_duplicates_and_delayed_failures(): void
    {
        [$campaign, $recipient, $attempt, $rawToken] = $this->createAttempt('01750000002');

        // Valid GET Press 1
        $this->getJson("/api/webhooks/epbx?attempt_id={$attempt->attempt_uuid}&token={$rawToken}&phone=01750000002&status=confirmed&digit=1")
            ->assertOk()
            ->assertJsonPath('outcome', 'CONFIRMED')
            ->assertJsonPath('status', 'processed');

        $this->assertSame(CallOutcome::CONFIRMED, $recipient->fresh()->final_outcome);
        $this->assertSame('1', $recipient->fresh()->dtmf_digit);
        $this->assertSame(1, FollowUpTask::query()->where('campaign_id', $campaign->id)->count());

        // Duplicate callback -> idempotent, does NOT duplicate FollowUpTask
        $this->getJson("/api/webhooks/epbx?attempt_id={$attempt->attempt_uuid}&token={$rawToken}&phone=01750000002&status=confirmed&digit=1")
            ->assertOk()
            ->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, FollowUpTask::query()->where('campaign_id', $campaign->id)->count());

        // Delayed older FAILED callback must NOT overwrite CONFIRMED decision!
        $this->postJson('/api/webhooks/epbx', [
            'attempt_id' => $attempt->attempt_uuid,
            'token' => $rawToken,
            'phone' => '01750000002',
            'status' => 'FAILED',
        ])->assertOk()->assertJsonPath('status', 'ignored_out_of_order');

        $this->assertSame(CallOutcome::CONFIRMED, $attempt->fresh()->normalized_outcome);
        $this->assertSame(CallOutcome::CONFIRMED, $recipient->fresh()->final_outcome);

        // Verify token is redacted in webhook_events table
        $event = WebhookEvent::query()->where('call_attempt_id', $attempt->id)->firstOrFail();
        $this->assertSame('[REDACTED]', $event->payload_redacted['token']);
    }

    public function test_press_2_vs_carrier_cancelled_distinction_and_post_callback(): void
    {
        [, $r1, $a1, $t1] = $this->createAttempt('01750000003');
        [, $r2, $a2, $t2] = $this->createAttempt('01750000004');

        // Student pressed 2 -> CANCELLED
        $this->postJson('/api/webhooks/epbx', [
            'attempt_id' => $a1->attempt_uuid,
            'token' => $t1,
            'phone' => '01750000003',
            'status' => 'rejected',
            'digit_pressed' => '2',
        ])->assertOk()->assertJsonPath('outcome', 'CANCELLED');
        $this->assertSame(CallOutcome::CANCELLED, $r1->fresh()->final_outcome);

        // Carrier CANCELLED without digit 2 -> CARRIER_CANCELLED (not student Press 2!)
        $this->getJson("/api/webhooks/epbx?attempt_id={$a2->attempt_uuid}&token={$t2}&phone=01750000004&status=CANCELLED")
            ->assertOk()
            ->assertJsonPath('outcome', 'CARRIER_CANCELLED');
        $this->assertSame(CallOutcome::CARRIER_CANCELLED, $r2->fresh()->final_outcome);
    }

    public function test_retry_scheduled_on_no_answer_and_enforces_max_attempts(): void
    {
        Queue::fake();
        [$campaign, $recipient, $attempt, $rawToken] = $this->createAttempt('01750000005', retryEnabled: true, maxAttempts: 2);

        $this->getJson("/api/webhooks/epbx?attempt_id={$attempt->attempt_uuid}&token={$rawToken}&phone=01750000005&status=NOANSWER")
            ->assertOk()
            ->assertJsonPath('outcome', 'NO_ANSWER');

        $this->assertSame(RecipientStatus::RETRY_SCHEDULED, $recipient->fresh()->status);
        Queue::assertPushed(ProcessCallAttemptJob::class);

        // Second attempt reaches max_attempts (2) -> must NOT schedule a 3rd retry
        Queue::fake();
        $recipient->update(['attempts_count' => 2]);
        $token2 = bin2hex(random_bytes(16));
        $attempt2 = CallAttempt::create([
            'attempt_uuid' => (string) Str::uuid(),
            'campaign_id' => $campaign->id,
            'campaign_recipient_id' => $recipient->id,
            'student_id' => $recipient->student_id,
            'attempt_number' => 2,
            'execution_mode' => ExecutionMode::MOCK,
            'phone_number' => '01750000005',
            'callback_token_hash' => hash('sha256', $token2),
            'status' => CallAttemptStatus::SUBMITTED,
            'started_at' => now(),
        ]);

        $this->getJson("/api/webhooks/epbx?attempt_id={$attempt2->attempt_uuid}&token={$token2}&phone=01750000005&status=NOANSWER")
            ->assertOk();

        $this->assertSame(RecipientStatus::NO_ANSWER, $recipient->fresh()->status);
        Queue::assertNotPushed(ProcessCallAttemptJob::class);
    }

    public function test_accurate_campaign_analytics_and_zero_division_safety(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $campaign = Campaign::create([
            'name' => 'Analytics Math Campaign',
            'execution_mode' => ExecutionMode::MOCK,
            'voice_script' => 'Hello',
            'status' => CampaignStatus::COMPLETED,
            'eligible_recipients_count' => 4,
            'total_targeted_count' => 4,
        ]);

        $outcomes = [
            ['01760000001', CallOutcome::CONFIRMED, '1', 1, 2.50],
            ['01760000002', CallOutcome::CONFIRMED, '1', 1, 2.50],
            ['01760000003', CallOutcome::CANCELLED, '2', 1, 2.00],
            ['01760000004', CallOutcome::NO_ANSWER, null, 2, 0.00],
        ];

        foreach ($outcomes as [$phone, $outcome, $digit, $attempts, $cost]) {
            $rec = CampaignRecipient::create([
                'campaign_id' => $campaign->id,
                'student_name_snapshot' => "Student {$phone}",
                'normalized_phone' => $phone,
                'resolved_script' => 'Hello',
                'status' => RecipientStatus::fromOutcome($outcome),
                'final_outcome' => $outcome,
                'dtmf_digit' => $digit,
                'attempts_count' => $attempts,
            ]);

            for ($i = 1; $i <= $attempts; $i++) {
                CallAttempt::create([
                    'attempt_uuid' => (string) Str::uuid(),
                    'campaign_id' => $campaign->id,
                    'campaign_recipient_id' => $rec->id,
                    'attempt_number' => $i,
                    'execution_mode' => ExecutionMode::MOCK,
                    'phone_number' => $phone,
                    'callback_token_hash' => hash('sha256', Str::random(16)),
                    'status' => CallAttemptStatus::COMPLETED,
                    'normalized_outcome' => $outcome,
                    'actual_cost' => $i === 1 ? $cost : 0.00,
                    'started_at' => now(),
                ]);
            }
        }

        $res = $this->getJson("/api/campaigns/{$campaign->id}/analytics")->assertOk();
        $m = $res->json('data.metrics');

        // 2 confirmed / 4 eligible = 50%
        $this->assertEquals(50.0, $m['confirmation_rate']);
        // (2 confirmed + 1 cancelled) / 4 attempted = 75%
        $this->assertEquals(75.0, $m['response_rate']);
        // 3 answered / 4 attempted = 75%
        $this->assertEquals(75.0, $m['answer_rate']);
        // 5 total attempts vs 4 unique attempted recipients
        $this->assertSame(5, $m['total_call_attempts']);
        $this->assertSame(4, $m['unique_attempted_recipients']);
        // 7.00 verified cost / 2 confirmed = 3.50
        $this->assertEquals(3.5, $m['cost_per_confirmed_lead']);
    }

    private function createAttempt(string $phone, bool $retryEnabled = false, int $maxAttempts = 1): array
    {
        $student = Student::create([
            'full_name' => "Student {$phone}",
            'mobile_number' => $phone,
            'consent_status' => ConsentStatus::VERIFIED,
        ]);

        $campaign = Campaign::create([
            'name' => "Webhook Campaign {$phone}",
            'execution_mode' => ExecutionMode::MOCK,
            'voice_script' => 'Hello',
            'status' => CampaignStatus::RUNNING,
            'calling_window_start' => '00:00',
            'calling_window_end' => '23:59',
            'retry_enabled' => $retryEnabled,
            'max_attempts' => $maxAttempts,
            'retry_delay_minutes' => 15,
            'retry_outcomes' => ['NO_ANSWER', 'BUSY'],
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'student_id' => $student->id,
            'student_name_snapshot' => $student->full_name,
            'normalized_phone' => $phone,
            'resolved_script' => 'Hello',
            'status' => RecipientStatus::CALLING,
            'attempts_count' => 1,
        ]);

        $rawToken = bin2hex(random_bytes(16));
        $attempt = CallAttempt::create([
            'attempt_uuid' => (string) Str::uuid(),
            'campaign_id' => $campaign->id,
            'campaign_recipient_id' => $recipient->id,
            'student_id' => $student->id,
            'attempt_number' => 1,
            'execution_mode' => ExecutionMode::MOCK,
            'phone_number' => $phone,
            'callback_token_hash' => hash('sha256', $rawToken),
            'status' => CallAttemptStatus::SUBMITTED,
            'started_at' => now(),
        ]);

        return [$campaign, $recipient, $attempt, $rawToken];
    }
}
