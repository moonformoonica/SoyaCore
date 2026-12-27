<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\DetailTransaksi;
use App\Models\Loyalty;
use App\Models\Pembatalan;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pembatalan/koreksi pesanan (bukan refund). Transaksi asli tidak dihapus;
 * earn ditarik proporsional bila `loyalty_applied_at !== null`, redeem
 * dikembalikan utuh kapan pun `kode_redeem` terisi.
 */
class PembatalanService
{
    public function __construct(
        private readonly TransaksiService $transaksiService,
        private readonly LaporanProjector $projector,
    ) {}

    /**
     * `$items` kosong = pembatalan PENUH.
     *
     * @param  list<array{detail_transaksi_id: int, qty: int}>  $items
     */
    public function batalkan(Transaksi $transaksi, User $user, string $alasan, array $items = []): Pembatalan
    {
        $penuh = $items === [];

        return DB::transaction(function () use ($transaksi, $user, $alasan, $items, $penuh) {
            // Kunci transaksi sebelum loyalty agar urutan lock seragam dengan LoyaltyService.
            $transaksi = Transaksi::query()
                ->lockForUpdate()
                ->findOrFail($transaksi->getKey());

            $this->pastikanBisaDibatalkan($transaksi, $penuh);

            $transaksi->load(['detailTransaksi', 'pembatalan.items']);

            $loyalty = $this->loyaltyTerkunci($transaksi);

            $rincian = $penuh
                ? $this->rincianPenuh($transaksi)
                : $this->rincianSebagian($transaksi, $items);

            $nilaiDibatalkan = array_sum(array_column($rincian, 'nilai'));

            $poinDitarik = $this->tarikPoinEarn($transaksi, $loyalty, $nilaiDibatalkan);
            $poinDikembalikan = $this->kembalikanPoinRedeem($transaksi, $loyalty, $penuh, $rincian);

            $pembatalan = Pembatalan::create([
                'transaksi_id' => $transaksi->id,
                'user_id' => $user->id,
                'alasan' => $alasan,
                'nilai_dibatalkan' => $nilaiDibatalkan,
                'poin_ditarik' => $poinDitarik,
                'poin_dikembalikan' => $poinDikembalikan,
            ]);

            foreach ($rincian as $baris) {
                $pembatalan->items()->create([
                    'detail_transaksi_id' => $baris['detail']->id,
                    'qty' => $baris['qty'],
                    'nilai_dibatalkan' => $baris['nilai'],
                ]);
            }

            // Pembatalan penuh mempertahankan total asli sebagai jejak nilai yang dibatalkan.
            if (! $penuh && $poinDikembalikan > 0) {
                $this->transaksiService->recalculateTotals($transaksi);
            }

            $transaksi->forceFill([
                'status' => $this->statusSetelahPembatalan($transaksi, $penuh, $rincian),
            ])->save();

            $penuh
                ? $this->projector->hapus($transaksi)
                : $this->projector->sinkronkan($transaksi->fresh());

            return $pembatalan->load(['items.detailTransaksi.menu', 'user']);
        });
    }

    private function pastikanBisaDibatalkan(Transaksi $transaksi, bool $penuh): void
    {
        if ($transaksi->status === 'batal') {
            throw new ApiException(
                'transaksi_sudah_batal',
                "Transaksi {$transaksi->kode_pesanan} sudah dibatalkan seluruhnya dan tidak bisa dibatalkan lagi.",
                409,
            );
        }

        // Transaksi pending dikoreksi lewat endpoint ubah/hapus item agar total tetap sinkron.
        if ($transaksi->status === 'pending' && ! $penuh) {
            throw new ApiException(
                'pembatalan_sebagian_butuh_lunas',
                "Transaksi {$transaksi->kode_pesanan} belum dibayar, koreksi itemnya lewat ubah/hapus item pesanan, bukan pembatalan sebagian. Pembatalan sebagian hanya untuk transaksi yang sudah lunas.",
                422,
            );
        }
    }

    /**
     * Sisa qty & nilai bersih item yang belum dibatalkan (hindari residu pembulatan).
     *
     * @return list<array{detail: DetailTransaksi, qty: int, nilai: int}>
     */
    private function rincianPenuh(Transaksi $transaksi): array
    {
        $sudah = $this->rekapSudahDibatalkan($transaksi);

        $rincian = [];
        foreach ($transaksi->detailTransaksi as $detail) {
            $sisaQty = (int) $detail->qty - ($sudah[$detail->id]['qty'] ?? 0);
            if ($sisaQty <= 0) {
                continue;
            }

            $rincian[] = [
                'detail' => $detail,
                'qty' => $sisaQty,
                'nilai' => max(0, $this->nilaiBersih($detail) - ($sudah[$detail->id]['nilai'] ?? 0)),
            ];
        }

        return $rincian;
    }

    /**
     * @param  list<array{detail_transaksi_id: int, qty: int}>  $items
     * @return list<array{detail: DetailTransaksi, qty: int, nilai: int}>
     */
    private function rincianSebagian(Transaksi $transaksi, array $items): array
    {
        $sudah = $this->rekapSudahDibatalkan($transaksi);
        $milikTransaksi = $transaksi->detailTransaksi->keyBy('id');

        $rincian = [];
        foreach ($items as $item) {
            $id = (int) $item['detail_transaksi_id'];
            $qty = (int) $item['qty'];

            /** @var DetailTransaksi|null $detail */
            $detail = $milikTransaksi->get($id);
            if ($detail === null) {
                throw new ApiException(
                    'item_bukan_milik_transaksi',
                    "Item dengan id {$id} bukan bagian dari transaksi {$transaksi->kode_pesanan}.",
                    422,
                );
            }

            $sudahQty = $sudah[$id]['qty'] ?? 0;
            $sisaQty = (int) $detail->qty - $sudahQty;

            if ($qty > $sisaQty) {
                throw new ApiException(
                    'qty_pembatalan_melebihi',
                    "Qty pembatalan item {$id} melebihi sisa yang belum dibatalkan (diminta {$qty}, sisa {$sisaQty} dari qty asli {$detail->qty}).",
                    422,
                );
            }

            $rincian[] = [
                'detail' => $detail,
                'qty' => $qty,
                'nilai' => $this->nilaiSebagian($detail, $qty, $sisaQty, $sudah[$id]['nilai'] ?? 0),
            ];
        }

        return $rincian;
    }

