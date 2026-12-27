<?php

namespace App\Support;

/**
 * Normalisasi `transaksi.metode_bayar` (`cash`/`qris`) ke kosakata `laporan_transaksi.platform` (`Tunai`/`QRIS`).
 */
class PlatformPembayaran
{
    public const TUNAI = 'Tunai';

    public const QRIS = 'QRIS';

    /** @var array<string, string> */
    private const PETA = [
        'cash' => self::TUNAI,
        'tunai' => self::TUNAI,
        'qris' => self::QRIS,
    ];

    public static function dari(?string $metodeBayar): ?string
    {
        $kunci = mb_strtolower(trim((string) $metodeBayar));

        if ($kunci === '') {
            return null;
        }

        return self::PETA[$kunci] ?? trim((string) $metodeBayar);
    }

    public static function perluDinormalkan(?string $platform): bool
    {
        if ($platform === null) {
            return false;
        }

        return self::dari($platform) !== $platform;
    }
}
