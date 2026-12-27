<?php

namespace App\Support;

/** Normalisasi nomor WhatsApp ke format `62xxx` untuk kunci customer/loyalty. */
class NomorWa
{
    public static function normalisasi(string $nomor): string
    {
        $digits = self::digit($nomor);

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    public static function digit(string $nomor): string
    {
        return preg_replace('/\D+/', '', trim($nomor));
    }

    /**
     * Mengembalikan digit mentah (untuk potongan tengah/ekor) dan hasil normalisasi 62.
     *
     * @return list<string>
     */
    public static function kandidatCari(string $nomor): array
    {
        if (self::digit($nomor) === '') {
            return [];
        }

        return array_values(array_unique([
            self::digit($nomor),
            self::normalisasi($nomor),
        ]));
    }
}
