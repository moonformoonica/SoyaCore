<?php

namespace App\Services;

use App\Http\Requests\IndexTransaksiRequest;
use App\Models\DetailTransaksi;
use App\Models\Transaksi;
use App\Support\NomorWa;
use App\Support\PolaCari;
use App\Support\WaktuToko;
use Illuminate\Database\Eloquent\Builder;

/** Query builder daftar transaksi manager agar daftar dan ringkasan `meta` memakai filter identik. */
class DaftarTransaksiQuery
{
    public function bangun(IndexTransaksiRequest $request): Builder
    {
        $query = Transaksi::query();

        $this->filterTanggal($query, $request);
        $this->filterAtribut($query, $request);
        $this->filterKasir($query, $request);
        $this->filterPencarian($query, $request);

        return $query;
    }

    /** @return array{jumlah_transaksi: int, total_omzet: int, total_qty: int} */
    public function ringkasan(Builder $base): array
    {
        $agregat = $base->clone()
            ->selectRaw('COUNT(*) as jumlah_transaksi, COALESCE(SUM(total), 0) as total_omzet')
            ->first();

        return [
            'jumlah_transaksi' => (int) ($agregat?->jumlah_transaksi ?? 0),
            'total_omzet' => (int) ($agregat?->total_omzet ?? 0),
            'total_qty' => (int) DetailTransaksi::query()
                ->whereIn('transaksi_id', $base->clone()->select('transaksi.id'))
                ->sum('qty'),
        ];
    }

    // Pakai batas WIB via WaktuToko, bukan whereDate() (timezone app = UTC).
    private function filterTanggal(Builder $query, IndexTransaksiRequest $request): void
    {
        [$mulai, $selesai] = $request->rentang();

        if ($mulai !== null) {
            $query->where('created_at', '>=', WaktuToko::awalHari($mulai));
        }

        if ($selesai !== null) {
            $query->where('created_at', '<=', WaktuToko::akhirHari($selesai));
        }
    }

    private function filterAtribut(Builder $query, IndexTransaksiRequest $request): void
    {
        foreach (['status', 'sumber', 'metode_bayar'] as $kolom) {
            $nilai = $request->nilai($kolom);
            if ($nilai !== null) {
                $query->where($kolom, $nilai);
            }
        }

        $totalMin = $request->nilai('total_min');
        if ($totalMin !== null) {
            $query->where('total', '>=', (int) $totalMin);
        }

        $totalMax = $request->nilai('total_max');
        if ($totalMax !== null) {
            $query->where('total', '<=', (int) $totalMax);
        }

        $adaRedeem = $request->adaRedeem();
        if ($adaRedeem !== null) {
            $adaRedeem
                ? $query->whereNotNull('kode_redeem')
                : $query->whereNull('kode_redeem');
        }
    }

    private function filterKasir(Builder $query, IndexTransaksiRequest $request): void
    {
        $dibuatOleh = $request->nilai('dibuat_oleh');
        if ($dibuatOleh !== null) {
            $query->where('user_id', (int) $dibuatOleh);
        }

        $dibayarOleh = $request->nilai('dibayar_oleh');
        if ($dibayarOleh !== null) {
            $query->where('dibayar_oleh', (int) $dibayarOleh);
        }

        $userId = $request->nilai('user_id');
        if ($userId !== null) {
            $id = (int) $userId;

            $query->where(function (Builder $q) use ($id) {
                $q->where('dibayar_oleh', $id)
                    ->orWhere(fn (Builder $sub) => $sub->whereNull('dibayar_oleh')->where('user_id', $id));
            });
        }
    }

    private function filterPencarian(Builder $query, IndexTransaksiRequest $request): void
    {
        $cari = $request->nilai('cari');
        if ($cari === null || trim($cari) === '') {
            return;
        }

        $pola = PolaCari::teks($cari);
        $kandidatWa = NomorWa::kandidatCari($cari);

        $query->where(function (Builder $q) use ($pola, $kandidatWa) {
            $q->whereRaw('LOWER(kode_pesanan) LIKE ?', [$pola])
                ->orWhereHas('customer', function ($c) use ($pola, $kandidatWa) {
                    $c->whereRaw('LOWER(nama) LIKE ?', [$pola]);

                    foreach ($kandidatWa as $digit) {
                        $c->orWhere('no_wa', 'like', '%'.PolaCari::escape($digit).'%');
                    }
                });
        });
    }
}
