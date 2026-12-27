<?php

namespace App\Services;

use App\Models\Pembatalan;
use App\Models\Transaksi;
use App\Support\WaktuToko;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Laporan perbandingan kasir: omzet diatribusikan ke `dibayar_oleh` per `waktu_lunas` (WIB).
 * `jumlah_pembatalan`/`nilai_dibatalkan` = diproses oleh akun (`pembatalan.user_id`);
 * pengurang omzet = pembatalan atas penjualan akun itu.
 */
class LaporanKasirQuery
{
    public const LABEL_TANPA_AKUN = '— (tanpa akun)';

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function laporan(?string $mulai, ?string $selesai): array
    {
        $transaksi = $this->transaksiTerhitung($mulai, $selesai);
        $pembatalan = $this->pembatalanDiproses($mulai, $selesai);

        $baris = [];

        foreach ($transaksi->groupBy(fn (Transaksi $t) => (int) $t->dibayar_oleh) as $kunci => $grup) {
            $baris[(int) $kunci] = $this->baris((int) $kunci, $grup);
        }

        foreach ($pembatalan->groupBy(fn (Pembatalan $p) => (int) $p->user_id) as $kunci => $grup) {
            $baris[(int) $kunci] ??= $this->barisKosong((int) $kunci, $grup->first()->user?->nama);

            $baris[(int) $kunci]['jumlah_pembatalan'] = $grup->count();
            $baris[(int) $kunci]['nilai_dibatalkan'] = (int) $grup->sum('nilai_dibatalkan');
        }

        $baris = array_values($baris);
        usort($baris, fn ($a, $b) => $b['total_omzet'] <=> $a['total_omzet']);

        return ['data' => $baris, 'meta' => $this->meta($baris, $mulai, $selesai)];
    }

    /** @return array{0: ?string, 1: ?string} */
    public function resolveRentang(?string $mulai, ?string $selesai): array
    {
        if ($mulai !== null && $selesai !== null) {
            return [$mulai, $selesai];
        }

        $query = $this->basisTerhitung($mulai, $selesai);

        return [
            $mulai ?? $this->tanggalWib($query->clone()->min('waktu_lunas')),
            $selesai ?? $this->tanggalWib($query->clone()->max('waktu_lunas')),
        ];
    }

    /**
     * @return Collection<int, Transaksi>
     */
    private function transaksiTerhitung(?string $mulai, ?string $selesai): Collection
    {
        return $this->basisTerhitung($mulai, $selesai)
            ->with('dibayarOleh:id,nama')
            ->withSum('detailTransaksi as qty_kotor', 'qty')
            ->withSum('detailTransaksi as diskon_kotor', 'diskon_nilai')
            ->withSum('pembatalan as nilai_dibatalkan_kotor', 'nilai_dibatalkan')
            ->withSum('pembatalan as poin_ditarik_kotor', 'poin_ditarik')
            ->withSum('pembatalanItem as qty_dibatalkan_kotor', 'qty')
            ->get();
    }

    /** @return Builder<Transaksi> */
    private function basisTerhitung(?string $mulai, ?string $selesai): Builder
    {
        $query = Transaksi::query()
            ->whereNotNull('waktu_lunas')
            ->whereIn('status', ['lunas', 'batal_sebagian']);

        if ($mulai !== null) {
            $query->where('waktu_lunas', '>=', WaktuToko::awalHari($mulai));
        }
        if ($selesai !== null) {
            $query->where('waktu_lunas', '<=', WaktuToko::akhirHari($selesai));
        }

        return $query;
    }

    private function tanggalWib(mixed $waktu): ?string
    {
        return $waktu === null ? null : WaktuToko::tanggal(Carbon::parse($waktu));
    }

    /** @return Collection<int, Pembatalan> */
    private function pembatalanDiproses(?string $mulai, ?string $selesai): Collection
    {
        $query = Pembatalan::query()->with('user:id,nama');

        if ($mulai !== null) {
            $query->where('created_at', '>=', WaktuToko::awalHari($mulai));
        }
        if ($selesai !== null) {
            $query->where('created_at', '<=', WaktuToko::akhirHari($selesai));
        }

        return $query->get();
    }

