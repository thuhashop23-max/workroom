<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('content_profiles')) {
            Schema::create('content_profiles', function (Blueprint $table) {
                $table->id();
                $table->string('name', 180);
                $table->string('niche', 255);
                $table->string('target_audience', 255)->nullable();
                $table->string('language', 30)->default('bangla'); // bangla | banglish | english
                $table->string('tone', 120)->default('friendly, helpful, engaging');
                $table->json('post_types')->nullable();
                $table->longText('custom_instructions')->nullable();
                $table->text('default_hashtags')->nullable();
                $table->text('image_style_guide')->nullable();
                $table->json('default_targets')->nullable(); // [{platform, id, name}]
                $table->unsignedTinyInteger('daily_post_count')->default(2);
                $table->string('schedule_time', 10)->default('09:00');
                $table->boolean('auto_generate_enabled')->default(true);
                $table->timestamp('last_generated_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('content_references')) {
            Schema::create('content_references', function (Blueprint $table) {
                $table->id();
                $table->foreignId('content_profile_id')->nullable()->constrained('content_profiles')->onDelete('cascade');
                $table->string('type', 40)->default('youtube_channel'); // youtube_channel | facebook_page | telegram_channel | website_rss | manual_notes
                $table->string('title', 200);
                $table->string('url_or_handle', 500)->nullable();
                $table->string('resolved_id', 255)->nullable();
                $table->longText('sample_notes')->nullable();
                $table->json('cached_items')->nullable();
                $table->timestamp('last_fetched_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_post_suggestions')) {
            Schema::create('ai_post_suggestions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('content_profile_id')->constrained('content_profiles')->onDelete('cascade');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->date('suggested_for_date')->index();
                $table->string('topic_title', 255);
                $table->string('post_type', 80)->nullable();
                $table->string('inspiration_source', 255)->nullable();
                $table->longText('caption');
                $table->text('hashtags')->nullable();
                $table->longText('image_prompt');
                $table->string('image_aspect_ratio', 20)->default('4:5');
                $table->text('image_path')->nullable();
                $table->text('image_url')->nullable();
                $table->string('image_source', 30)->nullable(); // uploaded | ai_generated
                $table->json('selected_targets')->nullable();
                $table->string('status', 30)->default('pending')->index(); // pending | ready | published | dismissed
                $table->foreignId('published_post_id')->nullable()->constrained('published_posts')->nullOnDelete();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_post_suggestions');
        Schema::dropIfExists('content_references');
        Schema::dropIfExists('content_profiles');
    }
};
