<?php

namespace App\Support;

use App\Exceptions\ApiException;

/**
 * Opsi sugar & ice beserta aturan ketersediaan per {@see GolonganUkuran}.
 */
class OpsiMinuman
{
    public const JENIS_GULA = 'Gula Kelapa';

    /** @var array<string, string> Label berisi aksi saja; nama pemanis dikirim per menu. */
    public const SUGAR = [
        'normal' => 'Normal',
        'less' => 'Less',
        'no' => 'No',
        'extra' => 'Extra',
    ];

    /** @var array<string, string> */
    public const ICE = [
        'normal' => 'Normal',
        'less' => 'Less Ice',
        'no' => 'No Ice',
        'extra' => 'Extra Ice',
    ];

    /** @return list<array{kode: string, label: string}> */
    public static function daftarSugar(): array
    {
        return self::daftar(self::SUGAR);
    }

    /**
     * @return list<array{kode: string, label: string}>
     */
    public static function daftarIce(): array
    {
        return self::daftar(self::ICE);
    }

    /** Diturunkan dari komponen terakhir kolom `rasa` (dipisahkan '+'). */
    public static function pemanis(?string $rasa): string
    {
        $bagian = array_values(array_filter(array_map('trim', explode('+', (string) $rasa))));

        if (count($bagian) < 2) {
            return self::JENIS_GULA;
        }

        $terakhir = $bagian[count($bagian) - 1];

        return preg_match('/sugar|gula/i', $terakhir) === 1 ? self::JENIS_GULA : $terakhir;
    }

    /** @return array{jenis: string, keterangan: string, khusus: bool} */
    public static function keteranganPemanis(?string $rasa): array
    {
        $jenis = self::pemanis($rasa);
        $bawaan = $jenis === self::JENIS_GULA;

        return [
            'jenis' => $jenis,
            'keterangan' => $bawaan
                ? 'Dimaniskan dengan Gula Kelapa, bukan gula pasir.'
                : "Dimaniskan dengan {$jenis}, tanpa tambahan gula.",
            'khusus' => ! $bawaan,
        ];
    }

    /**
     * @return list<string>
     */
    public static function kodeSugar(): array
    {
        return array_keys(self::SUGAR);
    }

    /**
     * @return list<string>
     */
    public static function kodeIce(): array
    {
        return array_keys(self::ICE);
    }

    public static function bisaPilihSugar(?string $ukuran): bool
    {
        $golongan = GolonganUkuran::dari($ukuran);

        return $golongan === GolonganUkuran::CUP || $golongan === GolonganUkuran::BOTOL;
    }

    /** Dipisah dari bisaPilihSugar() karena botol boleh pilih sugar tapi tidak boleh ice. */
    public static function bisaPilihIce(?string $ukuran): bool
    {
        if (GolonganUkuran::dari($ukuran) !== GolonganUkuran::CUP) {
            return false;
        }

        return mb_strtolower(trim((string) $ukuran)) !== 'hot';
    }

    /** @throws ApiException kode `opsi_tidak_tersedia` */
    public static function pastikanBoleh(?string $ukuran, ?string $sugar, ?string $ice, string $labelMenu): void
    {
        if ($sugar !== null && ! self::bisaPilihSugar($ukuran)) {
            throw new ApiException(
                'opsi_tidak_tersedia',
                "{$labelMenu} tidak bisa dipilih level sugar-nya, ".self::alasanSugar().'.',
                422,
            );
        }

        if ($ice !== null && ! self::bisaPilihIce($ukuran)) {
            throw new ApiException(
                'opsi_tidak_tersedia',
                "{$labelMenu} tidak bisa dipilih level ice-nya, ".self::alasanIce($ukuran).'.',
                422,
            );
        }
    }

    private static function alasanSugar(): string
    {
        return 'menu ini bukan minuman yang bisa diatur takarannya';
    }

    private static function alasanIce(?string $ukuran): string
    {
        return match (GolonganUkuran::dari($ukuran)) {
            GolonganUkuran::CUP => 'ini minuman panas, jadi es tidak relevan',
            GolonganUkuran::BOTOL => 'kemasan botol tertutup, takaran esnya tidak bisa diatur',
            default => self::alasanSugar(),
        };
    }

    /** Label lengkap untuk nota/tiket barista, mis. `Less Gula Kelapa`. */
    public static function labelSugar(?string $kode, ?string $rasa = null): ?string
    {
        if ($kode === null) {
            return null;
        }

        $aksi = self::SUGAR[$kode] ?? null;
        if ($aksi === null) {
            return null;
        }

        return $rasa === null ? $aksi : $aksi.' '.self::pemanis($rasa);
    }

    public static function labelIce(?string $kode): ?string
    {
        return $kode === null ? null : (self::ICE[$kode] ?? null);
    }

    /**
     * @param  array<string, string>  $peta
     * @return list<array{kode: string, label: string}>
     */
    private static function daftar(array $peta): array
    {
        $hasil = [];
        foreach ($peta as $kode => $label) {
            $hasil[] = ['kode' => $kode, 'label' => $label];
        }

        return $hasil;
    }
}
