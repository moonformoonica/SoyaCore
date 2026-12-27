<?php

namespace App\Support;

use App\Models\KatalogRedeem;

/**
 * Katalog redeem poin: struktur bawaan di kode + override manager di `katalog_redeem`.
 * Nilai acuan 1 poin = Rp 50 (rate earn Rp 1.000/poin = 5% omzet).
 */
class LoyaltyRedemptionCatalog
{
    /** @return array<string, array<string, mixed>> */
    public static function defaults(): array
    {
        return [
            'diskon_10' => [
                'label' => 'Diskon 10%',
                'poin' => 100,
                'tipe' => 'diskon',
                'persen' => 10,
                'min_subtotal' => 25000,
                'maks_potongan' => 5000,
            ],
            'diskon_20' => [
                'label' => 'Diskon 20%',
                'poin' => 200,
                'tipe' => 'diskon',
                'persen' => 20,
                'min_subtotal' => 25000,
                'maks_potongan' => 10000,
            ],
            'diskon_30' => [
                'label' => 'Diskon 30%',
                'poin' => 300,
                'tipe' => 'diskon',
                'persen' => 30,
                'min_subtotal' => 25000,
                'maks_potongan' => 15000,
            ],
            'diskon_50' => [
                'label' => 'Diskon 50% (Khusus)',
                'poin' => 500,
                'tipe' => 'diskon',
                'persen' => 50,
                'min_subtotal' => 25000,
                'maks_potongan' => 25000,
            ],
            'gratis_original' => [
                'label' => 'Gratis Original',
                'poin' => 350, // Rp 17.000 -> 340 poin, dibulatkan ke atas
                'tipe' => 'gratis_menu',
                'kategori' => 'Soya Signature',
                'menu' => 'Original',
                'ukuran' => ['Reguler', 'Regular', 'Hot'],
            ],
            'gratis_coffee_kopi' => [
                'label' => 'Gratis Coffee Kopi',
                'poin' => 450, // Rp 21.000 -> 420 poin, dibulatkan ke atas
                'tipe' => 'gratis_menu',
                'kategori' => 'Soya Coffee',
                'menu' => 'Coffee Kopi',
                'ukuran' => ['Reguler', 'Regular', 'Hot'],
            ],
            'gratis_honey_lemon' => [
                'label' => 'Gratis Honey Lemon',
                'poin' => 400, // Rp 20.000 tepat di V = Rp 50
                'tipe' => 'gratis_menu',
                'kategori' => 'Soya Tropical',
                'menu' => 'Honey Lemon',
                'ukuran' => ['Reguler', 'Regular'],
            ],
            'gratis_mango_monggo' => [
                'label' => 'Gratis Mango Monggo',
                'poin' => 400, // Rp 20.000 tepat di V = Rp 50
                'tipe' => 'gratis_menu',
                'kategori' => 'Soya Tropical',
                'menu' => 'Mango Monggo',
                'ukuran' => ['Reguler', 'Regular'],
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $baris = KatalogRedeem::query()->get()->keyBy('kode');

        $katalog = [];

        foreach (self::defaults() as $kode => $item) {
            $override = $baris->get($kode);

            $katalog[$kode] = [
                ...$item,
                'kode' => $kode,
                'bawaan' => true,
                'poin' => $override?->poin ?? $item['poin'],
                'poin_default' => $item['poin'],
                'is_active' => $override?->is_active ?? true,
                'maks_potongan' => $override?->maks_potongan ?? $item['maks_potongan'] ?? null,
                'min_subtotal' => $override?->min_subtotal ?? $item['min_subtotal'] ?? 0,
                'diubah_pada' => $override?->updated_at?->toIso8601String(),
            ];
        }

        // Reward kustom manager
        foreach ($baris->where('is_custom', true) as $kode => $row) {
            $katalog[$kode] = self::dariBaris($row);
        }

        return $katalog;
    }

    /** @return array<string, mixed> */
    private static function dariBaris(KatalogRedeem $row): array
    {
        return [
            'kode' => $row->kode,
            'bawaan' => false,
            'label' => (string) $row->label,
            'tipe' => (string) $row->tipe,
            'persen' => $row->persen,
            'kategori' => $row->kategori,
            'menu' => $row->menu,
            'ukuran' => $row->ukuran ?? [],
            'poin' => (int) $row->poin,
            'poin_default' => (int) $row->poin,
            'is_active' => (bool) $row->is_active,
            'maks_potongan' => $row->maks_potongan,
            'min_subtotal' => $row->min_subtotal ?? 0,
            'diubah_pada' => $row->updated_at?->toIso8601String(),
        ];
    }

    public static function bawaan(string $kode): bool
    {
        return array_key_exists($kode, self::defaults());
    }

    /** @return array<string, mixed>|null Item nonaktif tetap dikembalikan. */
    public static function find(string $kode): ?array
    {
        return self::all()[$kode] ?? null;
    }

    /** @return list<string> */
    public static function kodeTersedia(): array
    {
        return array_keys(self::all());
    }
}
