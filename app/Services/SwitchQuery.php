<?php

namespace App\Services;

use App\Models\LaporanTransaksi;
use App\Support\GolonganUkuran;
use Illuminate\Support\Carbon;

/**
 * Rekomendasi upsell ukuran khusus minuman, dihitung live dari `laporan_transaksi`.
 * Hanya pelanggan yang belum pernah beli botol dengan ukuran dominan >= 3 pcs.
 *
 * Parity vs `Data_Switch_Ukuran.csv` (35 baris, Rp 4.158.000): aturan seragam
 * (`botol == 0 && max(reguler, large) >= 3`, non-minuman dikeluarkan, `Hot`
 * digabung dengan `Reguler`) menghasilkan 40 pelanggan (31 `Reguler`, 9 `Large`,
 * Rp 4.472.000), mencakup 35/35 baris CSV ditambah 5 pelanggan lain yang
 * memenuhi syarat. Tanpa pengecualian `botol == 0`, jumlahnya 55 (Rp 7.595.000).
 */
class SwitchQuery
{
    private const MIN_PCS = 3;

    private const AMBANG_BORONG = 2.0;

    private const REKOMENDASI = [
        'large' => 'Tawarkan naik ke Large, sudah sering beli Reguler, waktunya naik kelas',
        'botol_500' => 'Tawarkan Botol 500ml, sudah langganan Large, saatnya coba ukuran botol',
        'borong_reguler' => 'Tawarkan Botol 1L, pelanggan ini biasa beli banyak sekaligus, lebih hemat pakai botol',
        'borong_large' => 'Tawarkan Botol 1L, volume belanjanya sudah besar tiap kunjungan',
    ];

    public function __construct(private readonly LaporanQuery $laporan) {}

    /** @return list<array<string, mixed>> */
    public function semua(?string $start = null, ?string $end = null): array
    {
        $hasil = [];

        foreach ($this->agregat($start, $end) as $b) {
            $reguler = $b['reguler'];
            $large = $b['large'];
            $botol = $b['botol'];

            if ($botol > 0 || max($reguler, $large) < self::MIN_PCS) {
                continue;
            }

            $transaksi = count($b['transaksi']);

            $qtyPerKunjungan = $transaksi > 0 ? round($b['qty'] / $transaksi, 1) : 0.0;
            $dominan = $large > $reguler ? 'Large' : 'Reguler';

            $hasil[] = [
                'nama_pelanggan' => $b['nama_pelanggan'],
                'rasa_favorit' => $this->terbanyak($b['rasa']),
                'ukuran_saat_ini' => $dominan,
                'beli_reguler' => $reguler,
                'beli_large' => $large,
                'beli_botol' => $botol,
                'total_transaksi' => $transaksi,
                'qty_per_kunjungan' => $qtyPerKunjungan,
                'total_belanja' => $b['belanja'],
                'rekomendasi' => $this->rekomendasi($dominan, $qtyPerKunjungan),
            ];
        }

        usort($hasil, fn ($a, $b) => [$b['total_belanja'], $a['nama_pelanggan']] <=> [$a['total_belanja'], $b['nama_pelanggan']]);

        return $hasil;
    }

    private function rekomendasi(string $dominan, float $qtyPerKunjungan): string
    {
        $borong = $qtyPerKunjungan >= self::AMBANG_BORONG;

        return match (true) {
            $dominan === 'Large' && $borong => self::REKOMENDASI['borong_large'],
            $dominan === 'Large' => self::REKOMENDASI['botol_500'],
            $borong => self::REKOMENDASI['borong_reguler'],
            default => self::REKOMENDASI['large'],
        };
    }

    /** @return list<array<string, mixed>> */
    private function agregat(?string $start, ?string $end): array
    {
        $baris = [];

        foreach ($this->laporan->base($start, $end)->cursor() as $row) {
            $nama = trim((string) $row->nama_pelanggan);
            if ($nama === '') {
                continue;
            }

            $golongan = GolonganUkuran::dari($row->ukuran);
            if ($golongan === GolonganUkuran::LAINNYA) {
                continue; // dessert & cookies tidak punya padanan ukuran
            }

            $baris[$nama] ??= [
                'nama_pelanggan' => $nama,
                'reguler' => 0,
                'large' => 0,
                'botol' => 0,
                'qty' => 0,
                'belanja' => 0,
                'rasa' => [],
                'transaksi' => [],
            ];

            $qty = (int) $row->qty;
            $ukuran = mb_strtolower(trim((string) $row->ukuran));

            // `Hot` dan `Reguler` sama-sama gelas ukuran standar, jadi
            // dihitung sebagai satu kelompok. Memisahkannya membuat pelanggan
            // yang selalu memesan Hot tidak pernah mencapai ambang mana pun.
            $kelompok = match (true) {
                $golongan === GolonganUkuran::BOTOL => 'botol',
                $ukuran === 'large' => 'large',
                default => 'reguler',
            };

            $baris[$nama][$kelompok] += $qty;
            $baris[$nama]['qty'] += $qty;
            $baris[$nama]['belanja'] += (int) $row->total;
            $baris[$nama]['transaksi'][$this->kunciTransaksi((string) $row->kode)] = true;

            $produk = $this->namaMenu((string) $row->nama_produk);
            if ($produk !== '') {
                $baris[$nama]['rasa'][$produk] = ($baris[$nama]['rasa'][$produk] ?? 0) + $qty;
            }
        }

        return array_values($baris);
    }

    private function namaMenu(string $namaProduk): string
    {
        $bersih = trim($namaProduk);

        return trim(preg_replace('/^Soya\s+/i', '', $bersih) ?? $bersih);
    }

    /**
     * @param  array<string, int>  $hitungan
     */
    private function terbanyak(array $hitungan): ?string
    {
        if ($hitungan === []) {
            return null;
        }

        ksort($hitungan);
        arsort($hitungan);

        return array_key_first($hitungan);
    }

    private function kunciTransaksi(string $kode): string
    {
        if (! str_starts_with($kode, LaporanTransaksi::PREFIX_POS)) {
            return $kode;
        }

        $bagian = explode('-', $kode);

        return $bagian[0].'-'.($bagian[1] ?? '');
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
