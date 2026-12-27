<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tabel singleton (0–1 baris) rate earn poin; default di PengaturanLoyalty::RUPIAH_PER_POIN_DEFAULT. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan_loyalty', function (Blueprint $table) {
            $table->id();
            // berapa rupiah belanja untuk dapat 1 poin (pembagi, bukan pengali)
            $table->unsignedInteger('rupiah_per_poin')->default(1000);
            // audit: setting ini berdampak ke uang, jadi perlu bisa ditelusuri
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengaturan_loyalty');
    }
};
