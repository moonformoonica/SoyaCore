<?php

namespace App\Exports\Sheets;

use App\Exports\Concerns\GayaTabelSoyaCore;
use App\Services\LaporanQuery;
use App\Support\GolonganUkuran;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;

class RevenueUkuranSheet implements FromArray, WithEvents, WithTitle
{
    use GayaTabelSoyaCore;

    /** @var list<int> */
    private array $barisSubtotal = [];

    public function __construct(
        private readonly ?string $start,
        private readonly ?string $end,
        private readonly LaporanQuery $query,
    ) {}

    public function title(): string
    {
        return 'Revenue per Ukuran';
    }

    protected function barisHeader(): int
    {
        return 4;
    }

    /**
     * @return list<int>
     */
    protected function kolomAngka(): array
    {
        return [3, 4, 5, 6, 7];
    }

    /**
     * @return list<int>
     */
    protected function barisTotal(): array
    {
        return $this->barisSubtotal;
    }

    /**
     * @return array<int, array<int, float|int|string|null>>
     */
    public function array(): array
    {
        $ukuran = $this->query->revenueUkuran($this->start, $this->end);
        $golongan = $this->query->revenueGolongan($this->start, $this->end);

        $rows = [
            ['Catatan: khusus minuman, dessert & cookies (Cup/Pack) tidak termasuk, jadi totalnya lebih kecil dari sheet Ringkasan.'],
            [$this->catatanTerlaris($golongan)],
            [],
            [
                'Golongan', 'Ukuran', 'Jumlah Terjual', '% dari Golongan',
                'Total Revenue (Rp)', 'Jumlah Transaksi', 'Rata-rata Transaksi (Rp)',
            ],
        ];

        $this->barisSubtotal = [];
        $subtotalPerGolongan = collect($golongan)->keyBy('golongan');

        foreach (GolonganUkuran::semua() as $kode) {
            $baris = array_values(array_filter($ukuran, fn ($u) => $u['golongan'] === $kode));

            if ($baris === []) {
                continue; // golongan yang memang tidak ada penjualannya
            }

            foreach ($baris as $u) {
                $rows[] = [
                    $this->labelGolongan($kode),
                    $u['ukuran'],
                    $u['jumlah_terjual'],
                    $u['persen_dari_golongan'],
                    $u['total_revenue'],
                    $u['jumlah_transaksi'],
                    $u['rata_rata_transaksi'],
                ];
            }

            $total = $subtotalPerGolongan->get($kode);

            $rows[] = [
                'Subtotal '.$this->labelGolongan($kode),
                '',
                $total['jumlah_terjual'],
                100.0,
                $total['total_revenue'],
                $total['jumlah_transaksi'],
                $total['jumlah_transaksi'] > 0
                    ? (int) round($total['total_revenue'] / $total['jumlah_transaksi'])
                    : 0,
            ];

            $this->barisSubtotal[] = count($rows) - $this->barisHeader();
        }

        return $rows;
    }

    /** @param  list<array<string, mixed>>  $golongan */
    private function catatanTerlaris(array $golongan): string
    {
        $bagian = [];

        foreach ($golongan as $g) {
            if ($g['ukuran_terlaris'] === null) {
                continue;
            }

            $bagian[] = $this->labelGolongan($g['golongan']).': '.$g['ukuran_terlaris']
                .' ('.number_format((float) $g['jumlah_terjual'], 0, ',', '.').' pcs segolongan)';
        }

        return $bagian === []
            ? 'Belum ada penjualan di rentang ini.'
            : 'Ukuran yang paling sering keluar, '.implode('; ', $bagian).'.';
    }

    private function labelGolongan(string $kode): string
    {
        return match ($kode) {
            GolonganUkuran::CUP => 'Cup (Hot/Reguler/Large)',
            GolonganUkuran::BOTOL => 'Botol (250ml/500ml/1000ml)',
            default => 'Lainnya',
        };
    }
}
