<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaksi', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_transaksi_status_created');
            $table->index('waktu_lunas', 'idx_transaksi_waktu_lunas');
            $table->index('user_id', 'idx_transaksi_user');
            $table->index('dibayar_oleh', 'idx_transaksi_dibayar_oleh');
        });

        Schema::table('detail_transaksi', function (Blueprint $table) {
            $table->index('transaksi_id', 'idx_detail_transaksi_id');
        });

        Schema::table('pembatalan', function (Blueprint $table) {
            $table->index('transaksi_id', 'idx_pembatalan_transaksi_id');
            $table->index('user_id', 'idx_pembatalan_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('pembatalan', function (Blueprint $table) {
            $table->dropIndex('idx_pembatalan_transaksi_id');
            $table->dropIndex('idx_pembatalan_user_id');
        });

        Schema::table('detail_transaksi', function (Blueprint $table) {
            $table->dropIndex('idx_detail_transaksi_id');
        });

        Schema::table('transaksi', function (Blueprint $table) {
            $table->dropIndex('idx_transaksi_status_created');
            $table->dropIndex('idx_transaksi_waktu_lunas');
            $table->dropIndex('idx_transaksi_user');
            $table->dropIndex('idx_transaksi_dibayar_oleh');
        });
    }
};
