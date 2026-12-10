<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gauntlet_ghosts', function (Blueprint $table) {
            // how many runs met this board, and how many of those it beat
            $table->unsignedInteger('fights')->default(0);
            $table->unsignedInteger('wins')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('gauntlet_ghosts', function (Blueprint $table) {
            $table->dropColumn(['fights', 'wins']);
        });
    }
};
