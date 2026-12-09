<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // the board a player fought with in a round, kept for other runs to fight
        Schema::create('gauntlet_ghosts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('seed');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('round');
            $table->unsignedSmallInteger('power');
            $table->json('units');
            $table->json('walls');
            $table->json('picks')->nullable();
            $table->timestamps();
            $table->unique(['game_id', 'round']);
            $table->index(['round', 'power']);
        });

        // how a finished run went, for the leaderboard
        Schema::create('gauntlet_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('rounds');
            $table->boolean('won');
            $table->unsignedSmallInteger('hp');
            $table->json('picks')->nullable();
            $table->timestamps();
            $table->index(['won', 'rounds', 'hp']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gauntlet_results');
        Schema::dropIfExists('gauntlet_ghosts');
    }
};
