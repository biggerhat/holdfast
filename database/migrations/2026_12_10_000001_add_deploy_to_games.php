<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            /** Players choose where on the edge of the board they start. */
            $table->boolean('deploy_choice')->default(false);
            /** The deployment in progress: the order of choosing and the choices so far. */
            $table->json('deploy')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['deploy_choice', 'deploy']);
        });
    }
};
