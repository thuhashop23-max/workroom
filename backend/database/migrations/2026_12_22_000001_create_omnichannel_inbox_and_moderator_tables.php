<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'avatar_url')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('avatar_url')->nullable()->after('phone');
            });
        }

        if (! Schema::hasTable('social_accounts')) {
            Schema::create('social_accounts', function (Blueprint $table) {
                $table->id();
                $table->enum('platform', ['facebook_page', 'instagram_business', 'whatsapp_cloud', 'youtube_channel']);
                $table->string('account_id')->index(); // Page ID, IG ID, or Phone Number ID
                $table->string('name');
                $table->string('username')->nullable();
                $table->text('profile_picture_url')->nullable();
                $table->longText('access_token'); // Encrypted
                $table->longText('refresh_token')->nullable(); // Encrypted
                $table->timestamp('token_expires_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->enum('status', ['connected', 'disconnected', 'expired', 'error'])->default('connected');
                $table->json('permissions')->nullable();
                $table->boolean('webhook_verified')->default(false);
                $table->timestamp('last_synced_at')->nullable();
                $table->text('last_error')->nullable();
                $table->json('settings')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->unique(['platform', 'account_id']);
            });
        }

        if (! Schema::hasTable('social_account_assignments')) {
            Schema::create('social_account_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('social_account_id')->constrained('social_accounts')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->timestamps();

                $table->unique(['social_account_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('meta_webhook_events')) {
            Schema::create('meta_webhook_events', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 50)->index();
                $table->string('event_id')->nullable()->index();
                $table->string('event_type', 100)->index();
                $table->json('payload');
                $table->boolean('processed')->default(false)->index();
                $table->timestamp('processed_at')->nullable();
                $table->text('error')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('social_posts')) {
            Schema::create('social_posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('social_account_id')->constrained('social_accounts')->onDelete('cascade');
                $table->string('platform_post_id')->index();
                $table->text('message')->nullable();
                $table->text('media_url')->nullable();
                $table->text('permalink')->nullable();
                $table->boolean('is_auto_reply_enabled')->default(true);
                $table->string('reply_tone', 50)->default('friendly');
                $table->string('ai_model', 50)->nullable();
                $table->boolean('manual_approval_required')->default(false);
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->unique(['social_account_id', 'platform_post_id']);
            });
        }

        if (! Schema::hasTable('customers')) {
            Schema::create('customers', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->nullable();
                $table->string('phone')->nullable();
                $table->text('avatar_url')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['email', 'phone']);
            });
        }

        if (! Schema::hasTable('customer_channel_identities')) {
            Schema::create('customer_channel_identities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
                $table->foreignId('social_account_id')->constrained('social_accounts')->onDelete('cascade');
                $table->enum('platform', ['facebook_page', 'instagram_business', 'whatsapp_cloud', 'youtube_channel']);
                $table->string('platform_customer_id')->index();
                $table->string('profile_name')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->unique(['social_account_id', 'platform', 'platform_customer_id'], 'channel_identity_unique');
            });
        }

        if (! Schema::hasTable('conversations')) {
            Schema::create('conversations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('social_account_id')->constrained('social_accounts')->onDelete('cascade');
                $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
                $table->enum('platform', ['facebook_page', 'instagram_business', 'whatsapp_cloud', 'youtube_channel']);
                $table->string('channel_conversation_id')->nullable()->index();
                $table->enum('status', ['pending', 'active', 'resolved'])->default('pending');
                $table->enum('ai_mode', ['auto', 'suggestion_only', 'human_only'])->default('auto');
                $table->boolean('is_human_takeover')->default(false);
                $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('last_message_at')->nullable()->index();
                $table->integer('unread_count')->default(0);
                $table->enum('priority', ['normal', 'urgent'])->default('normal');
                $table->timestamps();

                $table->index(['status', 'assigned_to_user_id']);
            });
        }

        if (! Schema::hasTable('messages')) {
            Schema::create('messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('conversations')->onDelete('cascade');
                $table->foreignId('reply_to_message_id')->nullable()->constrained('messages')->nullOnDelete();
                $table->enum('sender_type', ['customer', 'moderator', 'ai', 'system']);
                $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('platform_message_id')->nullable()->index();
                $table->text('text')->nullable();
                $table->string('message_type', 50)->default('text');
                $table->json('payload')->nullable();
                $table->enum('delivery_status', ['pending', 'sent', 'delivered', 'read', 'failed'])->default('pending');
                $table->boolean('is_internal_note')->default(false);
                $table->timestamp('sent_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['conversation_id', 'created_at']);
                $table->index(['conversation_id', 'sent_at']);
            });
        }

        if (! Schema::hasTable('message_attachments')) {
            Schema::create('message_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('message_id')->constrained('messages')->onDelete('cascade');
                $table->text('file_url');
                $table->string('file_type', 50)->nullable();
                $table->string('file_name')->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('conversation_notes')) {
            Schema::create('conversation_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('conversations')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->text('note');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('conversation_tags')) {
            Schema::create('conversation_tags', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('conversations')->onDelete('cascade');
                $table->string('tag', 50)->index();
                $table->timestamps();

                $table->unique(['conversation_id', 'tag']);
            });
        }

        if (! Schema::hasTable('social_comments')) {
            Schema::create('social_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('social_post_id')->constrained('social_posts')->onDelete('cascade');
                $table->string('platform_comment_id')->index();
                $table->string('parent_comment_id')->nullable()->index();
                $table->string('customer_name')->nullable();
                $table->string('platform_user_id')->nullable()->index();
                $table->text('message');
                $table->string('intent', 50)->nullable();
                $table->string('sentiment', 20)->nullable();
                $table->enum('reply_status', ['unanswered', 'replied', 'ignored', 'requires_approval'])->default('unanswered');
                $table->text('reply_text')->nullable();
                $table->boolean('is_page_owned')->default(false);
                $table->timestamps();

                $table->unique(['social_post_id', 'platform_comment_id']);
            });
        }

        if (! Schema::hasTable('comment_replies')) {
            Schema::create('comment_replies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('social_comment_id')->constrained('social_comments')->onDelete('cascade');
                $table->text('reply_text');
                $table->enum('sender_type', ['ai', 'moderator'])->default('ai');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('platform_reply_id')->nullable()->index();
                $table->enum('status', ['draft', 'approved', 'published', 'failed'])->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('saved_messages')) {
            Schema::create('saved_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title')->index();
                $table->text('content');
                $table->string('image_url', 500)->nullable();
                $table->string('shortcut', 50)->nullable()->index();
                $table->string('category', 50)->default('general')->index();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('usage_count')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('title');
                $table->text('message');
                $table->string('type', 50)->default('info');
                $table->boolean('is_read')->default(false);
                $table->string('link')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'is_read']);
            });
        }

        if (! Schema::hasTable('ai_settings')) {
            Schema::create('ai_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->longText('value')->nullable();
                $table->string('description')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_suggestions')) {
            Schema::create('ai_suggestions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('conversations')->onDelete('cascade');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('suggested_text');
                $table->string('intent', 50)->nullable();
                $table->decimal('confidence', 5, 2)->nullable();
                $table->string('tone', 50)->default('friendly');
                $table->boolean('is_applied')->default(false);
                $table->text('edited_text')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('integration_errors')) {
            Schema::create('integration_errors', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 50)->index();
                $table->string('endpoint')->nullable();
                $table->text('error_message');
                $table->json('request_payload')->nullable();
                $table->json('response_payload')->nullable();
                $table->boolean('resolved')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_errors');
        Schema::dropIfExists('ai_suggestions');
        Schema::dropIfExists('ai_settings');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('saved_messages');
        Schema::dropIfExists('comment_replies');
        Schema::dropIfExists('social_comments');
        Schema::dropIfExists('conversation_tags');
        Schema::dropIfExists('conversation_notes');
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('customer_channel_identities');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('meta_webhook_events');
        Schema::dropIfExists('social_account_assignments');
        Schema::dropIfExists('social_accounts');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'avatar_url')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('avatar_url');
            });
        }
    }
};
