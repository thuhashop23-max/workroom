<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 150);
            $table->string('mobile_number', 20)->unique();
            $table->string('alt_mobile_number', 20)->nullable();
            $table->string('email', 150)->nullable()->index();
            $table->string('university', 150)->nullable()->index();
            $table->string('department', 120)->nullable()->index();
            $table->string('batch', 60)->nullable()->index();
            $table->string('student_code', 60)->nullable()->index();
            $table->string('interested_course', 150)->nullable()->index();
            $table->string('district', 80)->nullable();
            $table->string('lead_source', 100)->nullable()->index();
            $table->string('consent_status', 30)->default('unknown')->index();
            $table->string('consent_source', 120)->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->json('tags')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->index(['consent_status', 'archived_at']);
            $table->index('full_name');
        });

        Schema::create('student_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->text('description')->nullable();
            $table->string('color', 20)->default('#6366F1');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('student_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_group_id')->constrained('student_groups')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_group_id', 'student_id'], 'uq_group_student');
            $table->index('student_id');
        });

        Schema::create('student_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 30);
            $table->string('source', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index(['student_id', 'recorded_at']);
        });

        Schema::create('suppression_list', function (Blueprint $table) {
            $table->id();
            $table->string('phone_number', 20)->unique();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('reason', 255);
            $table->string('source', 80)->default('manual');
            $table->string('scope', 30)->default('global');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('suppressed_at');
            $table->timestamps();

            $table->index(['scope', 'suppressed_at']);
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch_uuid')->unique();
            $table->string('original_filename', 255);
            $table->string('stored_path', 500);
            $table->string('status', 30)->default('previewed')->index();
            $table->string('duplicate_strategy', 40)->default('skip');
            $table->boolean('mark_consent_verified')->default(false);
            $table->string('consent_source', 120)->nullable();
            $table->foreignId('target_group_id')->nullable()->constrained('student_groups')->nullOnDelete();
            $table->json('column_mapping')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('existing_contacts')->default(0);
            $table->unsignedInteger('missing_consent_rows')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->string('error_report_path', 500)->nullable();
            $table->text('failure_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('suppression_list');
        Schema::dropIfExists('student_consents');
        Schema::dropIfExists('student_group_members');
        Schema::dropIfExists('student_groups');
        Schema::dropIfExists('students');
    }
};
