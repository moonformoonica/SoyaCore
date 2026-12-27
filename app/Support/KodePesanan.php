<?php

namespace App\Support;

use App\Models\Transaksi;
use Illuminate\Support\Facades\DB;

/**
 * Kode pesanan `#A00`–`#Z99` per minggu (satu urutan untuk semua channel;
 * asal pesanan dicatat di `transaksi.sumber`). Tidak unik lintas minggu.
 */
class KodePesanan
{
    private const HURUF = 26;

    private const PER_HURUF = 100;

    private const KAPASITAS = self::HURUF * self::PER_HURUF;

    // Di PostgreSQL dikunci selama transaksi DB agar dua kasir paralel tidak dapat kode kembar.
    public static function berikutnya(): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(?)', [crc32('kode_pesanan')]);
        }

        $awalMinggu = WaktuToko::awalMingguIni();

        $terpakai = Transaksi::query()
            ->where('created_at', '>=', $awalMinggu)
            ->pluck('kode_pesanan')
            ->flip();

        $urutan = $terpakai->count();
        for ($langkah = 0; $langkah < self::KAPASITAS; $langkah++) {
            $kode = self::dariUrutan($urutan + $langkah);

            if (! $terpakai->has($kode)) {
                return $kode;
            }
        }

        return self::dariUrutan($urutan);
    }

    public static function dariUrutan(int $urutan): string
    {
        $urutan %= self::KAPASITAS;

        $huruf = chr(ord('A') + intdiv($urutan, self::PER_HURUF));
        $angka = str_pad((string) ($urutan % self::PER_HURUF), 2, '0', STR_PAD_LEFT);

        return '#'.$huruf.$angka;
    }

    // Tambah prefix '#' jika hilang (mis. dari encoding fragment URL).
    public static function normalisasi(string $kode): string
    {
        $bersih = mb_strtoupper(trim($kode));

        return str_starts_with($bersih, '#') ? $bersih : '#'.$bersih;
    }
}
