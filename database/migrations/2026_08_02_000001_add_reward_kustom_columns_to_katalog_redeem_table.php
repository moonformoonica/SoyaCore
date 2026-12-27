<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kolom reward kustom (`is_custom = true`); baris bawaan tetap pakai nullable override. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('katalog_redeem', function (Blueprint $table) {
            $table->boolean('is_custom')->default(false)->after('kode');
            $table->string('label')->nullable()->after('is_custom');
            $table->string('tipe')->nullable()->after('label'); // 'diskon' | 'gratis_menu'
            $table->unsignedTinyInteger('persen')->nullable()->after('tipe');
            $table->string('kategori')->nullable()->after('persen');
            $table->string('menu')->nullable()->after('kategori');
            $table->json('ukuran')->nullable()->after('menu');
        });
    }

    public function down(): void
    {
        Schema::table('katalog_redeem', function (Blueprint $table) {
            $table->dropColumn(['is_custom', 'label', 'tipe', 'persen', 'kategori', 'menu', 'ukuran']);
        });
    }
};
