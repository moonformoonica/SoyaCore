<?php

namespace App\Exports\Concerns;

use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Tema styling tabel bersama untuk seluruh sheet export Excel SoyaCore. */
trait GayaTabelSoyaCore
{
    private const HIJAU_TUA = 'FF2F6B3F';

    private const HIJAU_MUDA = 'FFF4F8F2';

    private const HIJAU_TOTAL = 'FFDDE9DE';

    private const ABU_GARIS = 'FFE3E8E3';

    private const ABU_TEKS = 'FF6B7280';

    protected function barisHeader(): int
    {
        return 1;
    }

    /** @return list<int> Indeks kolom mulai 1. */
    protected function kolomAngka(): array
    {
        return [];
    }

    /** @return list<int> Nomor baris data (1 = baris pertama sesudah header). */
    protected function barisTotal(): array
    {
        return [];
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $this->terapkanGaya($event->sheet->getDelegate());
            },
        ];
    }

    private function terapkanGaya(Worksheet $sheet): void
    {
        $barisHeader = $this->barisHeader();
        $barisTerakhir = $sheet->getHighestRow();
        $kolomTerakhir = $sheet->getHighestColumn();

        if ($barisTerakhir < $barisHeader) {
            return;
        }

        $this->gayaCatatan($sheet, $barisHeader, $kolomTerakhir);
        $this->gayaHeader($sheet, $barisHeader, $kolomTerakhir);

        if ($barisTerakhir > $barisHeader) {
            $this->gayaIsi($sheet, $barisHeader, $barisTerakhir, $kolomTerakhir);
        }

        $this->rapikanKolom($sheet, $kolomTerakhir);

        $sheet->freezePane('A'.($barisHeader + 1));
        $sheet->setAutoFilter('A'.$barisHeader.':'.$kolomTerakhir.$barisTerakhir);
    }

    private function gayaCatatan(Worksheet $sheet, int $barisHeader, string $kolomTerakhir): void
    {
        for ($baris = 1; $baris < $barisHeader; $baris++) {
            $sheet->getStyle('A'.$baris.':'.$kolomTerakhir.$baris)->applyFromArray([
                'font' => ['italic' => true, 'size' => 10, 'color' => ['argb' => self::ABU_TEKS]],
            ]);
        }
    }

    private function gayaHeader(Worksheet $sheet, int $baris, string $kolomTerakhir): void
    {
        $sheet->getStyle('A'.$baris.':'.$kolomTerakhir.$baris)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HIJAU_TUA]],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'wrapText' => true,
            ],
        ]);

        $sheet->getRowDimension($baris)->setRowHeight(26);
    }

    private function gayaIsi(Worksheet $sheet, int $barisHeader, int $barisTerakhir, string $kolomTerakhir): void
    {
        $rentang = 'A'.($barisHeader + 1).':'.$kolomTerakhir.$barisTerakhir;

        $sheet->getStyle($rentang)->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => self::ABU_GARIS]],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        for ($baris = $barisHeader + 1; $baris <= $barisTerakhir; $baris++) {
            if (($baris - $barisHeader) % 2 === 0) {
                $sheet->getStyle('A'.$baris.':'.$kolomTerakhir.$baris)->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HIJAU_MUDA]],
                ]);
            }
        }

        foreach ($this->kolomAngka() as $nomor) {
            $huruf = $this->huruf($nomor);
            if ($huruf > $kolomTerakhir) {
                continue;
            }

            $sheet->getStyle($huruf.($barisHeader + 1).':'.$huruf.$barisTerakhir)
                ->applyFromArray(['alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT]])
                ->getNumberFormat()->setFormatCode('#,##0');
        }

        $this->gayaBarisTotal($sheet, $barisHeader, $barisTerakhir, $kolomTerakhir);
    }

    // Diterapkan terakhir agar menimpa warna baris belang.
    private function gayaBarisTotal(Worksheet $sheet, int $barisHeader, int $barisTerakhir, string $kolomTerakhir): void
    {
        foreach ($this->barisTotal() as $nomor) {
            $baris = $barisHeader + $nomor;
            if ($baris > $barisTerakhir) {
                continue;
            }

            $sheet->getStyle('A'.$baris.':'.$kolomTerakhir.$baris)->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HIJAU_TOTAL]],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => self::HIJAU_TUA]],
                ],
            ]);
        }
    }

    private function rapikanKolom(Worksheet $sheet, string $kolomTerakhir): void
    {
        $batas = $this->indeks($kolomTerakhir);

        for ($nomor = 1; $nomor <= $batas; $nomor++) {
            $huruf = $this->huruf($nomor);
            $sheet->getColumnDimension($huruf)->setAutoSize(true);
        }
    }

    private function huruf(int $nomor): string
    {
        return Coordinate::stringFromColumnIndex($nomor);
    }

    private function indeks(string $huruf): int
    {
        return Coordinate::columnIndexFromString($huruf);
    }
}
