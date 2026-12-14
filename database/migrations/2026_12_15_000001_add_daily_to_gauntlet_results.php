<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gauntlet_results', function (Blueprint $table) {
            // the day of the daily run this result is from (`Daily`); null for an ordinary run
            $table->date('daily')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('gauntlet_results', function (Blueprint $table) {
            $table->dropIndex(['daily']);
            $table->dropColumn('daily');
        });
    }
};
