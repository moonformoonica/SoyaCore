<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumen pembatalan/koreksi pesanan (bukan refund).
 * `transaksi.status` juga menerima `batal_sebagian` tanpa perubahan skema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembatalan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaksi_id')->constrained('transaksi');
            $table->foreignId('user_id')->constrained('users'); // akun pemroses pembatalan
            $table->string('alasan');
            $table->unsignedInteger('nilai_dibatalkan')->default(0);
            $table->unsignedInteger('poin_ditarik')->default(0);
            $table->unsignedInteger('poin_dikembalikan')->default(0);
            $table->timestamps();
        });

        Schema::create('pembatalan_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pembatalan_id')->constrained('pembatalan')->cascadeOnDelete();
            $table->foreignId('detail_transaksi_id')->constrained('detail_transaksi');
            $table->unsignedInteger('qty');
            $table->unsignedInteger('nilai_dibatalkan')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pembatalan_item');
        Schema::dropIfExists('pembatalan');
    }
};
