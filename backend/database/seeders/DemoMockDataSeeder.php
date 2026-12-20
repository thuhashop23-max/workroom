<?php

namespace Database\Seeders;

use App\Enums\CallAttemptStatus;
use App\Enums\CallOutcome;
use App\Enums\CallingMode;
use App\Enums\CampaignStatus;
use App\Enums\CampaignType;
use App\Enums\ConsentStatus;
use App\Enums\ExecutionMode;
use App\Enums\FollowUpStatus;
use App\Enums\RecipientStatus;
use App\Models\BalanceSnapshot;
use App\Models\CallAttempt;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\FollowUpNote;
use App\Models\FollowUpTask;
use App\Models\Student;
use App\Models\StudentConsent;
use App\Models\StudentGroup;
use App\Models\SuppressionEntry;
use App\Models\User;
use App\Models\VoiceTemplate;
use App\Models\WebhookEvent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Optional synthetic dataset strictly for MOCK MODE demonstration and local QA.
 */
class DemoMockDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('DemoMockDataSeeder is intended for local/testing mock mode only.');

            return;
        }

        $admin = User::query()->where('email', 'admin@novonex.local')->first() ?? User::first();
        $agent = User::query()->where('email', 'agent@novonex.local')->first() ?? $admin;

        $groupsData = [
            ['name' => 'UIU CSE Students', 'slug' => 'uiu-cse-students', 'description' => 'United International University CSE students', 'color' => '#6366F1'],
            ['name' => 'DIU CSE Students', 'slug' => 'diu-cse-students', 'description' => 'Daffodil International University CSE students', 'color' => '#0EA5E9'],
            ['name' => 'DSA Interested', 'slug' => 'dsa-interested', 'description' => 'Students interested in Data Structures & Algorithms bootcamp', 'color' => '#16A34A'],
            ['name' => 'Admission Students', 'slug' => 'admission-students', 'description' => 'University admission cohort leads', 'color' => '#D97706'],
            ['name' => 'Webinar Participants', 'slug' => 'webinar-participants', 'description' => 'Recent NovoNex career webinar registrants', 'color' => '#8B5CF6'],
        ];

        $groups = [];
        foreach ($groupsData as $g) {
            $groups[$g['slug']] = StudentGroup::firstOrCreate(
                ['slug' => $g['slug']],
                array_merge($g, ['created_by' => $admin?->id])
            );
        }

        $syntheticStudents = [
            ['full_name' => 'Arif Rahman', 'mobile_number' => '01711100101', 'email' => 'arif.demo@example.test', 'university' => 'UIU', 'department' => 'CSE', 'batch' => '231', 'interested_course' => 'Full-Stack Web Engineering', 'district' => 'Dhaka', 'lead_source' => 'Webinar', 'consent_status' => ConsentStatus::VERIFIED, 'groups' => ['uiu-cse-students', 'webinar-participants']],
            ['full_name' => 'Nusrat Jahan', 'mobile_number' => '01711100102', 'email' => 'nusrat.demo@example.test', 'university' => 'DIU', 'department' => 'CSE', 'batch' => '61', 'interested_course' => 'DSA & Competitive Programming', 'district' => 'Dhaka', 'lead_source' => 'Facebook Lead Form', 'consent_status' => ConsentStatus::VERIFIED, 'groups' => ['diu-cse-students', 'dsa-interested']],
            ['full_name' => 'Tanvir Ahmed', 'mobile_number' => '01811100103', 'email' => 'tanvir.demo@example.test', 'university' => 'UIU', 'department' => 'CSE', 'batch' => '232', 'interested_course' => 'DSA & Competitive Programming', 'district' => 'Chattogram', 'lead_source' => 'Campus Seminar', 'consent_status' => ConsentStatus::VERIFIED, 'groups' => ['uiu-cse-students', 'dsa-interested']],
            ['full_name' => 'Farhana Yasmin', 'mobile_number' => '01911100104', 'email' => 'farhana.demo@example.test', 'university' => 'BRACU', 'department' => 'CSE', 'batch' => 'Fall 24', 'interested_course' => 'AI & Machine Learning', 'district' => 'Dhaka', 'lead_source' => 'Website Form', 'consent_status' => ConsentStatus::VERIFIED, 'groups' => ['webinar-participants']],
            ['full_name' => 'Mahmudul Hasan', 'mobile_number' => '01611100105', 'email' => 'mahmud.demo@example.test', 'university' => 'DIU', 'department' => 'SWE', 'batch' => '42', 'interested_course' => 'Full-Stack Web Engineering', 'district' => 'Sylhet', 'lead_source' => 'Referral', 'consent_status' => ConsentStatus::VERIFIED, 'groups' => ['diu-cse-students', 'admission-students']],
            ['full_name' => 'Sadia Afrin', 'mobile_number' => '01511100106', 'email' => 'sadia.demo@example.test', 'university' => 'NSU', 'department' => 'ECE', 'batch' => '241', 'interested_course' => 'Python for Data Science', 'district' => 'Rajshahi', 'lead_source' => 'Webinar', 'consent_status' => ConsentStatus::VERIFIED, 'groups' => ['webinar-participants', 'dsa-interested']],
            ['full_name' => 'Rakibul Islam', 'mobile_number' => '01311100107', 'email' => 'rakib.demo@example.test', 'university' => 'UIU', 'department' => 'CSE', 'batch' => '233', 'interested_course' => 'Full-Stack Web Engineering', 'district' => 'Khulna', 'lead_source' => 'Import (Unverified)', 'consent_status' => ConsentStatus::PENDING, 'groups' => ['uiu-cse-students']],
            ['full_name' => 'Mehedi Hasan', 'mobile_number' => '01411100108', 'email' => 'mehedi.demo@example.test', 'university' => 'DIU', 'department' => 'CSE', 'batch' => '62', 'interested_course' => 'Admission Preparation', 'district' => 'Barishal', 'lead_source' => 'Campus Booth', 'consent_status' => ConsentStatus::REVOKED, 'groups' => ['diu-cse-students', 'admission-students']],
        ];

        $students = [];
        foreach ($syntheticStudents as $row) {
            $groupSlugs = $row['groups'];
            unset($row['groups']);

            $student = Student::firstOrCreate(
                ['mobile_number' => $row['mobile_number']],
                array_merge($row, [
                    'consent_source' => $row['consent_status'] === ConsentStatus::VERIFIED ? 'Synthetic Mock Seed Consent' : null,
                    'consented_at' => $row['consent_status'] === ConsentStatus::VERIFIED ? now()->subDays(10) : null,
                    'tags' => ['mock-demo', strtolower($row['university'])],
                    'created_by' => $admin?->id,
                ])
            );

            StudentConsent::firstOrCreate(
                ['student_id' => $student->id, 'status' => $student->consent_status->value],
                [
                    'source' => $student->consent_source ?? 'Initial Import',
                    'notes' => 'Recorded via mock demo seeder',
                    'recorded_by' => $admin?->id,
                    'recorded_at' => $student->consented_at ?? now()->subDays(10),
                ]
            );

            $groupIds = collect($groupSlugs)->map(fn ($s) => $groups[$s]->id)->all();
            $student->groups()->syncWithoutDetaching($groupIds);
            $students[] = $student;
        }

        // Suppress the revoked student
        $revokedStudent = $students[7];
        SuppressionEntry::firstOrCreate(
            ['phone_number' => $revokedStudent->mobile_number],
            [
                'student_id' => $revokedStudent->id,
                'reason' => 'Student requested permanent do-not-call (mock demo)',
                'source' => 'manual',
                'scope' => 'global',
                'added_by' => $admin?->id,
                'suppressed_at' => now()->subDays(5),
            ]
        );

        // Seed a completed MOCK campaign so dashboard & analytics show realistic mock-labeled data
        $template = VoiceTemplate::query()->first();
        $campaign = Campaign::firstOrCreate(
            ['name' => '[MOCK DEMO] Spring 2026 DSA Bootcamp Promo'],
            [
                'type' => CampaignType::COURSE_PROMOTION,
                'description' => 'Simulated mock-mode campaign for dashboard demonstration.',
                'execution_mode' => ExecutionMode::MOCK,
                'calling_mode' => CallingMode::IVR,
                'language' => 'bn',
                'voice_template_id' => $template?->id,
                'voice_script' => $template?->script_body ?? 'Hello {{student_name}} from {{organization_name}}',
                'confirm_message' => $template?->confirm_message,
                'cancel_message' => $template?->cancel_message,
                'play_count' => 1,
                'ivr_timeout' => 10,
                'audience_config' => ['group_ids' => [$groups['dsa-interested']->id, $groups['uiu-cse-students']->id]],
                'script_context' => ['course_name' => 'DSA Bootcamp', 'organization_name' => 'NovoNex'],
                'calling_window_start' => '09:00',
                'calling_window_end' => '21:00',
                'retry_enabled' => true,
                'max_attempts' => 2,
                'retry_delay_minutes' => 30,
                'retry_outcomes' => ['NO_ANSWER', 'BUSY'],
                'calls_per_minute' => 10,
                'concurrent_call_limit' => 2,
                'estimated_cost' => 18.00,
                'actual_cost' => 16.50,
                'budget_limit' => 100.00,
                'status' => CampaignStatus::COMPLETED,
                'total_targeted_count' => 6,
                'eligible_recipients_count' => 6,
                'excluded_recipients_count' => 2,
                'snapshot_taken_at' => now()->subDays(2),
                'launched_at' => now()->subDays(2),
                'completed_at' => now()->subDays(2)->addHour(),
                'created_by' => $admin?->id,
            ]
        );

        $mockOutcomes = [
            0 => [CallOutcome::CONFIRMED, '1', 38, 3.20],
            1 => [CallOutcome::CONFIRMED, '1', 42, 3.50],
            2 => [CallOutcome::CANCELLED, '2', 24, 2.40],
            3 => [CallOutcome::NO_ANSWER, null, 0, 0.00],
            4 => [CallOutcome::CONFIRMED, '1', 31, 2.90],
            5 => [CallOutcome::BUSY, null, 0, 0.00],
        ];

        foreach ($mockOutcomes as $idx => [$outcome, $digit, $duration, $cost]) {
            $student = $students[$idx];
            $recipient = CampaignRecipient::firstOrCreate(
                ['campaign_id' => $campaign->id, 'normalized_phone' => $student->mobile_number],
                [
                    'student_id' => $student->id,
                    'student_name_snapshot' => $student->full_name,
                    'student_meta_snapshot' => [
                        'university' => $student->university,
                        'batch' => $student->batch,
                        'course_name' => $student->interested_course,
                    ],
                    'resolved_script' => str_replace(
                        ['{{student_name}}', '{{organization_name}}', '{{course_name}}'],
                        [$student->full_name, 'NovoNex', $student->interested_course ?? 'DSA Bootcamp'],
                        $campaign->voice_script
                    ),
                    'status' => RecipientStatus::fromOutcome($outcome),
                    'final_outcome' => $outcome,
                    'dtmf_digit' => $digit,
                    'attempts_count' => 1,
                    'last_attempt_at' => now()->subDays(2)->addMinutes($idx * 4),
                    'responded_at' => $digit ? now()->subDays(2)->addMinutes($idx * 4 + 1) : null,
                ]
            );

            $attempt = CallAttempt::firstOrCreate(
                ['campaign_recipient_id' => $recipient->id, 'attempt_number' => 1],
                [
                    'attempt_uuid' => (string) Str::uuid(),
                    'campaign_id' => $campaign->id,
                    'student_id' => $student->id,
                    'execution_mode' => ExecutionMode::MOCK,
                    'phone_number' => $student->mobile_number,
                    'callback_token_hash' => hash('sha256', Str::random(32)),
                    'provider_call_id' => 'MOCK-CALL-'.str_pad((string) ($idx + 1), 5, '0', STR_PAD_LEFT),
                    'status' => CallAttemptStatus::COMPLETED,
                    'normalized_outcome' => $outcome,
                    'dtmf_digit' => $digit,
                    'http_status' => 200,
                    'started_at' => now()->subDays(2)->addMinutes($idx * 4),
                    'answered_at' => $outcome->isVerifiedAnswered() ? now()->subDays(2)->addMinutes($idx * 4)->addSeconds(5) : null,
                    'callback_received_at' => now()->subDays(2)->addMinutes($idx * 4 + 1),
                    'completed_at' => now()->subDays(2)->addMinutes($idx * 4 + 1),
                    'duration_seconds' => $duration,
                    'billable_seconds' => $duration,
                    'estimated_cost' => $cost,
                    'actual_cost' => $cost,
                ]
            );

            WebhookEvent::firstOrCreate(
                ['call_attempt_id' => $attempt->id],
                [
                    'attempt_uuid_received' => $attempt->attempt_uuid,
                    'http_method' => 'GET',
                    'source_ip' => '127.0.0.1',
                    'payload_redacted' => [
                        'attempt_id' => $attempt->attempt_uuid,
                        'token' => '[REDACTED]',
                        'phone' => $student->mobile_number,
                        'status' => strtolower($outcome->value),
                        'digit' => $digit,
                    ],
                    'raw_status' => strtolower($outcome->value),
                    'raw_digit' => $digit,
                    'mapped_outcome' => $outcome,
                    'processing_status' => 'processed',
                    'received_at' => $attempt->callback_received_at,
                    'processed_at' => $attempt->callback_received_at,
                ]
            );

            if ($outcome === CallOutcome::CONFIRMED) {
                $task = FollowUpTask::firstOrCreate(
                    ['campaign_id' => $campaign->id, 'student_id' => $student->id],
                    [
                        'campaign_recipient_id' => $recipient->id,
                        'assigned_to' => $agent?->id,
                        'status' => $idx === 0 ? FollowUpStatus::CONTACTED : FollowUpStatus::NEW_LEAD,
                        'priority' => $idx === 0 ? 'high' : 'normal',
                        'next_follow_up_at' => now()->addHours(4 + $idx),
                        'last_contacted_at' => $idx === 0 ? now()->subDay() : null,
                        'summary' => 'Student pressed 1 in mock voice campaign.',
                    ]
                );

                if ($idx === 0) {
                    FollowUpNote::firstOrCreate(
                        ['follow_up_task_id' => $task->id],
                        [
                            'student_id' => $student->id,
                            'user_id' => $agent?->id,
                            'note' => 'Spoke briefly; student requested syllabus PDF and scholarship info.',
                            'outcome_tag' => 'interested',
                        ]
                    );
                }
            }
        }

        BalanceSnapshot::firstOrCreate(
            ['provider' => 'epbx', 'mode' => ExecutionMode::MOCK->value],
            [
                'global_balance' => 2500.00,
                'ip_balance' => 1250.00,
                'currency' => 'BDT',
                'status' => 'ok',
                'raw_summary' => ['simulated' => true, 'note' => 'Simulated mock wallet balance'],
                'fetched_at' => now(),
            ]
        );
    }
}