    // Nilai dihitung setelah diskon; saat menghabiskan sisa qty pakai sisa nilai agar tanpa residu.
    private function nilaiSebagian(DetailTransaksi $detail, int $qty, int $sisaQty, int $sudahNilai): int
    {
        $bersih = $this->nilaiBersih($detail);
        $sisaNilai = max(0, $bersih - $sudahNilai);

        if ($qty >= $sisaQty) {
            return $sisaNilai;
        }

        $qtyAsli = max(1, (int) $detail->qty);

        return min((int) round($bersih * $qty / $qtyAsli), $sisaNilai);
    }

    private function nilaiBersih(DetailTransaksi $detail): int
    {
        return max(0, (int) $detail->subtotal - (int) $detail->diskon_nilai);
    }

    /**
     * @return array<int, array{qty: int, nilai: int}>
     */
    private function rekapSudahDibatalkan(Transaksi $transaksi): array
    {
        $rekap = [];

        foreach ($transaksi->pembatalan as $pembatalan) {
            foreach ($pembatalan->items as $item) {
                $id = (int) $item->detail_transaksi_id;
                $rekap[$id] ??= ['qty' => 0, 'nilai' => 0];
                $rekap[$id]['qty'] += (int) $item->qty;
                $rekap[$id]['nilai'] += (int) $item->nilai_dibatalkan;
            }
        }

        return $rekap;
    }

    // Saldo tidak boleh negatif; catat hanya poin yang benar-benar berhasil ditarik.
    private function tarikPoinEarn(Transaksi $transaksi, ?Loyalty $loyalty, int $nilaiDibatalkan): int
    {
        if ($transaksi->loyalty_applied_at === null || $loyalty === null) {
            return 0;
        }

        $poinEarn = (int) $transaksi->point_earned;
        if ($poinEarn <= 0) {
            return 0;
        }

        $sudahDitarik = (int) $transaksi->pembatalan->sum('poin_ditarik');
        $sisaPoin = max(0, $poinEarn - $sudahDitarik);

        $totalAwal = (int) $transaksi->total;
        $proporsional = $totalAwal > 0
            ? (int) floor($poinEarn * $nilaiDibatalkan / $totalAwal) // dibulatkan ke bawah: memihak pelanggan
            : $sisaPoin;

        $ditarik = min($proporsional, $sisaPoin, (int) $loyalty->poin);

        if ($ditarik > 0) {
            $loyalty->poin -= $ditarik;
            $loyalty->save();
        }

        return max(0, $ditarik);
    }

    /**
     * @param  list<array{detail: DetailTransaksi, qty: int, nilai: int}>  $rincian
     */
    private function kembalikanPoinRedeem(Transaksi $transaksi, ?Loyalty $loyalty, bool $penuh, array $rincian): int
    {
        if ($transaksi->kode_redeem === null) {
            return 0;
        }

        $menyentuhReward = false;
        foreach ($rincian as $baris) {
            if ($baris['detail']->is_reward) {
                $menyentuhReward = true;
                break;
            }
        }

        if (! $penuh && ! $menyentuhReward) {
            return 0;
        }

        $poin = (int) $transaksi->poin_ditukar;

        if ($loyalty !== null && $poin > 0) {
            $loyalty->poin += $poin;
            $loyalty->poin_kedaluwarsa_pada = now()->addMonths(Loyalty::BULAN_KEDALUWARSA);
            $loyalty->save();
        }

        $transaksi->forceFill([
            'kode_redeem' => null,
            'poin_ditukar' => 0,
            'maks_potongan' => null,
        ])->save();

        return $poin;
    }

    /** @param  list<array{detail: DetailTransaksi, qty: int, nilai: int}>  $rincian */
    private function statusSetelahPembatalan(Transaksi $transaksi, bool $penuh, array $rincian): string
    {
        if ($penuh) {
            return 'batal';
        }

        $dibatalkanSekarang = [];
        foreach ($rincian as $baris) {
            $id = $baris['detail']->id;
            $dibatalkanSekarang[$id] = ($dibatalkanSekarang[$id] ?? 0) + $baris['qty'];
        }

        $sudah = $this->rekapSudahDibatalkan($transaksi);

        foreach ($transaksi->detailTransaksi as $detail) {
            $terpakai = ($sudah[$detail->id]['qty'] ?? 0) + ($dibatalkanSekarang[$detail->id] ?? 0);

            if ($terpakai < (int) $detail->qty) {
                return 'batal_sebagian';
            }
        }

        return 'batal';
    }

    private function loyaltyTerkunci(Transaksi $transaksi): ?Loyalty
    {
        if ($transaksi->customer_id === null) {
            return null;
        }

        Loyalty::firstOrCreate(['customer_id' => $transaksi->customer_id], ['poin' => 0]);

        return Loyalty::where('customer_id', $transaksi->customer_id)->lockForUpdate()->first();
    }
}