    /**
     * @param  Collection<int, Transaksi>  $grup
     * @return array<string, mixed>
     */
    private function baris(int $userId, Collection $grup): array
    {
        $omzet = 0;
        $qty = 0;
        $diskon = 0;
        $poinDiberikan = 0;
        $poinDitukar = 0;
        $dibuatKasirLain = 0;
        $metode = [
            'cash' => ['jumlah' => 0, 'total' => 0],
            'qris' => ['jumlah' => 0, 'total' => 0],
        ];

        foreach ($grup as $t) {
            $nilaiBersih = max(0, (int) $t->total - (int) $t->nilai_dibatalkan_kotor);

            $omzet += $nilaiBersih;
            $qty += max(0, (int) $t->qty_kotor - (int) $t->qty_dibatalkan_kotor);
            $diskon += (int) $t->diskon_kotor;
            $poinDiberikan += max(0, (int) $t->point_earned - (int) $t->poin_ditarik_kotor);
            $poinDitukar += (int) $t->poin_ditukar;

            if ($t->user_id !== null && (int) $t->user_id !== $userId) {
                $dibuatKasirLain++;
            }

            if (isset($metode[$t->metode_bayar])) {
                $metode[$t->metode_bayar]['jumlah']++;
                $metode[$t->metode_bayar]['total'] += $nilaiBersih;
            }
        }

        $jumlah = $grup->count();

        return [
            'user_id' => $userId === 0 ? null : $userId,
            'nama' => $grup->first()->dibayarOleh?->nama ?? self::LABEL_TANPA_AKUN,
            'jumlah_transaksi' => $jumlah,
            'total_omzet' => $omzet,
            'total_qty' => $qty,
            'rata_rata_transaksi' => $jumlah > 0 ? (int) round($omzet / $jumlah) : 0,
            'rincian_metode_bayar' => $metode,
            'total_diskon' => $diskon,
            'total_poin_diberikan' => $poinDiberikan,
            'total_poin_ditukar' => $poinDitukar,
            'jumlah_pembatalan' => 0,
            'nilai_dibatalkan' => 0,
            'jumlah_transaksi_dibuat_kasir_lain' => $dibuatKasirLain,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function barisKosong(int $userId, ?string $nama): array
    {
        return [
            'user_id' => $userId === 0 ? null : $userId,
            'nama' => $nama ?? self::LABEL_TANPA_AKUN,
            'jumlah_transaksi' => 0,
            'total_omzet' => 0,
            'total_qty' => 0,
            'rata_rata_transaksi' => 0,
            'rincian_metode_bayar' => [
                'cash' => ['jumlah' => 0, 'total' => 0],
                'qris' => ['jumlah' => 0, 'total' => 0],
            ],
            'total_diskon' => 0,
            'total_poin_diberikan' => 0,
            'total_poin_ditukar' => 0,
            'jumlah_pembatalan' => 0,
            'nilai_dibatalkan' => 0,
            'jumlah_transaksi_dibuat_kasir_lain' => 0,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     * @return array<string, mixed>
     */
    private function meta(array $baris, ?string $mulai, ?string $selesai): array
    {
        $jumlahTransaksi = array_sum(array_column($baris, 'jumlah_transaksi'));
        $totalOmzet = array_sum(array_column($baris, 'total_omzet'));

        return [
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $selesai,
            'jumlah_kasir' => count($baris),
            'jumlah_transaksi' => $jumlahTransaksi,
            'total_omzet' => $totalOmzet,
            'total_qty' => array_sum(array_column($baris, 'total_qty')),
            'rata_rata_transaksi' => $jumlahTransaksi > 0 ? (int) round($totalOmzet / $jumlahTransaksi) : 0,
            'total_diskon' => array_sum(array_column($baris, 'total_diskon')),
            'total_poin_diberikan' => array_sum(array_column($baris, 'total_poin_diberikan')),
            'total_poin_ditukar' => array_sum(array_column($baris, 'total_poin_ditukar')),
            'jumlah_pembatalan' => array_sum(array_column($baris, 'jumlah_pembatalan')),
            'nilai_dibatalkan' => array_sum(array_column($baris, 'nilai_dibatalkan')),
        ];
    }
}
