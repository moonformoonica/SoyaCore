<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pisahkan kasir pembuat (`user_id`) dan kasir penyelesai pembayaran (`dibayar_oleh`). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaksi', function (Blueprint $table) {
            $table->foreignId('dibayar_oleh')->nullable()->after('user_id')->constrained('users');
        });

        // Backfill transaksi lunas lama dari `user_id`.
        DB::table('transaksi')
            ->where('status', 'lunas')
            ->whereNotNull('user_id')
            ->update(['dibayar_oleh' => DB::raw('user_id')]);
    }

    public function down(): void
    {
        Schema::table('transaksi', function (Blueprint $table) {
            $table->dropForeign(['dibayar_oleh']);
            $table->dropColumn('dibayar_oleh');
        });
    }
};
