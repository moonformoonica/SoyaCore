<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Konversi model loyalty dari stempel ke saldo poin; drop `total_gratis`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty', function (Blueprint $table) {
            $table->renameColumn('stempel', 'poin');
            $table->dropColumn('total_gratis');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty', function (Blueprint $table) {
            $table->renameColumn('poin', 'stempel');
            $table->unsignedInteger('total_gratis')->default(0);
        });
    }
};
