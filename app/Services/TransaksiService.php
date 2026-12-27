<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\Loyalty;
use App\Models\Transaksi;
use App\Support\KodePesanan;
use App\Support\NomorWa;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TransaksiService
{
    public function __construct(private readonly DiskonEngine $diskonEngine) {}

    public function recalculateTotals(Transaksi $transaksi): Transaksi
    {
        DB::transaction(function () use ($transaksi) {
            $transaksi = Transaksi::query()
                ->lockForUpdate()
                ->findOrFail($transaksi->getKey());

            $items = $transaksi->detailTransaksi()->get();

            $persen = (int) $items->max('diskon_persen');

            if ($persen > 0) {
                // Bawa plafon redeem saat item berubah agar potongan tidak melewati batas.
                $hasil = $this->diskonEngine->hitung(
                    (int) $items->sum('subtotal'),
                    'custom_persen',
                    $persen,
                    $transaksi->maks_potongan,
                );

                $this->tulisHasilDiskon($items, $hasil);
            } else {
                $nominal = min((int) $items->sum('diskon_nilai'), (int) $items->sum('subtotal'));
                $this->tulisDiskonNominal($items, $nominal);
            }

            $this->simpanTotal($transaksi, $items);
        });

        return $transaksi->refresh();
    }

    public function terapkanDiskon(Transaksi $transaksi, string $tipe, int $nilai, ?int $maksPotongan = null): Transaksi
    {
        DB::transaction(function () use ($transaksi, $tipe, $nilai, $maksPotongan) {
            $transaksi = Transaksi::query()
                ->lockForUpdate()
                ->findOrFail($transaksi->getKey());

            if ($transaksi->kode_redeem !== null) {
                throw new ApiException(
                    'diskon_terkunci_redeem',
                    "Transaksi ini sudah redeem '{$transaksi->kode_redeem}', diskon manual tidak bisa ditumpuk di atas diskon reward. Kalau memang perlu diskon lain, batalkan transaksi dan buat baru.",
                    409,
                );
            }

            $items = $transaksi->detailTransaksi()->get();
            $subtotal = (int) $items->sum('subtotal');

            $hasil = $this->diskonEngine->hitung($subtotal, $tipe, $nilai, $maksPotongan);

            $this->tulisHasilDiskon($items, $hasil);

            $this->simpanTotal($transaksi, $items);
        });

        return $transaksi->refresh();
    }

    public function pastikanPending(Transaksi $transaksi): void
    {
        if ($transaksi->status !== 'pending') {
            throw new ApiException(
                'transaksi_sudah_'.$transaksi->status,
                "Transaksi {$transaksi->kode_pesanan} sudah berstatus '{$transaksi->status}' dan tidak bisa diubah lagi.",
                409,
            );
        }
    }

    public function generateKodePesanan(): string
    {
        return KodePesanan::berikutnya();
    }

    /**
     * @param  array{nama: string, no_wa: string}|null  $data
     */
    public function findOrCreateCustomer(?array $data): ?Customer
    {
        if ($data === null) {
            return null;
        }

        $noWa = NomorWa::normalisasi($data['no_wa']);

        if ($noWa === '' || $noWa === '+') {
            throw new ApiException('nomor_wa_invalid', 'Format nomor WhatsApp tidak valid.', 422);
        }

        $customer = Customer::firstOrCreate(
            ['no_wa' => $noWa],
            ['nama' => $data['nama']],
        );

        Loyalty::bukaUntuk($customer);

        return $customer;
    }

    /**
     * @param  array{diskon_persen: int, diskon_nilai: int}  $hasil
     */
    private function tulisHasilDiskon(Collection $items, array $hasil): void
    {
        if ($hasil['diskon_persen'] > 0) {
            $this->tulisDiskonPersen($items, $hasil['diskon_persen']);

            return;
        }

        $this->tulisDiskonNominal($items, $hasil['diskon_nilai']);
    }

    private function tulisDiskonPersen(Collection $items, int $persen): void
    {
        foreach ($items as $item) {
            $item->forceFill([
                'diskon_persen' => $persen,
                'diskon_nilai' => (int) round($item->subtotal * $persen / 100),
            ])->save();
        }
    }

    private function tulisDiskonNominal(Collection $items, int $nominal): void
    {
        $bagian = $this->diskonEngine->distribusi(
            $items->pluck('subtotal', 'id')->all(),
            $nominal,
        );

        foreach ($items as $item) {
            $item->forceFill([
                'diskon_persen' => 0,
                'diskon_nilai' => $bagian[$item->id] ?? 0,
            ])->save();
        }
    }

    private function simpanTotal(Transaksi $transaksi, Collection $items): Transaksi
    {
        $total = max(0, (int) $items->sum('subtotal') - (int) $items->sum('diskon_nilai'));

        $transaksi->forceFill(['total' => $total])->save();

        return $transaksi;
    }
}
