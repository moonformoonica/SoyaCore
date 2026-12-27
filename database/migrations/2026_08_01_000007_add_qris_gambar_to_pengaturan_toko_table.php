<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Path relatif gambar QRIS statis merchant pada disk `public`. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_toko', function (Blueprint $table) {
            $table->string('qris_gambar')->nullable()->after('jam_tutup');
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_toko', function (Blueprint $table) {
            $table->dropColumn('qris_gambar');
        });
    }
};
