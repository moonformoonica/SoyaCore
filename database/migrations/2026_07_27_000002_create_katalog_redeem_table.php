<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Override biaya poin dan status aktif reward bawaan LoyaltyRedemptionCatalog. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('katalog_redeem', function (Blueprint $table) {
            $table->id();
            // salah satu kunci LoyaltyRedemptionCatalog::defaults()
            $table->string('kode')->unique();
            $table->unsignedInteger('poin');
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('katalog_redeem');
    }
};
