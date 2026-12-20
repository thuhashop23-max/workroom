<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('password');
            $table->string('timezone', 64)->default('Asia/Dhaka')->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('timezone');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->timestamp('archived_at')->nullable()->after('remember_token');
            $table->index(['is_active', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'archived_at']);
            $table->dropColumn(['phone', 'is_active', 'timezone', 'last_login_at', 'last_login_ip', 'archived_at']);
        });
    }
};
