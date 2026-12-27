<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Requests\BayarRequest;
use App\Http\Requests\IndexTransaksiRequest;
use App\Http\Requests\RedeemPoinRequest;
use App\Http\Requests\StoreTransaksiRequest;
use App\Http\Requests\TerapkanDiskonRequest;
use App\Http\Resources\TransaksiResource;
use App\Models\Transaksi;
use App\Services\DaftarTransaksiQuery;
use App\Services\LaporanProjector;
use App\Services\LoyaltyService;
use App\Services\PembatalanService;
use App\Services\TransaksiHistorisQuery;
use App\Services\TransaksiService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class TransaksiController extends Controller
{
    private const ALASAN_ENDPOINT_LAMA = 'Dibatalkan lewat endpoint lama';

    public function __construct(
        private readonly TransaksiService $service,
        private readonly LoyaltyService $loyaltyService,
        private readonly DaftarTransaksiQuery $daftar,
        private readonly LaporanProjector $projector,
        private readonly PembatalanService $pembatalanService,
        private readonly TransaksiHistorisQuery $historis,
    ) {}

    // Menggabungkan transaksi POS dan impor CSV di memori lalu dipaginasi manual.
    public function index(IndexTransaksiRequest $request): AnonymousResourceCollection
    {
        $base = $this->daftar->bangun($request);

        // Hitung sebelum paginate() agar mencakup seluruh hasil filter.
        $ringkasan = $this->daftar->ringkasan($base);

        $arah = $request->urut() === 'terlama' ? 'asc' : 'desc';

        $pos = $base->clone()
            ->with(['customer', 'user', 'dibayarOleh', 'detailTransaksi.menu'])
            ->orderBy('created_at', $arah)
            ->orderBy('id', $arah)
            ->get()
            ->map(fn (Transaksi $t) => (new TransaksiResource($t))->resolve($request) + ['historis' => false]);

        $historis = $this->historis->daftar($request);

        $ringkasanHistoris = $this->historis->ringkasan($historis);
        foreach ($ringkasan as $kunci => $nilai) {
            $ringkasan[$kunci] = $nilai + $ringkasanHistoris[$kunci];
        }

        $gabungan = $this->urutkan($pos->all(), $historis, $arah);

        return JsonResource::collection(
            $this->paginasi($gabungan, $request)
        )->additional(['meta' => $ringkasan]);
    }

    /**
     * @param  list<array<string, mixed>>  $pos
     * @param  list<array<string, mixed>>  $historis
     * @return list<array<string, mixed>>
     */
    private function urutkan(array $pos, array $historis, string $arah): array
    {
        $gabungan = array_merge($pos, $historis);

        usort($gabungan, function (array $a, array $b) use ($arah) {
            $kiri = [$a['created_at'] ?? '', $a['kode_pesanan'] ?? ''];
            $kanan = [$b['created_at'] ?? '', $b['kode_pesanan'] ?? ''];

            return $arah === 'asc' ? $kiri <=> $kanan : $kanan <=> $kiri;
        });

        return $gabungan;
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function paginasi(array $baris, IndexTransaksiRequest $request): LengthAwarePaginator
    {
        $perPage = $request->perPage();
        $halaman = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            array_slice($baris, ($halaman - 1) * $perPage, $perPage),
            count($baris),
            $perPage,
            $halaman,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    public function store(StoreTransaksiRequest $request): TransaksiResource
    {
        $data = $request->validated();

        $customer = $this->service->findOrCreateCustomer($data['customer'] ?? null);

        $transaksi = Transaksi::create([
            'customer_id' => $customer?->id,
            'user_id' => $request->user()->id,
            'sumber' => 'kasir',
            'kode_pesanan' => $this->service->generateKodePesanan(),
            'total' => 0,
            'status' => 'pending',
        ]);

        return new TransaksiResource($this->muat($transaksi));
    }

    public function show(Transaksi $transaksi): TransaksiResource
    {
        return new TransaksiResource($this->muat($transaksi));
    }

    public function diskon(TerapkanDiskonRequest $request, Transaksi $transaksi): TransaksiResource
    {
        $data = $request->validated();

        $transaksi = DB::transaction(function () use ($transaksi, $data) {
            $transaksi = Transaksi::query()
                ->lockForUpdate()
                ->findOrFail($transaksi->getKey());

            $this->service->pastikanPending($transaksi);

            return $this->service->terapkanDiskon($transaksi, $data['tipe'], $data['nilai']);
        });

        return new TransaksiResource($this->muat($transaksi));
    }

    public function redeemPoin(RedeemPoinRequest $request, Transaksi $transaksi): TransaksiResource
    {
        $this->loyaltyService->redeemPoin($transaksi, $request->validated('kode_redeem'));

        return new TransaksiResource($this->muat($transaksi));
    }

    public function batalRedeem(Transaksi $transaksi): TransaksiResource
    {
        $this->loyaltyService->batalkanRedeem($transaksi);

        return new TransaksiResource($this->muat($transaksi->refresh()));
    }

    public function bayar(BayarRequest $request, Transaksi $transaksi): TransaksiResource
    {
        $transaksi = DB::transaction(function () use ($request, $transaksi) {
            $transaksi = Transaksi::query()
                ->lockForUpdate()
                ->findOrFail($transaksi->getKey());

            $this->service->pastikanPending($transaksi);

            if (! $transaksi->detailTransaksi()->exists()) {
                throw new ApiException(
                    'items_kosong',
                    'Transaksi belum punya item, tambahkan item dulu sebelum pembayaran.',
                    422,
                );
            }

            $transaksi->update([
                'metode_bayar' => $request->validated('metode_bayar'),
                'status' => 'lunas',
                'waktu_lunas' => now(),
                'dibayar_oleh' => $request->user()->id, // jangan timpa user_id pembuat pesanan
            ]);

            $this->loyaltyService->earnPoinFor($transaksi);
            // Proyeksi sinkron agar transaksi langsung muncul di export/dashboard.
            $this->projector->sinkronkan($transaksi->refresh());

            return $transaksi;
        });

        return new TransaksiResource($this->muat($transaksi));
    }

    public function batal(Request $request, Transaksi $transaksi): TransaksiResource
    {
        $this->pembatalanService->batalkan(
            $transaksi,
            $request->user(),
            self::ALASAN_ENDPOINT_LAMA,
        );

        return new TransaksiResource($this->muat($transaksi->refresh()));
    }

    private function muat(Transaksi $transaksi): Transaksi
    {
        return $transaksi->load(['customer', 'user', 'dibayarOleh', 'detailTransaksi.menu']);
    }
}
