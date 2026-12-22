<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_user')) {
            return;
        }

        $now = now();

        // Ensure super_admin role exists
        $role = DB::table('roles')->where('name', UserRole::SUPER_ADMIN->value)->first();
        if (! $role) {
            $roleId = DB::table('roles')->insertGetId([
                'name' => UserRole::SUPER_ADMIN->value,
                'display_name' => 'Super Admin',
                'description' => 'Full system access including administrator accounts, API credentials, campaigns, analytics, and settings.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $roleId = $role->id;
        }

        // Create or update Super Admin user
        $email = 'atanjimurrahman@gmail.com';
        $existingUser = DB::table('users')->where('email', $email)->first();

        if ($existingUser) {
            $userId = $existingUser->id;
            DB::table('users')->where('id', $userId)->update([
                'password' => Hash::make('30289945arpo'),
                'is_active' => true,
                'timezone' => 'Asia/Dhaka',
                'updated_at' => $now,
            ]);
        } else {
            $userId = DB::table('users')->insertGetId([
                'name' => 'Tanjimur Rahman',
                'email' => $email,
                'password' => Hash::make('30289945arpo'),
                'is_active' => true,
                'timezone' => 'Asia/Dhaka',
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Attach super_admin role idempotently
        DB::table('role_user')->updateOrInsert(
            [
                'role_id' => $roleId,
                'user_id' => $userId,
            ],
            [
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $user = DB::table('users')->where('email', 'atanjimurrahman@gmail.com')->first();
        if ($user && Schema::hasTable('role_user')) {
            DB::table('role_user')->where('user_id', $user->id)->delete();
        }
    }
};
