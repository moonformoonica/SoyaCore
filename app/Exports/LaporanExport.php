<?php

namespace App\Exports;

use App\Exports\Sheets\DetailTransaksiSheet;
use App\Exports\Sheets\RekapKasirSheet;
use App\Exports\Sheets\RevenueUkuranSheet;
use App\Exports\Sheets\RfmSheet;
use App\Exports\Sheets\RingkasanSheet;
use App\Exports\Sheets\SegmenTreatmentSheet;
use App\Exports\Sheets\SwitchSheet;
use App\Exports\Sheets\TimeSeriesSheet;
use App\Services\LaporanQuery;
use App\Services\RekapKasirHarian;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LaporanExport implements WithMultipleSheets
{
    public function __construct(
        private readonly string $grain,
        private readonly ?string $start,
        private readonly ?string $end,
        private readonly LaporanQuery $query,
        private readonly RekapKasirHarian $rekapKasir,
        private readonly ?int $kasirUserId = null,
        private readonly ?string $kasirNama = null,
    ) {}

    /**
     * @return array<int, object>
     */
    public function sheets(): array
    {
        $query = $this->query->untukKasir($this->kasirUserId);

        $sheets = [
            new RingkasanSheet($this->grain, $this->start, $this->end, $query, $this->kasirNama),
            new RekapKasirSheet($this->start, $this->end, $this->kasirUserId, $this->rekapKasir),
            new DetailTransaksiSheet($this->start, $this->end, $this->kasirUserId),
            new RevenueUkuranSheet($this->start, $this->end, $query),
            new TimeSeriesSheet($this->grain, $this->start, $this->end, $query),
        ];

        // RFM & Switch tidak punya dimensi kasir; lewati saat filter satu kasir.
        if ($this->kasirUserId === null) {
            $sheets[] = new RfmSheet($this->start, $this->end);
            $sheets[] = new SegmenTreatmentSheet($this->start, $this->end);
            $sheets[] = new SwitchSheet($this->start, $this->end);
        }

        return $sheets;
    }
}
