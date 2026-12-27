<?php

namespace App\Http\Controllers;

use App\Http\Requests\LaporanRequest;
use App\Models\LaporanTransaksi;
use App\Services\LaporanQuery;
use App\Services\LoyaltyService;
use App\Services\RfmQuery;
use App\Services\SwitchQuery;
use App\Support\DashboardCache;
use App\Support\SegmenTreatment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Closure;

class DashboardController extends Controller
{
    private const PERIODE_LABEL = '1 Jun 2026 - 30 Jul 2026';

    public function __construct(
        private readonly LaporanQuery $query,
        private readonly RfmQuery $rfm,
        private readonly SwitchQuery $switch,
    ) {}

    public function meta(): JsonResponse
    {
        return $this->cached('meta', [], function (): array {
            $batas = LaporanTransaksi::query()
                ->selectRaw('MIN(tanggal) as min_tgl, MAX(tanggal) as max_tgl, COUNT(*) as total_baris')
                ->first();

            return [
                'tanggal_min' => $batas?->min_tgl ? Carbon::parse($batas->min_tgl)->toDateString() : null,
                'tanggal_max' => $batas?->max_tgl ? Carbon::parse($batas->max_tgl)->toDateString() : null,
                'total_baris' => (int) ($batas?->total_baris ?? 0),
                'ukuran' => LaporanTransaksi::query()->whereNotNull('ukuran')->distinct()->orderBy('ukuran')->pluck('ukuran')->all(),
                'platform' => LaporanTransaksi::query()->whereNotNull('platform')->distinct()->orderBy('platform')->pluck('platform')->all(),
                'segmen' => RfmQuery::SEGMEN,
            ];
        });
    }

    public function ringkasan(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());

        return $this->cached('ringkasan', [$start, $end, $request->grain()], function () use ($request, $start, $end): array {
            $ada = $this->query->adaData($start, $end);

            return $this->envelope($request->grain(), $start, $end, $ada, $this->query->ringkasan($start, $end))->getData(true);
        });
    }

    public function timeSeries(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        return $this->cached('time-series', [$start, $end, $request->grain()], function () use ($request, $start, $end): array {
            $ada = $this->query->adaData($start, $end);

            return $this->envelope($request->grain(), $start, $end, $ada, $this->query->timeSeries($start, $end, $request->grain()))->getData(true);
        });
    }

    public function revenueUkuran(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $sembunyikan = $request->sembunyikanTidakDiketahui();

        return $this->cached('revenue-ukuran', [$start, $end, $request->grain(), $sembunyikan], function () use ($request, $start, $end, $sembunyikan): array {
            $ada = $this->query->adaData($start, $end);

            return $this->envelope(
                $request->grain(), $start, $end, $ada,
                $this->query->revenueUkuran($start, $end, $sembunyikan),
                'Khusus minuman, dessert & cookies (Cup/Pack) tidak termasuk.',
                ['ringkasan_golongan' => $this->query->revenueGolongan($start, $end, $sembunyikan)],
            )->getData(true);
        });
    }

    public function produkTerlaris(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $params = [$start, $end, $request->grain(), $request->by(), $request->limitOr(10), $request->arah(), $request->sertakanNol()];

        return $this->cached('produk-terlaris', $params, function () use ($request, $start, $end): array {
            $ada = $this->query->adaData($start, $end);
            $data = $this->query->produkTerlaris(
                $start,
                $end,
                $request->by(),
                $request->limitOr(10),
                $request->arah(),
                $request->sertakanNol(),
            );

            return $this->envelope($request->grain(), $start, $end, $ada, $data)->getData(true);
        });
    }

    public function platform(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $sembunyikan = $request->sembunyikanTidakDiketahui();

        return $this->cached('platform', [$start, $end, $request->grain(), $sembunyikan], function () use ($request, $start, $end, $sembunyikan): array {
            $ada = $this->query->adaData($start, $end);

            return $this->envelope(
                $request->grain(), $start, $end, $ada,
                $this->query->platform($start, $end, $sembunyikan),
            )->getData(true);
        });
    }

    public function loyalty(LaporanRequest $request, LoyaltyService $loyaltyService): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        return $this->cached('loyalty', [$start, $end, $request->grain(), $request->limitOr(10)], function () use ($request, $start, $end, $loyaltyService): array {
            $ada = $this->query->adaData($start, $end);
            $data = $this->query->loyalty($start, $end, $request->limitOr(10));
            $data['reward_ditukar'] = $loyaltyService->rewardDitukar($start, $end);

            return $this->envelope($request->grain(), $start, $end, $ada, $data)->getData(true);
        });
    }

    public function rfm(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());

        $segmen = $request->validated()['segmen'] ?? null;

        $data = $segmen === null || $segmen === ''
            ? null
            : $segmen;

        return $this->cached('rfm', [$start, $end, $data], function () use ($start, $end, $data): array {
            $semua = $this->rfm->semua($start, $end);
            // Hitung dari semua pelanggan sebelum filter segmen agar donut chart tidak berubah jadi 100%.
            $ringkasanSegmen = $this->rfm->ringkasanSegmen($semua);
            $hasil = $data === null
                ? $semua
                : array_values(array_filter($semua, fn ($b) => $b['segmen'] === $data));

            return [
                'periode_label' => $this->rfm->periode($start, $end) ?? self::PERIODE_LABEL,
                'data_tersedia' => $semua !== [],
                'ringkasan_segmen' => $ringkasanSegmen,
                'segmen_treatment' => SegmenTreatment::denganJumlah($ringkasanSegmen),
                'data' => $hasil,
            ];
        });
    }

    public function switch(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());

        $rekomendasi = trim((string) ($request->validated()['rekomendasi'] ?? ''));

        return $this->cached('switch', [$start, $end, $rekomendasi], function () use ($start, $end, $rekomendasi): array {
            $data = $this->switch->semua($start, $end);

            if ($rekomendasi !== '') {
                $data = array_values(array_filter(
                    $data,
                    fn ($b) => mb_stripos($b['rekomendasi'], $rekomendasi) !== false,
                ));
            }

            return [
                'periode_label' => $this->switch->periode($start, $end) ?? self::PERIODE_LABEL,
                'data' => $data,
            ];
        });
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $data
     * @param  array<string, mixed>  $ekstra
     */
    private function envelope(string $grain, ?string $start, ?string $end, bool $adaData, array $data, ?string $catatan = null, array $ekstra = []): JsonResponse
    {
        return response()->json(array_filter([
            'periode' => ['grain' => $grain, 'start' => $start, 'end' => $end],
            'data_tersedia' => $adaData,
            'catatan' => $catatan,
            ...$ekstra,
            'data' => $data,
        ], fn ($v) => $v !== null));
    }

    /** @param array<int, mixed> $parameters */
    private function cached(string $operation, array $parameters, Closure $callback): JsonResponse
    {
        $key = 'dashboard:v1:'.DashboardCache::generation().':'.$operation.':'.hash('sha256', json_encode($parameters, JSON_THROW_ON_ERROR));
        $payload = Cache::remember($key, now()->addSeconds(15), $callback);

        return response()->json($payload);
    }
}
