<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('status', 16)->default('lobby'); // lobby | active | finished
            $table->unsignedTinyInteger('max_players')->default(2);
            $table->json('rules')->nullable();
            $table->json('state')->nullable();
            /** Bumped on every change; clients compare it to know they are stale. */
            $table->unsignedInteger('version')->default(0);
            $table->unsignedTinyInteger('winner_seat')->nullable();
            $table->timestamps();
        });

        Schema::create('seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            /** Also the player id inside the engine. Seat 1 is the host. */
            $table->unsignedTinyInteger('number');
            $table->string('name', 40);
            /** The secret that proves you hold this seat: carried in a cookie, or in the rejoin link. */
            $table->string('token', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('champion', 64);
            $table->string('coach', 64);
            $table->string('sponsor', 64);
            $table->timestamps();

            $table->unique(['game_id', 'number']);
        });

        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('type', 48);
            $table->json('data');
            $table->timestamp('created_at')->nullable();

            $table->index(['game_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_events');
        Schema::dropIfExists('seats');
        Schema::dropIfExists('games');
    }
};
