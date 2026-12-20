<?php

namespace Tests\Feature;

use App\Enums\CallOutcome;
use App\Enums\CampaignStatus;
use App\Enums\ConsentStatus;
use App\Jobs\ProcessCallAttemptJob;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\Student;
use App\Models\StudentGroup;
use App\Models\SuppressionEntry;
use App\Models\User;
use App\Services\Telephony\MockEpBxService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignAndQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('email', 'admin@novonex.local')->firstOrFail();
        MockEpBxService::$forcedOutcome = null;
    }

    protected function tearDown(): void
    {
        MockEpBxService::$forcedOutcome = null;
        parent::tearDown();
    }

    public function test_audience_snapshot_deduplicates_across_groups_and_excludes_ineligible(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $g1 = StudentGroup::create(['name' => 'Group A', 'slug' => 'group-a']);
        $g2 = StudentGroup::create(['name' => 'Group B', 'slug' => 'group-b']);

        $eligible = Student::create(['full_name' => 'Eligible One', 'mobile_number' => '01710000001', 'consent_status' => ConsentStatus::VERIFIED]);
        $pending = Student::create(['full_name' => 'No Consent', 'mobile_number' => '01710000002', 'consent_status' => ConsentStatus::PENDING]);
        $suppressed = Student::create(['full_name' => 'Suppressed', 'mobile_number' => '01710000003', 'consent_status' => ConsentStatus::VERIFIED]);
        SuppressionEntry::create(['phone_number' => '01710000003', 'reason' => 'DNC', 'suppressed_at' => now()]);

        // Eligible student is in BOTH groups -> must be deduplicated!
        $g1->students()->attach([$eligible->id, $pending->id, $suppressed->id]);
        $g2->students()->attach([$eligible->id]);

        $campaignRes = $this->postJson('/api/campaigns', [
            'name' => 'Snapshot Test Campaign',
            'type' => 'course_promotion',
            'calling_mode' => 'ivr',
            'language' => 'en',
            'voice_script' => 'Hello {{student_name}} from {{organization_name}}.',
            'audience_config' => ['mode' => 'groups', 'group_ids' => [$g1->id, $g2->id]],
            'calling_window_start' => '00:00',
            'calling_window_end' => '23:59',
        ])->assertCreated();

        $campaignId = $campaignRes->json('data.id');

        // Launch requires explicit confirmation
        $this->postJson("/api/campaigns/{$campaignId}/launch", [
            'confirm_launch' => false,
        ])->assertStatus(422);

        MockEpBxService::$forcedOutcome = CallOutcome::CONFIRMED;

        $this->postJson("/api/campaigns/{$campaignId}/launch", [
            'confirm_launch' => true,
        ])->assertOk();

        $campaign = Campaign::query()->findOrFail($campaignId);
        $this->assertSame(1, $campaign->eligible_recipients_count);
        $this->assertSame(2, $campaign->excluded_recipients_count);
        $this->assertSame(1, CallAttempt::query()->where('campaign_id', $campaignId)->count());
        $this->assertSame(CampaignStatus::COMPLETED, $campaign->status);

        // Adding a new student to Group A afterwards must NOT alter the campaign snapshot
        $lateStudent = Student::create(['full_name' => 'Latecomer', 'mobile_number' => '01710000099', 'consent_status' => ConsentStatus::VERIFIED]);
        $g1->students()->attach($lateStudent->id);

        $this->assertSame(3, $campaign->recipients()->count());
    }

    public function test_paused_campaign_cannot_initiate_new_calls(): void
    {
        Queue::fake();
        $this->actingAs($this->admin, 'sanctum');

        $student = Student::create(['full_name' => 'Pause Test', 'mobile_number' => '01720000001', 'consent_status' => ConsentStatus::VERIFIED]);

        $res = $this->postJson('/api/campaigns', [
            'name' => 'Pause Guard Test',
            'type' => 'course_promotion',
            'calling_mode' => 'ivr',
            'language' => 'en',
            'voice_script' => 'Hello {{student_name}}.',
            'audience_config' => ['mode' => 'individual', 'student_ids' => [$student->id]],
            'calling_window_start' => '00:00',
            'calling_window_end' => '23:59',
        ])->assertCreated();

        $campaign = Campaign::query()->findOrFail($res->json('data.id'));

        $this->postJson("/api/campaigns/{$campaign->id}/launch", ['confirm_launch' => true])->assertOk();
        $this->postJson("/api/campaigns/{$campaign->id}/pause")->assertOk();

        $campaign->refresh();
        $this->assertSame(CampaignStatus::PAUSED, $campaign->status);

        $recipient = $campaign->recipients()->where('is_excluded', false)->firstOrFail();

        // Running the job manually while paused must NOT create any call attempt!
        app()->call([new ProcessCallAttemptJob($campaign->id, $recipient->id), 'handle']);
        $this->assertSame(0, CallAttempt::query()->where('campaign_id', $campaign->id)->count());
    }

    public function test_budget_safety_limit_pauses_campaign_before_exceeding_cap(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $s1 = Student::create(['full_name' => 'Budget 1', 'mobile_number' => '01730000001', 'consent_status' => ConsentStatus::VERIFIED]);
        $s2 = Student::create(['full_name' => 'Budget 2', 'mobile_number' => '01730000002', 'consent_status' => ConsentStatus::VERIFIED]);

        $res = $this->postJson('/api/campaigns', [
            'name' => 'Budget Limit Campaign',
            'type' => 'course_promotion',
            'calling_mode' => 'ivr',
            'language' => 'en',
            'voice_script' => 'Hello {{student_name}}.',
            'audience_config' => ['mode' => 'individual', 'student_ids' => [$s1->id, $s2->id]],
            'calling_window_start' => '00:00',
            'calling_window_end' => '23:59',
            'budget_limit' => 2.50, // Mock CONFIRMED costs 2.80 -> 2nd recipient must pause campaign!
        ])->assertCreated();

        $campaignId = $res->json('data.id');
        MockEpBxService::$forcedOutcome = CallOutcome::CONFIRMED;

        $this->postJson("/api/campaigns/{$campaignId}/launch", ['confirm_launch' => true])->assertOk();

        $campaign = Campaign::query()->findOrFail($campaignId);
        $this->assertSame(CampaignStatus::PAUSED, $campaign->status);
        $this->assertSame(1, CallAttempt::query()->where('campaign_id', $campaignId)->count());
    }
}
