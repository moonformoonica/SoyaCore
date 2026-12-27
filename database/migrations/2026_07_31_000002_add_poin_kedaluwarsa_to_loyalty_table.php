<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kolom kedaluwarsa poin (+12 bulan dari transaksi terakhir; null = saldo lama tidak kedaluwarsa). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty', function (Blueprint $table) {
            $table->timestamp('poin_kedaluwarsa_pada')->nullable()->after('poin');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty', function (Blueprint $table) {
            $table->dropColumn('poin_kedaluwarsa_pada');
        });
    }
};
