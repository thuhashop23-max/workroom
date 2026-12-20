<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('campaign_recipient_id')->nullable()->constrained('campaign_recipients')->nullOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 35)->default('new_lead')->index();
            $table->string('priority', 20)->default('normal');
            $table->timestamp('next_follow_up_at')->nullable()->index();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->text('summary')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'student_id'], 'uq_followup_campaign_student');
            $table->index(['assigned_to', 'status']);
        });

        Schema::create('follow_up_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follow_up_task_id')->constrained('follow_up_tasks')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note');
            $table->string('outcome_tag', 50)->nullable();
            $table->timestamps();

            $table->index(['follow_up_task_id', 'created_at']);
        });

        Schema::create('integration_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->unique()->default('epbx');
            $table->string('mode', 15)->default('mock');
            $table->string('base_url', 255)->default('https://epbx.bd/api/v1');
            $table->text('api_token_encrypted')->nullable();
            $table->string('api_token_last4', 10)->nullable();
            $table->string('caller_id', 40)->nullable();
            $table->string('webhook_base_url', 255)->nullable();
            $table->unsignedInteger('calls_per_minute')->default(10);
            $table->unsignedInteger('max_concurrent_calls')->default(1);
            $table->decimal('balance_warning_threshold', 12, 2)->default(100.00);
            $table->decimal('estimated_rate_per_minute', 10, 4)->nullable();
            $table->boolean('retry_enabled_default')->default(false);
            $table->unsignedTinyInteger('retry_max_attempts_default')->default(2);
            $table->unsignedInteger('retry_delay_minutes_default')->default(30);
            $table->string('last_connection_status', 30)->nullable();
            $table->timestamp('last_connection_tested_at')->nullable();
            $table->text('last_connection_error')->nullable();
            $table->timestamp('last_webhook_received_at')->nullable();
            $table->timestamp('live_test_call_verified_at')->nullable();
            $table->string('live_test_call_phone', 20)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('group', 50)->default('general')->index();
            $table->text('value')->nullable();
            $table->string('type', 20)->default('string');
            $table->string('description', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100)->index();
            $table->string('subject_type', 120)->nullable()->index();
            $table->unsignedBigInteger('subject_id')->nullable()->index();
            $table->string('description', 500);
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('balance_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->default('epbx');
            $table->string('mode', 15)->default('mock')->index();
            $table->decimal('global_balance', 12, 4)->nullable();
            $table->decimal('ip_balance', 12, 4)->nullable();
            $table->string('currency', 15)->default('BDT');
            $table->string('status', 20)->default('ok');
            $table->text('error_message')->nullable();
            $table->json('raw_summary')->nullable();
            $table->timestamp('fetched_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('balance_snapshots');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('integration_settings');
        Schema::dropIfExists('follow_up_notes');
        Schema::dropIfExists('follow_up_tasks');
    }
};
