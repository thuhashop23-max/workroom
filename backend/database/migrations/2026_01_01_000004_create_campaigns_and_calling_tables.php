<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('language', 10)->default('bn')->index();
            $table->string('campaign_type', 50)->default('course_promotion')->index();
            $table->text('script_body');
            $table->text('confirm_message')->nullable();
            $table->text('cancel_message')->nullable();
            $table->string('custom_audio_url', 500)->nullable();
            $table->json('detected_variables')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 180);
            $table->string('type', 50)->default('course_promotion')->index();
            $table->text('description')->nullable();
            $table->string('execution_mode', 15)->default('mock')->index();
            $table->string('calling_mode', 20)->default('ivr');
            $table->string('language', 10)->default('bn');
            $table->foreignId('voice_template_id')->nullable()->constrained('voice_templates')->nullOnDelete();
            $table->text('voice_script');
            $table->text('confirm_message')->nullable();
            $table->text('cancel_message')->nullable();
            $table->string('custom_audio_url', 500)->nullable();
            $table->string('key_1_label', 80)->default('Confirm Interest');
            $table->string('key_2_label', 80)->default('Not Interested / Cancel');
            $table->unsignedTinyInteger('play_count')->default(1);
            $table->unsignedTinyInteger('ivr_timeout')->default(10);
            $table->json('audience_config')->nullable();
            $table->json('script_context')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->string('calling_window_start', 5)->default('09:00');
            $table->string('calling_window_end', 5)->default('21:00');
            $table->boolean('retry_enabled')->default(false);
            $table->unsignedTinyInteger('max_attempts')->default(1);
            $table->unsignedInteger('retry_delay_minutes')->default(30);
            $table->json('retry_outcomes')->nullable();
            $table->unsignedInteger('calls_per_minute')->default(10);
            $table->unsignedInteger('concurrent_call_limit')->default(1);
            $table->unsignedInteger('max_recipients')->nullable();
            $table->decimal('estimated_cost', 12, 4)->nullable();
            $table->decimal('actual_cost', 12, 4)->nullable();
            $table->decimal('budget_limit', 12, 4)->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->unsignedInteger('total_targeted_count')->default(0);
            $table->unsignedInteger('eligible_recipients_count')->default(0);
            $table->unsignedInteger('excluded_recipients_count')->default(0);
            $table->timestamp('snapshot_taken_at')->nullable();
            $table->timestamp('launched_at')->nullable()->index();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->text('status_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
            $table->index(['execution_mode', 'status']);
        });

        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('student_name_snapshot', 150);
            $table->string('normalized_phone', 20);
            $table->json('student_meta_snapshot')->nullable();
            $table->text('resolved_script');
            $table->string('status', 35)->default('pending')->index();
            $table->string('final_outcome', 35)->nullable()->index();
            $table->string('dtmf_digit', 10)->nullable();
            $table->unsignedTinyInteger('attempts_count')->default(0);
            $table->timestamp('next_retry_at')->nullable()->index();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->boolean('is_excluded')->default(false);
            $table->string('exclusion_reason', 150)->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'normalized_phone'], 'uq_campaign_recipient_phone');
            $table->index(['campaign_id', 'status']);
            $table->index(['campaign_id', 'final_outcome']);
            $table->index('normalized_phone');
        });

        Schema::create('call_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('attempt_uuid')->unique();
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('campaign_recipient_id')->nullable()->constrained('campaign_recipients')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->unsignedTinyInteger('attempt_number')->default(1);
            $table->boolean('is_test_call')->default(false)->index();
            $table->string('execution_mode', 15)->default('mock')->index();
            $table->string('phone_number', 20)->index();
            $table->string('callback_token_hash', 64);
            $table->string('provider_call_id', 120)->nullable()->index();
            $table->string('status', 35)->default('queued')->index();
            $table->string('normalized_outcome', 35)->nullable()->index();
            $table->string('dtmf_digit', 10)->nullable();
            $table->json('request_payload_redacted')->nullable();
            $table->json('provider_response_redacted')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('error_message')->nullable();
            $table->boolean('reconciliation_required')->default(false)->index();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('callback_received_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedInteger('billable_seconds')->nullable();
            $table->decimal('estimated_cost', 10, 4)->nullable();
            $table->decimal('actual_cost', 10, 4)->nullable();
            $table->timestamp('cdr_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_recipient_id', 'attempt_number'], 'uq_recipient_attempt_num');
            $table->index(['campaign_id', 'status']);
            $table->index(['execution_mode', 'started_at']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_attempt_id')->nullable()->constrained('call_attempts')->nullOnDelete();
            $table->string('attempt_uuid_received', 64)->nullable()->index();
            $table->string('http_method', 10);
            $table->string('source_ip', 45)->nullable();
            $table->json('payload_redacted')->nullable();
            $table->string('raw_status', 80)->nullable();
            $table->string('raw_digit', 20)->nullable();
            $table->string('mapped_outcome', 35)->nullable();
            $table->string('processing_status', 35)->default('received')->index();
            $table->string('validation_error', 255)->nullable();
            $table->boolean('is_duplicate')->default(false)->index();
            $table->timestamp('received_at')->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('call_attempts');
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('voice_templates');
    }
};
