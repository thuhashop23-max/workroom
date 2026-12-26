<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('telegram_channels')) {
            Schema::create('telegram_channels', function (Blueprint $table) {
                $table->id();
                $table->string('chat_id', 120)->unique(); // @channelusername or -100xxxxxxxxxx
                $table->string('title', 255);
                $table->string('bot_username', 120)->nullable();
                $table->longText('bot_token'); // Encrypted
                $table->boolean('is_active')->default(true);
                $table->text('last_error')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('published_post_targets') && DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `published_post_targets` MODIFY `platform` ENUM('facebook_page', 'instagram_business', 'youtube', 'telegram') NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_channels');

        if (Schema::hasTable('published_post_targets') && DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `published_post_targets` MODIFY `platform` ENUM('facebook_page', 'instagram_business', 'youtube') NOT NULL");
        }
    }
};
