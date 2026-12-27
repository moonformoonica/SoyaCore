<?php

namespace App\Services;

use App\Models\LaporanTransaksi;
use App\Models\Transaksi;
use App\Support\PlatformPembayaran;
use App\Support\WaktuToko;

/**
 * Proyeksi sinkron transaksi POS (`TRX-`) ke `laporan_transaksi` agar laporan real-time.
 * Baris impor CSV (`TR-`) tidak pernah disentuh.
 */
class LaporanProjector
{
    // Idempoten: tulis ulang seluruh baris proyeksi milik transaksi ini.
    public function sinkronkan(Transaksi $transaksi): void
    {
        if (! $this->layakDilaporkan($transaksi)) {
            $this->hapus($transaksi);

            return;
        }

        $transaksi->loadMissing(['customer', 'user', 'dibayarOleh', 'detailTransaksi.menu', 'pembatalan.items']);

        $baris = $this->susunBaris($transaksi);

        LaporanTransaksi::query()
            ->where('kode', 'like', $this->prefix($transaksi).'%')
            ->whereNotIn('kode', array_keys($baris))
            ->delete();

        foreach ($baris as $kode => $atribut) {
            LaporanTransaksi::updateOrCreate(['kode' => $kode], $atribut);
        }
    }

    public function hapus(Transaksi $transaksi): void
    {
        LaporanTransaksi::query()
            ->where('kode', 'like', $this->prefix($transaksi).'%')
            ->delete();
    }

    private function layakDilaporkan(Transaksi $transaksi): bool
    {
        return $transaksi->waktu_lunas !== null
            && in_array($transaksi->status, ['lunas', 'batal_sebagian'], true);
    }

    private function prefix(Transaksi $transaksi): string
    {
        return LaporanTransaksi::PREFIX_POS.$transaksi->id.'-';
    }

    /**
     * @return array<string, array<string, mixed>> Dikunci `kode`.
     */
    private function susunBaris(Transaksi $transaksi): array
    {
        $dibatalkan = $this->rekapPembatalanPerItem($transaksi);
        $kasir = $transaksi->kasirTerhitung();
        $tanggal = WaktuToko::tanggal($transaksi->waktu_lunas);

        $baris = [];

        foreach ($transaksi->detailTransaksi as $detail) {
            $rekap = $dibatalkan[$detail->id] ?? ['qty' => 0, 'nilai' => 0];

            $qty = (int) $detail->qty - $rekap['qty'];
            if ($qty <= 0) {
                continue; // item habis dibatalkan, tidak ada penjualan yang tersisa
            }

            $nilai = max(0, (int) $detail->subtotal - (int) $detail->diskon_nilai - $rekap['nilai']);

            $baris[$this->prefix($transaksi).$detail->id] = [
                'tanggal' => $tanggal,
                'platform' => PlatformPembayaran::dari($transaksi->metode_bayar),
                'nama_pelanggan' => $transaksi->customer?->nama,
                'no_wa' => $transaksi->customer?->no_wa,
                'nama_produk' => $detail->menu?->nama ?? '(menu terhapus)',
                'rasa' => $detail->menu?->rasa,
                'ukuran' => $detail->menu?->ukuran,
                'qty' => $qty,
                'harga_satuan' => (int) $detail->harga_satuan,
                'total' => $nilai,
                'poin_loyalty' => 0, // diisi bagiPoin()
                'kasir_user_id' => $kasir?->id,
                'kasir_nama' => $kasir?->nama,
                'catatan' => $detail->catatan,
            ];
        }

        return $this->bagiPoin($baris, $this->poinEfektif($transaksi));
    }

    /**
     * @param  array<string, array<string, mixed>>  $baris
     * @return array<string, array<string, mixed>>
     */
    private function bagiPoin(array $baris, int $poin): array
    {
        $jumlah = count($baris);
        if ($jumlah === 0) {
            return $baris;
        }

        $dasar = intdiv($poin, $jumlah);
        $sisa = $poin - ($dasar * $jumlah);

        $ke = 0;
        foreach ($baris as $kode => $atribut) {
            $ke++;
            $baris[$kode]['poin_loyalty'] = $ke === $jumlah ? $dasar + $sisa : $dasar;
        }

        return $baris;
    }

    private function poinEfektif(Transaksi $transaksi): int
    {
        $ditarik = (int) $transaksi->pembatalan->sum('poin_ditarik');

        return max(0, (int) $transaksi->point_earned - $ditarik);
    }

    /** @return array<int, array{qty: int, nilai: int}> */
    private function rekapPembatalanPerItem(Transaksi $transaksi): array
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
}
