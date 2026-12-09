<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            /** Elo-style rating, moved only by finished matches between signed-in people. */
            $table->unsignedSmallInteger('rating')->default(1000);
            $table->unsignedInteger('rated_games')->default(0);
            $table->unsignedInteger('rated_wins')->default(0);
        });
        Schema::table('games', function (Blueprint $table) {
            /** Set once the result has been counted, so a match is never rated twice. */
            $table->timestamp('rated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['rating', 'rated_games', 'rated_wins']);
        });
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('rated_at');
        });
    }
};
