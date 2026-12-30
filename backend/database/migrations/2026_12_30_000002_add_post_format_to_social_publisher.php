<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('published_posts') && ! Schema::hasColumn('published_posts', 'post_format')) {
            Schema::table('published_posts', function (Blueprint $table) {
                $table->string('post_format', 20)->default('post')->after('media_type');
            });
        }

        if (Schema::hasTable('published_post_targets') && ! Schema::hasColumn('published_post_targets', 'post_format')) {
            Schema::table('published_post_targets', function (Blueprint $table) {
                $table->string('post_format', 20)->nullable()->after('platform');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('published_post_targets') && Schema::hasColumn('published_post_targets', 'post_format')) {
            Schema::table('published_post_targets', function (Blueprint $table) {
                $table->dropColumn('post_format');
            });
        }

        if (Schema::hasTable('published_posts') && Schema::hasColumn('published_posts', 'post_format')) {
            Schema::table('published_posts', function (Blueprint $table) {
                $table->dropColumn('post_format');
            });
        }
    }
};
