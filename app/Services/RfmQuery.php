<?php

namespace App\Services;

use App\Models\LaporanTransaksi;
use Illuminate\Support\Carbon;

/**
 * RFM dihitung live dari `laporan_transaksi` (`TR-` historis + `TRX-` POS),
 * bukan snapshot `laporan_rfm`. Skor 1–4 memakai kuartil berbasis peringkat.
 *
 * Parity vs `Data_RFM_Pelanggan.csv` (345 baris, tie-break urutan sisip PHP):
 * `recency`, `frequency`, `monetary`, `total_poin_loyalty` cocok 345/345;
 * `R_Score` 340/345 (5 tie batas); `F_Score` 213/345 (`frequency` integer di
 * sini vs bobot CSV `0.6*tx + 0.4*pcs` + tie-break); `M_Score` 343/345 (2 tie
 * pada Rp 30.000); `RFM_Total` 208/345; `Segmen` 344/345 (1 beda pada
 * `recency = 28`: `Potensial` vs `Butuh Perhatian`).
 */
class RfmQuery
{
    private const AMBANG_LOYAL = 150000;

    public const SEGMEN = ['Pelanggan Baru', 'Butuh Perhatian', 'Potensial', 'Loyal'];

    public function __construct(private readonly LaporanQuery $laporan) {}

    /**
     * @param  ?string  $start  Batas rentang, `null` = tidak dibatasi di sisi itu.
     * @return list<array<string, mixed>> Terurut `rfm_total` menurun lalu nama.
     */
    public function semua(?string $start = null, ?string $end = null): array
    {
        $baris = $this->agregat($start, $end);

        if ($baris === []) {
            return [];
        }

        $acuan = $this->tanggalAcuan($start, $end);

        foreach ($baris as &$b) {
            // Arah diffInDays penting: argumen urutan terbalik memberi recency negatif.
            $b['recency'] = (int) Carbon::parse($b['terakhir'])->startOfDay()->diffInDays($acuan);
        }
        unset($b);

        // Recency dibalik: makin kecil jaraknya, makin tinggi skornya.
        $rSkor = $this->skorKuartil(array_map(fn ($b) => -$b['recency'], $baris));
        $fSkor = $this->skorKuartil(array_column($baris, 'frequency'));
        $mSkor = $this->skorKuartil(array_column($baris, 'monetary'));

        $hasil = [];
        foreach ($baris as $i => $b) {
            $r = $rSkor[$i];
            $f = $fSkor[$i];
            $m = $mSkor[$i];

            $hasil[] = [
                'nama_pelanggan' => $b['nama_pelanggan'],
                'recency' => $b['recency'],
                'frequency' => $b['frequency'],
                'monetary' => $b['monetary'],
                'total_poin_loyalty' => $b['total_poin_loyalty'],
                'r_score' => $r,
                'f_score' => $f,
                'm_score' => $m,
                'rfm_total' => $r + $f + $m,
                'segmen' => $this->segmen($b['frequency'], $r, $b['monetary']),
            ];
        }

        usort($hasil, fn ($a, $b) => [$b['rfm_total'], $a['nama_pelanggan']] <=> [$a['rfm_total'], $b['nama_pelanggan']]);

        return $hasil;
    }

    private function segmen(int $frequency, int $rSkor, int $monetary): string
    {
        return match (true) {
            $frequency <= 1 => 'Pelanggan Baru',
            $rSkor <= 2 => 'Butuh Perhatian',
            $monetary >= self::AMBANG_LOYAL => 'Loyal',
            default => 'Potensial',
        };
    }

    /** @return list<array<string, mixed>> */
    private function agregat(?string $start, ?string $end): array
    {
        $baris = [];

        foreach ($this->laporan->base($start, $end)->cursor() as $row) {
            $nama = trim((string) $row->nama_pelanggan);
            if ($nama === '') {
                continue; // baris tanpa identitas tidak bisa dimasukkan ke pelanggan mana pun
            }

            $baris[$nama] ??= [
                'nama_pelanggan' => $nama,
                'terakhir' => null,
                'monetary' => 0,
                'total_poin_loyalty' => 0,
                'transaksi' => [],
            ];

            $tanggal = $row->tanggal?->toDateString();
            if ($tanggal !== null && ($baris[$nama]['terakhir'] === null || $tanggal > $baris[$nama]['terakhir'])) {
                $baris[$nama]['terakhir'] = $tanggal;
            }

            $baris[$nama]['monetary'] += (int) $row->total;
            $baris[$nama]['total_poin_loyalty'] += (int) $row->poin_loyalty;
            $baris[$nama]['transaksi'][$this->kunciTransaksi((string) $row->kode)] = true;
        }

        $hasil = [];
        foreach ($baris as $b) {
            if ($b['terakhir'] === null) {
                continue;
            }

            $b['frequency'] = count($b['transaksi']);
            unset($b['transaksi']);
            $hasil[] = $b;
        }

        return $hasil;
    }

    private function kunciTransaksi(string $kode): string
    {
        if (! str_starts_with($kode, LaporanTransaksi::PREFIX_POS)) {
            return $kode;
        }

        $bagian = explode('-', $kode);

        return $bagian[0].'-'.($bagian[1] ?? '');
    }

    // Acuan = tanggal maksimum di rentang + 1 hari agar recency minimum = 1.
    private function tanggalAcuan(?string $start, ?string $end): Carbon
    {
        $maks = $this->laporan->base($start, $end)->max('tanggal');

        return Carbon::parse($maks)->startOfDay()->addDay();
    }

    /**
     * @param  list<int|float>  $nilai
     * @return list<int>
     */
    private function skorKuartil(array $nilai): array
    {
        $jumlah = count($nilai);

        $urut = array_keys($nilai);
        usort($urut, fn ($a, $b) => $nilai[$a] <=> $nilai[$b] ?: $a <=> $b);

        $skor = [];
        foreach ($urut as $peringkat => $indeks) {
            $skor[$indeks] = (int) min(4, intdiv($peringkat * 4, $jumlah) + 1);
        }

        ksort($skor);

        return array_values($skor);
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     * @return array<string, int>
     */
    public function ringkasanSegmen(array $baris): array
    {
        $ringkasan = [];
        foreach ($baris as $b) {
            $ringkasan[$b['segmen']] = ($ringkasan[$b['segmen']] ?? 0) + 1;
        }

        arsort($ringkasan);

        return $ringkasan;
    }

    public function periode(?string $start = null, ?string $end = null): ?string
    {
        $base = $this->laporan->base($start, $end);

        $awal = $base->clone()->min('tanggal');
        $akhir = $base->clone()->max('tanggal');

        if ($awal === null) {
            return null;
        }

        return Carbon::parse($awal)->translatedFormat('j M Y')
            .' - '.Carbon::parse($akhir)->translatedFormat('j M Y');
    }
}
