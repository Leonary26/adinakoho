<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->text('youtube_live_url')->nullable();
            $table->text('youtube_replay_url')->nullable();
            $table->boolean('is_published')->default(true)->index();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['is_published']);
            $table->dropColumn(['youtube_live_url', 'youtube_replay_url', 'is_published']);
        });
    }
};
