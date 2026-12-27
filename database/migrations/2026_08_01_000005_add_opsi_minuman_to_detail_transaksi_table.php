<?php

use App\Support\OpsiMinuman;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Level sugar & ice per item; aturan ketersediaan ada di {@see OpsiMinuman}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('detail_transaksi', function (Blueprint $table) {
            $table->string('level_sugar')->nullable()->after('is_reward'); // normal|less|no|extra
            $table->string('level_ice')->nullable()->after('level_sugar');
        });
    }

    public function down(): void
    {
        Schema::table('detail_transaksi', function (Blueprint $table) {
            $table->dropColumn(['level_sugar', 'level_ice']);
        });
    }
};
