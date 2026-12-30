<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('social_accounts') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `social_accounts` MODIFY `platform` ENUM('facebook_page', 'instagram_business', 'whatsapp_cloud', 'youtube_channel') NOT NULL");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('social_accounts') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::table('social_accounts')->where('platform', 'youtube_channel')->delete();
            DB::statement("ALTER TABLE `social_accounts` MODIFY `platform` ENUM('facebook_page', 'instagram_business', 'whatsapp_cloud') NOT NULL");
        }
    }
};
