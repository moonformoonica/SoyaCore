<?php

namespace App\Services;

use App\Http\Requests\IndexTransaksiRequest;
use App\Models\LaporanTransaksi;
use Illuminate\Support\Carbon;

/**
 * Menyusun ulang baris impor CSV (`TR-` di `laporan_transaksi`) menjadi bentuk TransaksiResource (read-only).
 */
class TransaksiHistorisQuery
{
    public const SUMBER = 'historis';

    public const LABEL = 'Impor CSV';

    /** @return list<array<string, mixed>> */
    public function daftar(IndexTransaksiRequest $request): array
    {
        if (! $this->relevan($request)) {
            return [];
        }

        $baris = [];

        foreach ($this->queryTerfilter($request)->cursor() as $row) {
            $kode = (string) $row->kode;

            $baris[$kode] ??= [
                'id' => null,
                'historis' => true,
                'kode_pesanan' => $kode,
                'status' => 'lunas',
                'sumber' => self::SUMBER,
                'sumber_label' => trim((string) $row->platform) ?: self::LABEL,
                'customer' => [
                    'id' => null,
                    'nama' => trim((string) $row->nama_pelanggan) ?: null,
                    'no_wa' => trim((string) $row->no_wa) ?: null,
                ],
                'kasir_pembuat' => null,
                'kasir_penyelesai' => $this->kasir($row),
                'kasir' => $this->kasir($row),
                'items' => [],
                'subtotal' => 0,
                'diskon_persen' => 0,
                'diskon_nilai' => 0,
                'total' => 0,
                'metode_bayar' => $this->metodeBayar((string) $row->platform),
                'kode_redeem' => null,
                'poin_ditukar' => 0,
                'point_earned' => 0,
                'rupiah_per_poin' => null,
                'waktu_lunas' => $this->waktu($row->tanggal),
                'created_at' => $this->waktu($row->tanggal),
                'qty' => 0,
            ];

            $baris[$kode]['items'][] = [
                'id' => null,
                'nama_menu' => trim((string) $row->nama_produk),
                'rasa' => trim((string) $row->rasa) ?: null,
                'ukuran' => trim((string) $row->ukuran) ?: null,
                'qty' => (int) $row->qty,
                'harga_satuan' => (int) $row->harga_satuan,
                'subtotal' => (int) $row->total,
                'diskon_persen' => 0,
                'diskon_nilai' => 0,
                'is_reward' => false,
                'level_sugar' => null,
                'level_sugar_label' => null,
                'level_ice' => null,
                'level_ice_label' => null,
            ];

            $baris[$kode]['subtotal'] += (int) $row->total;
            $baris[$kode]['total'] += (int) $row->total;
            $baris[$kode]['point_earned'] += (int) $row->poin_loyalty;
            $baris[$kode]['qty'] += (int) $row->qty;
        }

        return $this->saringSetelahDikelompokkan(array_values($baris), $request);
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     * @return array{jumlah_transaksi: int, total_omzet: int, total_qty: int}
     */
    public function ringkasan(array $baris): array
    {
        return [
            'jumlah_transaksi' => count($baris),
            'total_omzet' => array_sum(array_column($baris, 'total')),
            'total_qty' => array_sum(array_column($baris, 'qty')),
        ];
    }

    private function relevan(IndexTransaksiRequest $request): bool
    {
        $status = $request->nilai('status');
        if ($status !== null && $status !== 'lunas') {
            return false;
        }

        $sumber = $request->nilai('sumber');
        if ($sumber !== null && $sumber !== self::SUMBER) {
            return false;
        }

        if ($request->adaRedeem() === true) {
            return false;
        }

        foreach (['user_id', 'dibuat_oleh', 'dibayar_oleh'] as $kunci) {
            if ($request->nilai($kunci) !== null) {
                return false;
            }
        }

        return true;
    }

    private function queryTerfilter(IndexTransaksiRequest $request)
    {
        [$mulai, $selesai] = $request->rentang();

        $query = LaporanTransaksi::query()
            ->where('kode', 'not like', LaporanTransaksi::PREFIX_POS.'%');

        if ($mulai !== null) {
            $query->whereDate('tanggal', '>=', $mulai);
        }
        if ($selesai !== null) {
            $query->whereDate('tanggal', '<=', $selesai);
        }

        $metode = $request->nilai('metode_bayar');
        if ($metode !== null) {
            $query->whereRaw('lower(platform) = ?', [$metode]);
        }

        return $query;
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     * @return list<array<string, mixed>>
     */
    private function saringSetelahDikelompokkan(array $baris, IndexTransaksiRequest $request): array
    {
        $min = $request->nilai('total_min');
        $max = $request->nilai('total_max');
        $cari = trim((string) $request->nilai('cari'));

        return array_values(array_filter($baris, function (array $b) use ($min, $max, $cari) {
            if ($min !== null && $b['total'] < $min) {
                return false;
            }
            if ($max !== null && $b['total'] > $max) {
                return false;
            }
            if ($cari === '') {
                return true;
            }

            foreach ([$b['kode_pesanan'], $b['customer']['nama'], $b['customer']['no_wa']] as $nilai) {
                if ($nilai !== null && mb_stripos((string) $nilai, $cari) !== false) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * @return array{id: int|null, nama: string}|null
     */
    private function kasir(LaporanTransaksi $row): ?array
    {
        $nama = trim((string) $row->kasir_nama);

        return $nama === '' ? null : ['id' => $row->kasir_user_id, 'nama' => $nama];
    }

    private function metodeBayar(string $platform): ?string
    {
        $bersih = mb_strtolower(trim($platform));

        return in_array($bersih, ['cash', 'qris'], true) ? $bersih : null;
    }

    private function waktu(mixed $tanggal): ?string
    {
        return $tanggal === null ? null : Carbon::parse($tanggal)->startOfDay()->toIso8601String();
    }
}
