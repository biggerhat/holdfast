<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gauntlet_results', function (Blueprint $table) {
            // the table the run was played against (`Rules::DIFFICULTIES`); null for runs from before there was a choice
            $table->string('difficulty', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gauntlet_results', function (Blueprint $table) {
            $table->dropColumn('difficulty');
        });
    }
};
