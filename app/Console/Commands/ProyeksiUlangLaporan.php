<?php

namespace App\Console\Commands;

use App\Models\LaporanTransaksi;
use App\Models\Transaksi;
use App\Services\LaporanProjector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Rebuild proyeksi transaksi POS (`TRX-`) ke `laporan_transaksi` tanpa menyentuh CSV historis (`TR-`). */
class ProyeksiUlangLaporan extends Command
{
    protected $signature = 'laporan:proyeksi-ulang';

    protected $description = 'Bangun ulang proyeksi transaksi POS ke laporan_transaksi (tidak menyentuh data CSV historis).';

    public function handle(LaporanProjector $projector): int
    {
        $transaksi = Transaksi::query()
            ->whereNotNull('waktu_lunas')
            ->whereIn('status', ['lunas', 'batal_sebagian'])
            ->orderBy('id')
            ->get();

        $bar = $this->output->createProgressBar($transaksi->count());

        DB::transaction(function () use ($transaksi, $projector, $bar) {
            $dihapus = LaporanTransaksi::query()
                ->where('kode', 'like', LaporanTransaksi::PREFIX_POS.'%')
                ->delete();

            $this->newLine();
            $this->line("Baris proyeksi lama dihapus: {$dihapus}");
            $bar->start();

            foreach ($transaksi as $t) {
                $projector->sinkronkan($t);
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        $baris = LaporanTransaksi::query()
            ->where('kode', 'like', LaporanTransaksi::PREFIX_POS.'%')
            ->count();

        $this->info("Selesai: {$transaksi->count()} transaksi diproyeksikan menjadi {$baris} baris laporan.");

        return self::SUCCESS;
    }
}
