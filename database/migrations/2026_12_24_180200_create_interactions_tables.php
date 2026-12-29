<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('nickname', 40);
            $table->string('body', 1000);
            $table->string('visitor_hash', 64)->index();
            $table->boolean('approved')->default(true)->index();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['event_id', 'created_at']);
        });

        Schema::create('reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('visitor_hash', 64);
            $table->string('type', 16);
            $table->timestamps();
            $table->unique(['event_id', 'visitor_hash', 'type']);
            $table->index(['event_id', 'type']);
        });

        Schema::create('event_view_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('visitor_hash', 64);
            $table->timestamp('last_seen_at')->index();
            $table->timestamps();
            $table->unique(['event_id', 'visitor_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_view_sessions');
        Schema::dropIfExists('reactions');
        Schema::dropIfExists('comments');
    }
};
