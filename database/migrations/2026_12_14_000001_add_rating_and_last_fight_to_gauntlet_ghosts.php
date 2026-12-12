<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gauntlet_ghosts', function (Blueprint $table) {
            // how well its player has been doing when the board was kept (average rounds reached over their last runs), to match like with like
            $table->smallInteger('rating')->nullable();
            // the latest fight someone had against this board, compressed, for its owner to watch
            $table->longText('last_fight')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gauntlet_ghosts', function (Blueprint $table) {
            $table->dropColumn(['rating', 'last_fight']);
        });
    }
};
