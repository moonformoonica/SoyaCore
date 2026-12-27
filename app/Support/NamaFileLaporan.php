<?php

namespace App\Support;

/** Penyusun nama file `.xlsx` seragam: `{Judul}_SoyaCore_{mulai} Hingga {selesai}.xlsx`. */
final class NamaFileLaporan
{
    private const AWAL = 'Awal';

    private const AKHIR = 'Akhir';

    public static function susun(string $judul, ?string $mulai, ?string $selesai, ?string $imbuhan = null): string
    {
        return sprintf(
            '%s_SoyaCore_%s Hingga %s%s.xlsx',
            $judul,
            $mulai ?? self::AWAL,
            $selesai ?? self::AKHIR,
            $imbuhan === null || trim($imbuhan) === '' ? '' : '_'.trim($imbuhan),
        );
    }
}
