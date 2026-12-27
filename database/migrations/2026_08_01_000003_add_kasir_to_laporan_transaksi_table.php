<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Snapshot kasir pada `laporan_transaksi` (nullable untuk impor CSV historis; wajib untuk `TRX-`). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_transaksi', function (Blueprint $table) {
            $table->foreignId('kasir_user_id')->nullable()->after('poin_loyalty')->constrained('users')->nullOnDelete();
            $table->string('kasir_nama')->nullable()->after('kasir_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('laporan_transaksi', function (Blueprint $table) {
            $table->dropForeign(['kasir_user_id']);
            $table->dropColumn(['kasir_user_id', 'kasir_nama']);
        });
    }
};
