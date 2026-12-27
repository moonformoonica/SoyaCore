<?php

namespace App\Services;

use App\Models\LaporanTransaksi;
use App\Models\Menu;
use App\Support\GolonganUkuran;
use App\Support\KalenderIndonesia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class LaporanQuery
{
    private const UKURAN_NON_MINUMAN = ['Cup', 'Pack'];

    /** Mengagregasi per nama hari (seluruh Senin digabung jadi satu bucket). */
    public const GRAIN_HARI_DALAM_MINGGU = 'hari_dalam_minggu';

    public const ARAH_TERTINGGI = 'tertinggi';

    public const ARAH_TERENDAH = 'terendah';

    /** Label untuk baris dengan nilai pengelompokan NULL atau string kosong. */
    public const LABEL_TIDAK_DIKETAHUI = 'Tidak diketahui';

    private ?int $kasirUserId = null;

    // Clone agar state filter tidak bocor ke request lain.
    public function untukKasir(?int $kasirUserId): self
    {
        $klon = clone $this;
        $klon->kasirUserId = $kasirUserId;

        return $klon;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public function resolveWindow(?string $start, ?string $end): array
    {
        if ($start === null && $end === null) {
            $batas = LaporanTransaksi::query()
                ->selectRaw('MIN(tanggal) as min_tgl, MAX(tanggal) as max_tgl')
                ->first();
            $start = $batas?->min_tgl;
            $end = $batas?->max_tgl;
        } else {
            $start ??= LaporanTransaksi::min('tanggal');
            $end ??= LaporanTransaksi::max('tanggal');
        }

        $start = $start ? Carbon::parse($start)->toDateString() : null;
        $end = $end ? Carbon::parse($end)->toDateString() : null;

        return [$start, $end];
    }

    public function adaData(?string $start, ?string $end): bool
    {
        return $this->base($start, $end)->exists();
    }

    /**
     * @return array<string, int>
     */
    public function ringkasan(?string $start, ?string $end): array
    {
        $agregat = $this->base($start, $end)
            ->selectRaw(
                'COUNT(*) as total_transaksi, COALESCE(SUM(total), 0) as total_revenue, COALESCE(SUM(qty), 0) as total_qty, COALESCE(SUM(poin_loyalty), 0) as total_poin, COUNT(DISTINCT nama_pelanggan) as pelanggan_unik'
            )
            ->first();

        $totalRevenue = (int) ($agregat?->total_revenue ?? 0);
        $totalTransaksi = (int) ($agregat?->total_transaksi ?? 0);

        return [
            'total_revenue' => $totalRevenue,
            'total_transaksi' => $totalTransaksi,
            'total_qty' => (int) ($agregat?->total_qty ?? 0),
            'rata_rata_transaksi' => $totalTransaksi > 0 ? (int) round($totalRevenue / $totalTransaksi) : 0,
            'total_poin' => (int) ($agregat?->total_poin ?? 0),
            'pelanggan_unik' => (int) ($agregat?->pelanggan_unik ?? 0),
        ];
    }

    /**
     * @return list<array{periode: string, periode_label: string, hari: ?string, revenue: int, transaksi: int, qty: int}>
     */
    public function timeSeries(?string $start, ?string $end, string $grain): array
    {
        if ($grain === self::GRAIN_HARI_DALAM_MINGGU) {
            return $this->timeSeriesHariDalamMinggu($start, $end);
        }

        $rows = $this->base($start, $end)
            ->orderBy('tanggal')
            ->get(['tanggal', 'total', 'qty']);

        $buckets = [];
        foreach ($rows as $row) {
            $key = $this->bucketKey($row->tanggal, $grain);
            $buckets[$key] ??= $this->bucketKosong($key, $grain);
            $buckets[$key]['revenue'] += (int) $row->total;
            $buckets[$key]['transaksi'] += 1;
            $buckets[$key]['qty'] += (int) $row->qty;
        }

        $buckets = $this->isiPeriodeKosong($buckets, $start, $end, $grain);

        ksort($buckets);

        return array_values($buckets);
    }

    /** @return list<array<string, mixed>> */
    private function timeSeriesHariDalamMinggu(?string $start, ?string $end): array
    {
        $rows = $this->base($start, $end)->get(['tanggal', 'total', 'qty']);

        if ($rows->isEmpty()) {
            return [];
        }

        $buckets = [];
        foreach (KalenderIndonesia::HARI as $iso => $nama) {
            $buckets[$iso] = [
                'periode' => (string) $iso,
                'periode_label' => $nama,
                'hari' => $nama,
                'revenue' => 0,
                'transaksi' => 0,
                'qty' => 0,
            ];
        }

        foreach ($rows as $row) {
            $iso = $row->tanggal->isoWeekday();
            $buckets[$iso]['revenue'] += (int) $row->total;
            $buckets[$iso]['transaksi'] += 1;
            $buckets[$iso]['qty'] += (int) $row->qty;
        }

        $kemunculan = $this->kemunculanHari(
            $start ?? $rows->min('tanggal')->toDateString(),
            $end ?? $rows->max('tanggal')->toDateString(),
        );

        foreach ($buckets as $iso => $bucket) {
            $jumlahHari = $kemunculan[$iso] ?? 0;

            $buckets[$iso]['jumlah_hari'] = $jumlahHari;
            $buckets[$iso]['rata_rata_per_hari'] = $jumlahHari > 0
                ? (int) round($bucket['revenue'] / $jumlahHari)
                : 0;
        }

        ksort($buckets);

        return array_values($buckets);
    }

    /** @return array<int, int> */
    private function kemunculanHari(string $start, string $end): array
    {
        $kursor = Carbon::parse($start)->startOfDay();
        $batas = Carbon::parse($end)->startOfDay();

        $kemunculan = array_fill_keys(array_keys(KalenderIndonesia::HARI), 0);

        while ($kursor->lessThanOrEqualTo($batas)) {
            $kemunculan[$kursor->isoWeekday()]++;
            $kursor->addDay();
        }

        return $kemunculan;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function revenueUkuran(?string $start, ?string $end, bool $sembunyikanTidakDiketahui = false): array
    {
        $rows = $this->base($start, $end)
            // Sertakan ukuran NULL agar total tetap bisa direkonsiliasi (NULL NOT IN mengembalikan NULL).
            ->where(fn (Builder $q) => $q
                ->whereNull('ukuran')
                ->orWhereNotIn('ukuran', self::UKURAN_NON_MINUMAN))
            ->selectRaw('ukuran, sum(qty) as jumlah_terjual, sum(total) as total_revenue, count(*) as jumlah_transaksi')
            ->groupBy('ukuran')
            ->get();

        $buckets = $this->gabungBucketTidakDiketahui(
            $rows,
            'ukuran',
            fn ($r) => [
                'jumlah_terjual' => (int) $r->jumlah_terjual,
                'total_revenue' => (int) $r->total_revenue,
                'jumlah_transaksi' => (int) $r->jumlah_transaksi,
            ],
            $sembunyikanTidakDiketahui,
            GolonganUkuran::labelBaku(...),
        );

        $hasil = [];
        foreach ($buckets as $label => $angka) {
            $hasil[] = [
                'ukuran' => $label,
                'golongan' => GolonganUkuran::dari($label),
                'jumlah_terjual' => $angka['jumlah_terjual'],
                'total_revenue' => $angka['total_revenue'],
                'jumlah_transaksi' => $angka['jumlah_transaksi'],
                'rata_rata_transaksi' => $angka['jumlah_transaksi'] > 0
                    ? (int) round($angka['total_revenue'] / $angka['jumlah_transaksi'])
                    : 0,
            ];
        }

        return $this->urutkanPerGolongan($this->tempelPersenGolongan($hasil));
    }

    /**
     * Dihitung dari {@see self::revenueUkuran()} agar subtotal tidak menyimpang.
     *
     * @return list<array<string, mixed>>
     */
    public function revenueGolongan(?string $start, ?string $end, bool $sembunyikanTidakDiketahui = false): array
    {
        $total = [];

        foreach ($this->revenueUkuran($start, $end, $sembunyikanTidakDiketahui) as $baris) {
            $golongan = $baris['golongan'];

            $total[$golongan] ??= [
                'golongan' => $golongan,
                'jumlah_terjual' => 0,
                'total_revenue' => 0,
                'jumlah_transaksi' => 0,
                'ukuran_terlaris' => null,
            ];

            $total[$golongan]['jumlah_terjual'] += $baris['jumlah_terjual'];
            $total[$golongan]['total_revenue'] += $baris['total_revenue'];
            $total[$golongan]['jumlah_transaksi'] += $baris['jumlah_transaksi'];

            $total[$golongan]['ukuran_terlaris'] ??= $baris['ukuran'];
        }

        return array_values($total);
    }

    /**
     * @param  list<array<string, mixed>>  $hasil
     * @return list<array<string, mixed>>
     */
    private function tempelPersenGolongan(array $hasil): array
    {
        $totalGolongan = [];
        foreach ($hasil as $baris) {
            $totalGolongan[$baris['golongan']] = ($totalGolongan[$baris['golongan']] ?? 0) + $baris['jumlah_terjual'];
        }

        foreach ($hasil as $i => $baris) {
            $pembagi = $totalGolongan[$baris['golongan']] ?? 0;

            $hasil[$i]['persen_dari_golongan'] = $pembagi > 0
                ? round($baris['jumlah_terjual'] * 100 / $pembagi, 1)
                : 0.0;
        }

        return $hasil;
    }

    /**
     * @param  list<array<string, mixed>>  $hasil
     * @return list<array<string, mixed>>
     */
    private function urutkanPerGolongan(array $hasil): array
    {
        $urutanGolongan = array_flip(GolonganUkuran::semua());

        usort($hasil, function (array $a, array $b) use ($urutanGolongan) {
            $selisih = ($urutanGolongan[$a['golongan']] ?? PHP_INT_MAX)
                <=> ($urutanGolongan[$b['golongan']] ?? PHP_INT_MAX);

            if ($selisih !== 0) {
                return $selisih;
            }

            return [$b['jumlah_terjual'], $b['total_revenue']]
                <=> [$a['jumlah_terjual'], $a['total_revenue']];
        });

        return $hasil;
    }

    /**
     * @param  string  $arah  {@see self::ARAH_TERTINGGI} atau {@see self::ARAH_TERENDAH}.
     * @param  bool  $sertakanNol  Ikutkan menu aktif yang belum pernah terjual.
     * @return list<array<string, mixed>>
     */
    public function produkTerlaris(
        ?string $start,
        ?string $end,
        string $by,
        int $limit,
        string $arah = self::ARAH_TERTINGGI,
        bool $sertakanNol = false,
    ): array {
        $rows = $this->base($start, $end)
            ->selectRaw('nama_produk, rasa, sum(qty) as qty, sum(total) as revenue, count(*) as transaksi')
            ->groupBy('nama_produk', 'rasa')
            ->get();

        $hasil = $rows->map(fn ($r) => [
            'nama_produk' => (string) $r->nama_produk,
            'rasa' => $r->rasa,
            'qty' => (int) $r->qty,
            'revenue' => (int) $r->revenue,
            'transaksi' => (int) $r->transaksi,
        ])->all();

        if ($sertakanNol) {
            $hasil = $this->tambahMenuTanpaPenjualan($hasil);
        }

        return array_slice($this->urutkanProduk($hasil, $by, $arah), 0, $limit);
    }

    /**
     * Diurutkan di PHP karena menu tanpa penjualan (`sertakan_nol`) baru digabung setelah query.
     *
     * @param  list<array<string, mixed>>  $hasil
     * @return list<array<string, mixed>>
     */
    private function urutkanProduk(array $hasil, string $by, string $arah): array
    {
        $kunci = $by === 'revenue' ? 'revenue' : 'qty';
        $naik = $arah === self::ARAH_TERENDAH;

        usort($hasil, function (array $a, array $b) use ($kunci, $naik) {
            $selisih = $naik
                ? $a[$kunci] <=> $b[$kunci]
                : $b[$kunci] <=> $a[$kunci];

            if ($selisih !== 0) {
                return $selisih;
            }

            // Tie-breaker stabil agar urutan produk bernilai sama tidak berubah antar request.
            return [$a['nama_produk'], (string) $a['rasa']]
                <=> [$b['nama_produk'], (string) $b['rasa']];
        });

        return $hasil;
    }

    /**
     * @param  list<array<string, mixed>>  $hasil
     * @return list<array<string, mixed>>
     */
    private function tambahMenuTanpaPenjualan(array $hasil): array
    {
        $sudahAda = [];
        foreach ($hasil as $baris) {
            $sudahAda[$this->kunciProduk($baris['nama_produk'], $baris['rasa'])] = true;
        }

        foreach (Menu::query()->where('is_active', true)->get(['nama', 'rasa']) as $menu) {
            $kunci = $this->kunciProduk((string) $menu->nama, $menu->rasa);

            if (isset($sudahAda[$kunci])) {
                continue;
            }

            $sudahAda[$kunci] = true;

            $hasil[] = [
                'nama_produk' => (string) $menu->nama,
                'rasa' => $menu->rasa,
                'qty' => 0,
                'revenue' => 0,
                'transaksi' => 0,
            ];
        }

        return $hasil;
    }

    private function kunciProduk(string $nama, ?string $rasa): string
    {
        return mb_strtolower(trim($nama)).'|'.mb_strtolower(trim((string) $rasa));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function platform(?string $start, ?string $end, bool $sembunyikanTidakDiketahui = false): array
    {
        $rows = $this->base($start, $end)
            ->selectRaw('platform, count(*) as transaksi, sum(total) as revenue, sum(qty) as qty')
            ->groupBy('platform')
            ->get();

        $buckets = $this->gabungBucketTidakDiketahui(
            $rows,
            'platform',
            fn ($r) => [
                'transaksi' => (int) $r->transaksi,
                'revenue' => (int) $r->revenue,
                'qty' => (int) $r->qty,
            ],
            $sembunyikanTidakDiketahui,
        );

        $hasil = [];
        foreach ($buckets as $label => $angka) {
            $hasil[] = ['platform' => $label] + $angka;
        }

        usort($hasil, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return $hasil;
    }

    /**
     * @return array{total_poin: int, top_pelanggan: list<array<string, mixed>>}
     */
    public function loyalty(?string $start, ?string $end, int $limit): array
    {
        $totalPoin = (int) $this->base($start, $end)->sum('poin_loyalty');

        $top = $this->base($start, $end)
            ->selectRaw('nama_pelanggan, sum(poin_loyalty) as poin, count(*) as transaksi')
            ->whereNotNull('nama_pelanggan')
            ->groupBy('nama_pelanggan')
            ->orderByRaw('sum(poin_loyalty) desc')
            ->limit($limit)
            ->get();

        return [
            'total_poin' => $totalPoin,
            'top_pelanggan' => $top->map(fn ($r) => [
                'nama_pelanggan' => $r->nama_pelanggan,
                'poin' => (int) $r->poin,
                'transaksi' => (int) $r->transaksi,
            ])->all(),
        ];
    }

    public function base(?string $start, ?string $end): Builder
    {
        $query = LaporanTransaksi::query();

        if ($start !== null) {
            $query->whereDate('tanggal', '>=', $start);
        }
        if ($end !== null) {
            $query->whereDate('tanggal', '<=', $end);
        }

        if ($this->kasirUserId !== null) {
            $query->where('kasir_user_id', $this->kasirUserId);
        }

        return $query;
    }

    private function bucketKey(Carbon $tanggal, string $grain): string
    {
        return match ($grain) {
            'mingguan' => $tanggal->copy()->startOfWeek()->format('Y-m-d'), // ISO: Senin
            'bulanan' => $tanggal->format('Y-m'),
            'tahunan' => $tanggal->format('Y'),
            default => $tanggal->format('Y-m-d'), // harian
        };
    }

    /** @return array{periode: string, periode_label: string, hari: ?string, revenue: int, transaksi: int, qty: int} */
    private function bucketKosong(string $key, string $grain): array
    {
        $awal = $this->awalBucket($key, $grain);

        return [
            'periode' => $key,
            'periode_label' => match ($grain) {
                'mingguan' => KalenderIndonesia::labelMingguan($awal),
                'bulanan' => KalenderIndonesia::labelBulanan($awal),
                'tahunan' => $key,
                default => KalenderIndonesia::labelHarian($awal),
            },
            'hari' => $grain === 'harian' ? KalenderIndonesia::namaHari($awal) : null,
            'revenue' => 0,
            'transaksi' => 0,
            'qty' => 0,
        ];
    }

    private function awalBucket(string $key, string $grain): Carbon
    {
        return match ($grain) {
            'bulanan' => Carbon::createFromFormat('Y-m-d', $key.'-01')->startOfDay(),
            'tahunan' => Carbon::createFromFormat('Y-m-d', $key.'-01-01')->startOfDay(),
            default => Carbon::createFromFormat('Y-m-d', $key)->startOfDay(),
        };
    }

    /**
     * @param  array<string, array<string, mixed>>  $buckets
     * @return array<string, array<string, mixed>>
     */
    private function isiPeriodeKosong(array $buckets, ?string $start, ?string $end, string $grain): array
    {
        if ($buckets === []) {
            return [];
        }

        $start ??= min(array_keys($buckets));
        $end ??= max(array_keys($buckets));

        $kursor = $this->awalBucket($this->bucketKey(Carbon::parse($start), $grain), $grain);
        $batas = Carbon::parse($end);

        $langkah = match ($grain) {
            'mingguan' => fn (Carbon $c) => $c->addWeek(),
            'bulanan' => fn (Carbon $c) => $c->addMonth(),
            'tahunan' => fn (Carbon $c) => $c->addYear(),
            default => fn (Carbon $c) => $c->addDay(),
        };

        while ($kursor->lessThanOrEqualTo($batas)) {
            $key = $this->bucketKey($kursor, $grain);
            $buckets[$key] ??= $this->bucketKosong($key, $grain);
            $langkah($kursor);
        }

        return $buckets;
    }

    /**
     * Gabungkan nilai NULL dan '' menjadi satu bucket LABEL_TIDAK_DIKETAHUI.
     *
     * @param  Collection<int, Model>  $rows
     * @param  callable(mixed): array<string, int>  $angka
     * @param  ?callable(?string): ?string  $normalisasi
     * @return array<string, array<string, int>>
     */
    private function gabungBucketTidakDiketahui(
        $rows,
        string $kolom,
        callable $angka,
        bool $sembunyikan,
        ?callable $normalisasi = null,
    ): array {
        $buckets = [];

        foreach ($rows as $row) {
            $nilai = $row->{$kolom};

            if ($normalisasi !== null) {
                $nilai = $normalisasi($nilai);
            }

            $kosong = $nilai === null || trim((string) $nilai) === '';

            if ($kosong && $sembunyikan) {
                continue;
            }

            $label = $kosong ? self::LABEL_TIDAK_DIKETAHUI : (string) $nilai;

            foreach ($angka($row) as $kunci => $jumlah) {
                $buckets[$label][$kunci] = ($buckets[$label][$kunci] ?? 0) + $jumlah;
            }
        }

        return $buckets;
    }
}
