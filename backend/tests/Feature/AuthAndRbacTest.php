<?php

namespace Tests\Feature;

use App\Enums\ConsentStatus;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_can_login_fetch_me_and_logout(): void
    {
        $login = $this->postJson('/api/auth/login', [
            'email' => 'admin@novonex.local',
            'password' => 'NexCall@Dev2026!',
        ]);

        $login->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.primary_role.name', 'super_admin')
            ->assertJsonPath('data.epbx_mode', 'mock');

        $token = $login->json('data.token');
        $this->assertNotEmpty($token);

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'admin@novonex.local');

        $this->withToken($token)->postJson('/api/auth/logout')
            ->assertOk();
    }

    public function test_login_rate_limiting_blocks_brute_force(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'admin@novonex.local',
                'password' => 'WrongPassword1!',
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', [
            'email' => 'admin@novonex.local',
            'password' => 'WrongPassword1!',
        ])->assertStatus(429);
    }

    public function test_role_based_authorization_enforced_on_backend(): void
    {
        // Follow-up agent cannot access ePBX integration or launch campaigns
        $agentLogin = $this->postJson('/api/auth/login', [
            'email' => 'agent@novonex.local',
            'password' => 'NexCall@Dev2026!',
        ])->assertOk();
        $agentToken = $agentLogin->json('data.token');

        $this->withToken($agentToken)->getJson('/api/integrations/epbx')->assertForbidden();
        $this->withToken($agentToken)->getJson('/api/team')->assertForbidden();
        $this->withToken($agentToken)->postJson('/api/campaigns', [])->assertForbidden();
        $this->withToken($agentToken)->getJson('/api/follow-ups')->assertOk();

        $mgrLogin = $this->withHeaders(['Authorization' => ''])->postJson('/api/auth/login', [
            'email' => 'manager@novonex.local',
            'password' => 'NexCall@Dev2026!',
        ])->assertOk();
        $mgrToken = $mgrLogin->json('data.token');
        $this->app['auth']->forgetGuards();

        $this->withToken($mgrToken)->getJson('/api/campaigns')->assertOk();
        $this->withToken($mgrToken)->getJson('/api/integrations/epbx')->assertForbidden();
        $this->withToken($mgrToken)->getJson('/api/team')->assertForbidden();
    }

    public function test_viewer_receives_masked_student_phone_numbers(): void
    {
        Student::create([
            'full_name' => 'Privacy Test Student',
            'mobile_number' => '01712345678',
            'consent_status' => ConsentStatus::VERIFIED,
        ]);

        $viewerLogin = $this->postJson('/api/auth/login', [
            'email' => 'viewer@novonex.local',
            'password' => 'NexCall@Dev2026!',
        ])->assertOk();
        $viewerToken = $viewerLogin->json('data.token');

        $res = $this->withToken($viewerToken)->getJson('/api/students')->assertOk();
        $this->assertSame('017****5678', $res->json('data.0.mobile_number'));

        // Viewer cannot create students
        $this->withToken($viewerToken)->postJson('/api/students', [
            'full_name' => 'Blocked',
            'mobile_number' => '01812345678',
        ])->assertForbidden();
    }
}
