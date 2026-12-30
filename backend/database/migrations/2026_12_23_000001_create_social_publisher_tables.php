<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('youtube_accounts')) {
            Schema::create('youtube_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('channel_id', 100)->unique();
                $table->string('channel_title', 255);
                $table->text('thumbnail_url')->nullable();
                $table->longText('client_id'); // Encrypted
                $table->longText('client_secret'); // Encrypted
                $table->longText('refresh_token'); // Encrypted
                $table->longText('access_token')->nullable(); // Encrypted
                $table->timestamp('token_expires_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('last_error')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('published_posts')) {
            Schema::create('published_posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title', 255)->nullable();
                $table->longText('caption')->nullable();
                $table->text('hashtags')->nullable();
                $table->enum('media_type', ['text', 'image', 'video'])->default('text');
                $table->text('media_url')->nullable();
                $table->text('media_path')->nullable();
                $table->string('youtube_visibility', 20)->default('public');
                $table->boolean('youtube_is_short')->default(false);
                $table->json('targets')->nullable();
                $table->enum('status', ['draft', 'scheduled', 'publishing', 'published', 'partial', 'failed'])->default('draft')->index();
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('published_post_targets')) {
            Schema::create('published_post_targets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('published_post_id')->constrained('published_posts')->onDelete('cascade');
                $table->enum('platform', ['facebook_page', 'instagram_business', 'youtube', 'telegram']);
                $table->unsignedBigInteger('social_account_id')->nullable()->index();
                $table->string('account_name', 255);
                $table->enum('status', ['pending', 'publishing', 'published', 'failed', 'skipped'])->default('pending')->index();
                $table->string('platform_post_id', 255)->nullable();
                $table->text('permalink')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('published_post_targets');
        Schema::dropIfExists('published_posts');
        Schema::dropIfExists('youtube_accounts');
    }
};
