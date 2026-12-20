<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Role;
use App\Models\Student;
use App\Models\StudentGroup;
use App\Models\User;
use App\Models\VoiceTemplate;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoMockDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_required_tables_exist_and_seeders_run_cleanly(): void
    {
        $requiredTables = [
            'users',
            'roles',
            'permissions',
            'role_user',
            'permission_role',
            'students',
            'student_groups',
            'student_group_members',
            'student_consents',
            'suppression_list',
            'import_batches',
            'voice_templates',
            'campaigns',
            'campaign_recipients',
            'call_attempts',
            'webhook_events',
            'follow_up_tasks',
            'follow_up_notes',
            'integration_settings',
            'system_settings',
            'activity_logs',
            'balance_snapshots',
            'jobs',
            'failed_jobs',
            'personal_access_tokens',
        ];

        foreach ($requiredTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing required table: {$table}");
        }

        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoMockDataSeeder::class);

        $this->assertCount(4, Role::all());
        $this->assertGreaterThanOrEqual(4, User::count());
        $this->assertGreaterThanOrEqual(4, VoiceTemplate::count());
        $this->assertGreaterThanOrEqual(8, Student::count());
        $this->assertGreaterThanOrEqual(5, StudentGroup::count());
        $this->assertGreaterThanOrEqual(1, Campaign::count());
    }
}
