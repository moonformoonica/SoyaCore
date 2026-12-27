<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Normalisasi `laporan_transaksi.platform` (`cash`/`qris` -> `Tunai`/`QRIS`).
 * Mapping ditulis lokal agar migrasi historis tidak bergantung pada class Support yang bisa berubah.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const PETA = [
        'cash' => 'Tunai',
        'qris' => 'QRIS',
        'tunai' => 'Tunai',
    ];

    public function up(): void
    {
        $nilai = DB::table('laporan_transaksi')
            ->select('platform')
            ->whereNotNull('platform')
            ->distinct()
            ->pluck('platform');

        foreach ($nilai as $lama) {
            $baru = self::PETA[mb_strtolower(trim((string) $lama))] ?? null;

            if ($baru === null || $baru === $lama) {
                continue;
            }

            DB::table('laporan_transaksi')
                ->where('platform', $lama)
                ->update(['platform' => $baru]);
        }
    }

    // No-op: normalisasi many-to-one tidak bisa dibalik tanpa merusak data CSV historis.
    public function down(): void
    {
        //
    }
};
