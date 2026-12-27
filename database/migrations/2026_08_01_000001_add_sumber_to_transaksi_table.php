<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tambahkan kolom channel (`kasir` | `self_order`) di level transaksi untuk filter langsung. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaksi', function (Blueprint $table) {
            $table->string('sumber')->default('kasir')->after('user_id'); // 'kasir' | 'self_order'
        });

        // Backfill dari item pertama; transaksi kosong jatuh ke 'kasir'.
        DB::statement(<<<'SQL'
            UPDATE transaksi
            SET sumber = COALESCE((
                SELECT d.sumber
                FROM detail_transaksi d
                WHERE d.transaksi_id = transaksi.id
                ORDER BY d.id
                LIMIT 1
            ), 'kasir')
        SQL);
    }

    public function down(): void
    {
        Schema::table('transaksi', function (Blueprint $table) {
            $table->dropColumn('sumber');
        });
    }
};
