<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Metrik tambahan snapshot RFM (`frequency_skor` = 0.6 × frequency + 0.4 × total_pcs_dibeli). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_rfm', function (Blueprint $table) {
            $table->unsignedInteger('total_pcs_dibeli')->default(0)->after('frequency');
            $table->unsignedInteger('total_poin_loyalty')->default(0)->after('monetary');
            $table->decimal('frequency_skor', 6, 1)->default(0)->after('total_poin_loyalty');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_rfm', function (Blueprint $table) {
            $table->dropColumn(['total_pcs_dibeli', 'total_poin_loyalty', 'frequency_skor']);
        });
    }
};
