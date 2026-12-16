<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The scheduler, /health and the lists on the start pages all look games up by status. */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->index(['status', 'turn_deadline']);
            $table->index(['game_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex(['status', 'turn_deadline']);
            $table->dropIndex(['game_type', 'status']);
        });
    }
};
