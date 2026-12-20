<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdminCommand extends Command
{
    protected $signature = 'nexcall:create-admin
                            {--name= : Full name of the Super Admin}
                            {--email= : Email address}
                            {--password= : Strong password (min 10 chars)}';

    protected $description = 'Create or update a Super Admin account securely (for initial setup or production provisioning)';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Admin full name', 'NovoNex Super Admin');
        $email = $this->option('email') ?: $this->ask('Admin email address');
        $password = $this->option('password') ?: $this->secret('Admin password (min 10 characters)');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        if (! is_string($password) || strlen($password) < 10) {
            $this->error('Password must be at least 10 characters.');

            return self::FAILURE;
        }

        $role = Role::query()->where('name', UserRole::SUPER_ADMIN->value)->first();
        if (! $role) {
            $this->error('Roles are not seeded yet. Run: php artisan db:seed --class=RolesAndPermissionsSeeder');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => strtolower(trim($email))],
            [
                'name' => trim($name),
                'password' => Hash::make($password),
                'is_active' => true,
                'timezone' => config('nexcall.timezone', 'Asia/Dhaka'),
            ]
        );

        $user->roles()->sync([$role->id]);

        $this->info("Super Admin account provisioned: {$user->email}");

        return self::SUCCESS;
    }
}
