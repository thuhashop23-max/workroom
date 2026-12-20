<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds development-only accounts strictly in local and testing environments.
 * Production deployments must use `php artisan nexcall:create-admin`.
 */
class DevelopmentAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Skipping DevelopmentAdminSeeder outside local/testing environments.');

            return;
        }

        $devUsers = [
            [
                'name' => 'NovoNex Super Admin',
                'email' => 'admin@novonex.local',
                'phone' => '01711000001',
                'password' => 'NexCall@Dev2026!',
                'role' => UserRole::SUPER_ADMIN->value,
            ],
            [
                'name' => 'Campaign Manager',
                'email' => 'manager@novonex.local',
                'phone' => '01711000002',
                'password' => 'NexCall@Dev2026!',
                'role' => UserRole::CAMPAIGN_MANAGER->value,
            ],
            [
                'name' => 'Follow-up Agent',
                'email' => 'agent@novonex.local',
                'phone' => '01711000003',
                'password' => 'NexCall@Dev2026!',
                'role' => UserRole::FOLLOW_UP_AGENT->value,
            ],
            [
                'name' => 'Analytics Viewer',
                'email' => 'viewer@novonex.local',
                'phone' => '01711000004',
                'password' => 'NexCall@Dev2026!',
                'role' => UserRole::VIEWER->value,
            ],
        ];

        foreach ($devUsers as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'password' => Hash::make($data['password']),
                    'is_active' => true,
                    'timezone' => 'Asia/Dhaka',
                ]
            );

            $role = Role::query()->where('name', $data['role'])->first();
            if ($role) {
                $user->roles()->sync([$role->id]);
            }
        }
    }
}
