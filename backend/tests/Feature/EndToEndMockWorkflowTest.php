<?php

namespace Tests\Feature;

use App\Enums\CallOutcome;
use App\Models\Student;
use App\Models\User;
use App\Services\Telephony\MockEpBxService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Full 14-step end-to-end API workflow test in MOCK MODE (Section 30).
 * 100% network-isolated from real ePBX calling.
 */
class EndToEndMockWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        MockEpBxService::$forcedOutcome = null;
        parent::tearDown();
    }

    public function test_complete_14_step_mock_campaign_workflow(): void
    {
        $this->seed(DatabaseSeeder::class);

        // 1. Log in as development administrator
        $login = $this->postJson('/api/auth/login', [
            'email' => 'admin@novonex.local',
            'password' => 'NexCall@Dev2026!',
        ])->assertOk();
        $token = $login->json('data.token');
        $headers = ['Authorization' => "Bearer {$token}"];

        // 2. Import synthetic sample student list
        $csv = implode("\n", [
            'full_name,mobile_number,university,department,interested_course,consent_status',
            'E2E Confirmed,+8801770000101,UIU,CSE,DSA Bootcamp,verified',
            'E2E Cancelled,8801770000102,DIU,CSE,DSA Bootcamp,verified',
            'E2E Unverified,01770000103,NSU,ECE,DSA Bootcamp,pending',
        ]);
        $file = UploadedFile::fake()->createWithContent('e2e-students.csv', $csv);

        $preview = $this->withHeaders($headers)->postJson('/api/imports/students/preview', ['file' => $file])->assertCreated();
        $batchId = $preview->json('data.batch.id');

        // 3. Confirm import (missing consent stays pending/ineligible)
        $this->withHeaders($headers)->postJson('/api/imports/students/confirm', [
            'import_batch_id' => $batchId,
            'duplicate_strategy' => 'skip',
        ])->assertOk();

        $s1 = Student::query()->where('mobile_number', '01770000101')->firstOrFail();
        $s2 = Student::query()->where('mobile_number', '01770000102')->firstOrFail();
        $s3 = Student::query()->where('mobile_number', '01770000103')->firstOrFail();
        $this->assertTrue($s1->isMarketingEligible());
        $this->assertFalse($s3->isMarketingEligible());

        // 4. Create student group
        $groupRes = $this->withHeaders($headers)->postJson('/api/groups', [
            'name' => 'E2E Bootcamp Cohort',
            'student_ids' => [$s1->id, $s2->id, $s3->id],
        ])->assertCreated();
        $groupId = $groupRes->json('data.id');

        // 5. Create voice template
        $tplRes = $this->withHeaders($headers)->postJson('/api/voice-templates', [
            'name' => 'E2E Bangla Promo',
            'language' => 'bn',
            'campaign_type' => 'course_promotion',
            'script_body' => 'আসসালামু আলাইকুম {{student_name}}। {{organization_name}} থেকে {{course_name}} কোর্সের জন্য ১ চাপুন।',
            'confirm_message' => 'ধন্যবাদ।',
            'cancel_message' => 'বাতিল করা হয়েছে।',
        ])->assertCreated();
        $tplId = $tplRes->json('data.id');

        // 6. Create campaign
        $campRes = $this->withHeaders($headers)->postJson('/api/campaigns', [
            'name' => 'E2E Mock Campaign',
            'type' => 'course_promotion',
            'calling_mode' => 'ivr',
            'language' => 'bn',
            'voice_template_id' => $tplId,
            'voice_script' => 'আসসালামু আলাইকুম {{student_name}}। {{organization_name}} থেকে {{course_name}} কোর্সের জন্য ১ চাপুন।',
            'confirm_message' => 'ধন্যবাদ।',
            'cancel_message' => 'বাতিল করা হয়েছে।',
            'audience_config' => ['mode' => 'groups', 'group_ids' => [$groupId]],
            'calling_window_start' => '00:00',
            'calling_window_end' => '23:59',
        ])->assertCreated();
        $campaignId = $campRes->json('data.id');

        // 7, 8, 9. Launch in mock mode -> processes mock attempts & delivers simulated webhooks
        MockEpBxService::$forcedOutcome = CallOutcome::CONFIRMED;
        $this->withHeaders($headers)->postJson("/api/campaigns/{$campaignId}/launch", [
            'confirm_launch' => true,
        ])->assertOk();

        // 10 & 11. Verify confirmed recipients and campaign analytics (2 eligible, 1 excluded pending)
        $analytics = $this->withHeaders($headers)->getJson("/api/campaigns/{$campaignId}/analytics")->assertOk();
        $this->assertSame(2, $analytics->json('data.metrics.eligible_recipients'));
        $this->assertSame(1, $analytics->json('data.metrics.excluded_recipients'));
        $this->assertSame(2, $analytics->json('data.metrics.confirmed_recipients'));
        $this->assertEquals(100.0, $analytics->json('data.metrics.confirmation_rate'));

        // 12. Export interested-student records
        $this->withHeaders($headers)->get("/api/follow-ups/export?format=csv")->assertOk();

        // 13. Assign a follow-up agent and add a note
        $followUps = $this->withHeaders($headers)->getJson("/api/follow-ups?campaign_id={$campaignId}")->assertOk();
        $this->assertCount(2, $followUps->json('data'));
        $leadId = $followUps->json('data.0.id');
        $agent = User::query()->where('email', 'agent@novonex.local')->firstOrFail();

        $this->withHeaders($headers)->putJson("/api/follow-ups/{$leadId}", [
            'assigned_to' => $agent->id,
            'status' => 'contacted',
        ])->assertOk();

        $this->withHeaders($headers)->postJson("/api/follow-ups/{$leadId}/notes", [
            'note' => 'Spoke with student; interested in weekend batch.',
        ])->assertCreated();

        // 14. Verify complete call history
        $calls = $this->withHeaders($headers)->getJson("/api/calls?campaign_id={$campaignId}")->assertOk();
        $this->assertCount(2, $calls->json('data'));
        $this->assertSame('CONFIRMED', $calls->json('data.0.normalized_outcome'));
    }
}
