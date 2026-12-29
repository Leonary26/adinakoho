<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('media_path')->nullable()->unique();
            $table->string('recording_path')->nullable();
            $table->timestamp('recording_started_at')->nullable();
            $table->unsignedInteger('recording_duration_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropUnique(['media_path']);
            $table->dropColumn(['media_path', 'recording_path', 'recording_started_at', 'recording_duration_seconds']);
        });
    }
};
