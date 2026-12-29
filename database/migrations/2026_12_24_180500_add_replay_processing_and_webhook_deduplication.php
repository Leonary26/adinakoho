<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('replay_status', 24)->default('none')->index();
            $table->string('replay_error', 500)->nullable();
        });

        Schema::create('cloudflare_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->char('payload_hash', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cloudflare_webhook_events');
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['replay_status']);
            $table->dropColumn(['replay_status', 'replay_error']);
        });
    }
};
