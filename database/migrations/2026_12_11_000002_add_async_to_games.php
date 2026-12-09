<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            /** Hours each decision may take. 0 is a live game: people are at the table together. */
            $table->unsignedSmallInteger('turn_hours')->default(0);
            /** When whoever is up must have acted; after that the game plays on for them. */
            $table->timestamp('turn_deadline')->nullable();
            /** The seat the deadline belongs to, to tell when the match has moved on to someone else. */
            $table->unsignedTinyInteger('deadline_actor')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['turn_hours', 'turn_deadline', 'deadline_actor']);
        });
    }
};
