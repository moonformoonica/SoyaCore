<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Konversi waktu/tanggal ke WIB (`Asia/Jakarta`) karena `app.timezone` = UTC.
 * Gunakan helper ini daripada `whereDate()` pada kolom datetime.
 */
class WaktuToko
{
    public const ZONA = 'Asia/Jakarta';

    public const PRESET = ['hari_ini', 'kemarin', '7_hari', '30_hari', 'bulan_ini'];

    public static function sekarang(): Carbon
    {
        return Carbon::now(self::ZONA);
    }

    public static function tanggalHariIni(): string
    {
        return self::sekarang()->toDateString();
    }

    public static function tanggal(?DateTimeInterface $waktu): ?string
    {
        return $waktu === null
            ? null
            : Carbon::instance($waktu)->setTimezone(self::ZONA)->toDateString();
    }

    public static function awalHari(string $tanggal): Carbon
    {
        return Carbon::parse($tanggal, self::ZONA)
            ->startOfDay()
            ->setTimezone(config('app.timezone'));
    }

    public static function akhirHari(string $tanggal): Carbon
    {
        return Carbon::parse($tanggal, self::ZONA)
            ->endOfDay()
            ->setTimezone(config('app.timezone'));
    }

    // Awal minggu WIB dimulai Senin untuk reset nomor kode pesanan.
    public static function awalMingguIni(): Carbon
    {
        return self::sekarang()
            ->startOfWeek(Carbon::MONDAY)
            ->setTimezone(config('app.timezone'));
    }

    /** @return array{0: string, 1: string}|null */
    public static function rentangPreset(string $preset): ?array
    {
        $hariIni = self::sekarang()->startOfDay();

        return match ($preset) {
            'hari_ini' => [$hariIni->toDateString(), $hariIni->toDateString()],
            'kemarin' => [
                $hariIni->copy()->subDay()->toDateString(),
                $hariIni->copy()->subDay()->toDateString(),
            ],
            '7_hari' => [$hariIni->copy()->subDays(6)->toDateString(), $hariIni->toDateString()],
            '30_hari' => [$hariIni->copy()->subDays(29)->toDateString(), $hariIni->toDateString()],
            'bulan_ini' => [$hariIni->copy()->startOfMonth()->toDateString(), $hariIni->toDateString()],
            default => null,
        };
    }
}
