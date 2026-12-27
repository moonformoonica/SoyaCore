<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Override `maks_potongan` & `min_subtotal`; null mengikuti LoyaltyRedemptionCatalog::defaults(). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('katalog_redeem', function (Blueprint $table) {
            $table->unsignedInteger('maks_potongan')->nullable()->after('poin');
            $table->unsignedInteger('min_subtotal')->nullable()->after('maks_potongan');
        });
    }

    public function down(): void
    {
        Schema::table('katalog_redeem', function (Blueprint $table) {
            $table->dropColumn(['maks_potongan', 'min_subtotal']);
        });
    }
};
