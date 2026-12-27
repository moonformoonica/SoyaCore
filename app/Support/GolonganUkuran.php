<?php

namespace App\Support;

/** Menggolongkan `menu.ukuran` menjadi `cup`, `botol`, atau `lainnya`. */
class GolonganUkuran
{
    public const CUP = 'cup';

    public const BOTOL = 'botol';

    public const LAINNYA = 'lainnya';

    /** @var array<string, string> */
    private const PETA = [
        'hot' => self::CUP,
        'reguler' => self::CUP,
        'regular' => self::CUP,
        'large' => self::CUP,
        '250ml' => self::BOTOL,
        '500ml' => self::BOTOL,
        '1000ml' => self::BOTOL,
    ];

    /** @var list<string> */
    private const URUTAN = ['hot', 'reguler', 'regular', 'large', '250ml', '500ml', '1000ml'];

    /** @var array<string, string> */
    private const LABEL = [
        'hot' => 'Hot',
        'reguler' => 'Reguler',
        'regular' => 'Reguler',
        'large' => 'Large',
        '250ml' => '250ml',
        '500ml' => '500ml',
        '1000ml' => '1000ml',
    ];

    public static function dari(?string $ukuran): string
    {
        return self::PETA[self::kunci($ukuran)] ?? self::LAINNYA;
    }

    // Buang spasi agar "250 ml" (CSV) dan "250ml" (katalog) tergabung.
    private static function kunci(?string $ukuran): string
    {
        return str_replace(' ', '', mb_strtolower(trim((string) $ukuran)));
    }

    /**
     * @return list<string>
     */
    public static function semua(): array
    {
        return [self::CUP, self::BOTOL, self::LAINNYA];
    }

    public static function labelBaku(?string $ukuran): ?string
    {
        $bersih = trim((string) $ukuran);

        if ($bersih === '') {
            return null;
        }

        return self::LABEL[self::kunci($bersih)] ?? $bersih;
    }

    public static function urutan(?string $ukuran): int
    {
        $indeks = array_search(self::kunci($ukuran), self::URUTAN, true);

        if ($indeks === false) {
            return count(self::URUTAN);
        }

        return $indeks;
    }
}
