<?php

namespace Database\Seeders;

use App\Services\LaporanImporter;
use Illuminate\Database\Seeder;

/** Seeder impor data historis ke `laporan_transaksi` (terpisah dari DatabaseSeeder). */
class LaporanSeeder extends Seeder
{
    public function run(): void
    {
        foreach ((new LaporanImporter)->import() as $tabel => $jumlah) {
            $this->command?->info("{$tabel}: {$jumlah} baris");
        }
    }
}
