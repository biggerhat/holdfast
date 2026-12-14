<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            // the Holdfast puzzle this game plays (`resources/game/puzzles.json`); null for an ordinary match
            $table->string('puzzle', 40)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex(['puzzle']);
            $table->dropColumn('puzzle');
        });
    }
};
