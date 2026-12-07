<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seats', function (Blueprint $table) {
            $table->boolean('is_bot')->default(false);
            /** How a bot plays: expand, rush or hold. Null for people. */
            $table->string('bot_style', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seats', function (Blueprint $table) {
            $table->dropColumn(['is_bot', 'bot_style']);
        });
    }
};
