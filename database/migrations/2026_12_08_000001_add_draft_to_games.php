<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            /** standard: everyone picks their own loadout. draft: take turns picking, no duplicates. */
            $table->string('mode', 12)->default('standard');
            /** The draft in progress (see App\Game\Draft\Draft); null otherwise. */
            $table->json('draft')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['mode', 'draft']);
        });
    }
};
