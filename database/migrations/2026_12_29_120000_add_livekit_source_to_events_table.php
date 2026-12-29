<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('stream_source', 20)->default('youtube')->after('status');
            $table->string('livekit_room_name', 120)->nullable()->unique()->after('stream_source');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropUnique(['livekit_room_name']);
            $table->dropColumn(['stream_source', 'livekit_room_name']);
        });
    }
};
