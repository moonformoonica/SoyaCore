<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Requests\StoreOrderRequest;
use App\Models\PengaturanToko;
use App\Models\Transaksi;
use App\Services\OrderService;
use App\Support\KodePesanan;
use App\Support\OpsiMinuman;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $service) {}

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $transaksi = $this->service->buatOrder($request->validated());
        $transaksi->load('detailTransaksi.menu');

        $payload = [
            'kode_pesanan' => $transaksi->kode_pesanan,
            'status' => $transaksi->status,
            'total' => $transaksi->total,
            'metode_bayar' => $transaksi->metode_bayar,

            'items' => $transaksi->detailTransaksi->map(fn ($d) => [
                'nama_menu' => $d->menu->nama,
                'ukuran' => $d->menu->ukuran,
                'qty' => $d->qty,
                'harga_satuan' => $d->harga_satuan,
                'subtotal' => $d->subtotal,
                'level_sugar' => $d->level_sugar,
                'level_sugar_label' => OpsiMinuman::labelSugar($d->level_sugar, $d->menu->rasa),
                'level_ice' => $d->level_ice,
                'level_ice_label' => OpsiMinuman::labelIce($d->level_ice),
            ])->values(),
            'pesan' => "Pesanan diterima! Silakan bayar di kasir (Cash/QRIS) dengan menyebutkan kode pesanan {$transaksi->kode_pesanan}.",
        ];

        if ($transaksi->metode_bayar === 'qris') {
            $payload['qris_url'] = PengaturanToko::current()->qrisUrl();
        }

        return response()->json($payload, 201);
    }

    // Endpoint publik tanpa auth: kembalikan status saja agar tidak membocorkan data pelanggan.
    public function status(string $kodePesanan): JsonResponse
    {
        $kode = KodePesanan::normalisasi($kodePesanan);

        // Ambil baris terbaru karena kode pesanan di-reset tiap minggu.
        $transaksi = Transaksi::query()
            ->where('kode_pesanan', $kode)
            ->orderByDesc('id')
            ->first();

        if ($transaksi === null) {
            throw new ApiException(
                'pesanan_tidak_ditemukan',
                "Pesanan {$kode} tidak ditemukan.",
                404,
            );
        }

        return response()->json(['status' => $transaksi->status]);
    }
}
