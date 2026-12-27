<?php

namespace App\Http\Controllers;

use App\Exports\LaporanExport;
use App\Exports\LaporanKasirExport;
use App\Exports\TransaksiExport;
use App\Http\Requests\IndexTransaksiRequest;
use App\Http\Requests\LaporanKasirRequest;
use App\Http\Requests\LaporanRequest;
use App\Models\User;
use App\Services\DaftarTransaksiQuery;
use App\Services\LaporanKasirQuery;
use App\Services\LaporanQuery;
use App\Services\RekapKasirHarian;
use App\Services\TransaksiHistorisQuery;
use App\Support\NamaFileLaporan;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    public function __construct(
        private readonly LaporanQuery $query,
        private readonly RekapKasirHarian $rekapKasir,
    ) {}

    public function export(LaporanRequest $request): BinaryFileResponse
    {
        [$start, $end] = $this->query->resolveWindow($request->startInput(), $request->endInput());

        $kasirUserId = $request->kasirUserId();
        $kasirNama = $kasirUserId === null ? null : User::find($kasirUserId)?->nama;

        $export = new LaporanExport(
            $request->grain(), $start, $end, $this->query, $this->rekapKasir, $kasirUserId, $kasirNama,
        );

        return Excel::download($export, NamaFileLaporan::susun(
            'Laporan',
            $start,
            $end,
            $kasirNama === null ? null : Str::slug($kasirNama, '_'),
        ));
    }

    public function kasir(LaporanKasirRequest $request, LaporanKasirQuery $query): BinaryFileResponse
    {
        [$mulai, $selesai] = $request->rentang();

        $export = new LaporanKasirExport($mulai, $selesai, $query);
        [$mulaiFile, $selesaiFile] = $export->rentang();

        return Excel::download($export, NamaFileLaporan::susun('Laporan Kasir', $mulaiFile, $selesaiFile));
    }

    public function transaksi(
        IndexTransaksiRequest $request,
        DaftarTransaksiQuery $daftar,
        TransaksiHistorisQuery $historis,
    ): BinaryFileResponse {
        $export = new TransaksiExport($request, $daftar, $historis);
        [$mulai, $selesai] = $export->rentang();

        return Excel::download($export, NamaFileLaporan::susun('Laporan Transaksi', $mulai, $selesai));
    }
}
