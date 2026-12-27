<?php

namespace App\Http\Controllers;

use App\Http\Requests\LaporanRequest;
use App\Models\LaporanTransaksi;
use App\Services\LaporanQuery;
use App\Services\LoyaltyService;
use App\Services\RfmQuery;
use App\Services\SwitchQuery;
use App\Support\SegmenTreatment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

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
        $batas = LaporanTransaksi::query()
            ->selectRaw('MIN(tanggal) as min_tgl, MAX(tanggal) as max_tgl, COUNT(*) as total_baris')
            ->first();

        return response()->json([
            'tanggal_min' => $batas?->min_tgl ? Carbon::parse($batas->min_tgl)->toDateString() : null,
            'tanggal_max' => $batas?->max_tgl ? Carbon::parse($batas->max_tgl)->toDateString() : null,
            'total_baris' => (int) ($batas?->total_baris ?? 0),
            'ukuran' => LaporanTransaksi::query()->whereNotNull('ukuran')->distinct()->orderBy('ukuran')->pluck('ukuran'),
            'platform' => LaporanTransaksi::query()->whereNotNull('platform')->distinct()->orderBy('platform')->pluck('platform'),
            'segmen' => RfmQuery::SEGMEN,
        ]);
    }

    public function ringkasan(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $ada = $this->query->adaData($start, $end);

        return $this->envelope($request->grain(), $start, $end, $ada, $this->query->ringkasan($start, $end));
    }

    public function timeSeries(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $ada = $this->query->adaData($start, $end);

        return $this->envelope($request->grain(), $start, $end, $ada, $this->query->timeSeries($start, $end, $request->grain()));
    }

    public function revenueUkuran(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $ada = $this->query->adaData($start, $end);

        $sembunyikan = $request->sembunyikanTidakDiketahui();

        return $this->envelope(
            $request->grain(), $start, $end, $ada,
            $this->query->revenueUkuran($start, $end, $sembunyikan),
            'Khusus minuman, dessert & cookies (Cup/Pack) tidak termasuk.',
            ['ringkasan_golongan' => $this->query->revenueGolongan($start, $end, $sembunyikan)],
        );
    }

    public function produkTerlaris(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $ada = $this->query->adaData($start, $end);
        $data = $this->query->produkTerlaris(
            $start,
            $end,
            $request->by(),
            $request->limitOr(10),
            $request->arah(),
            $request->sertakanNol(),
        );

        return $this->envelope($request->grain(), $start, $end, $ada, $data);
    }

    public function platform(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $ada = $this->query->adaData($start, $end);

        return $this->envelope(
            $request->grain(), $start, $end, $ada,
            $this->query->platform($start, $end, $request->sembunyikanTidakDiketahui()),
        );
    }

    public function loyalty(LaporanRequest $request, LoyaltyService $loyaltyService): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());
        $ada = $this->query->adaData($start, $end);

        $data = $this->query->loyalty($start, $end, $request->limitOr(10));
        $data['reward_ditukar'] = $loyaltyService->rewardDitukar($start, $end);

        return $this->envelope($request->grain(), $start, $end, $ada, $data);
    }

    public function rfm(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());

        $segmen = $request->validated()['segmen'] ?? null;

        $semua = $this->rfm->semua($start, $end);
        // Hitung dari semua pelanggan sebelum filter segmen agar donut chart tidak berubah jadi 100%.
        $ringkasanSegmen = $this->rfm->ringkasanSegmen($semua);

        $data = $segmen === null || $segmen === ''
            ? $semua
            : array_values(array_filter($semua, fn ($b) => $b['segmen'] === $segmen));

        return response()->json([
            'periode_label' => $this->rfm->periode($start, $end) ?? self::PERIODE_LABEL,
            'data_tersedia' => $semua !== [],
            'ringkasan_segmen' => $ringkasanSegmen,
            'segmen_treatment' => SegmenTreatment::denganJumlah($ringkasanSegmen),
            'data' => $data,
        ]);
    }

    public function switch(LaporanRequest $request): JsonResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());

        $rekomendasi = trim((string) ($request->validated()['rekomendasi'] ?? ''));

        $data = $this->switch->semua($start, $end);

        if ($rekomendasi !== '') {
            $data = array_values(array_filter(
                $data,
                fn ($b) => mb_stripos($b['rekomendasi'], $rekomendasi) !== false,
            ));
        }

        return response()->json([
            'periode_label' => $this->switch->periode($start, $end) ?? self::PERIODE_LABEL,
            'data' => $data,
        ]);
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
}
