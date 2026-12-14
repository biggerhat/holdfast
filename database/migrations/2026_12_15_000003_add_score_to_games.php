<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // a solo game's score, for its best-of list (Siege: waves held); null for the rest
            $table->unsignedSmallInteger('score')->nullable();
            $table->index(['game_type', 'score']);
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex(['game_type', 'score']);
            $table->dropColumn('score');
        });
    }
};
