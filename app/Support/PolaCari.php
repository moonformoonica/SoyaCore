<?php

namespace App\Support;

/** Helper pola `LIKE` yang aman terhadap wildcard dan case-sensitive PostgreSQL. */
class PolaCari
{
    /** Pasangkan dengan `LOWER(kolom)` di SQL agar case-insensitive di PostgreSQL. */
    public static function teks(string $kata): string
    {
        return '%'.self::escape(mb_strtolower(trim($kata))).'%';
    }

    public static function escape(string $nilai): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $nilai);
    }
}
