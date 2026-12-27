<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMenuRequest;
use App\Http\Requests\UpdateMenuRequest;
use App\Http\Resources\MenuResource;
use App\Models\Kategori;
use App\Models\Menu;
use App\Support\GolonganUkuran;
use App\Support\OpsiMinuman;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;

class MenuController extends Controller
{
    public const KATALOG_CACHE_KEY = 'katalog_publik_v2';

    /**
     * Katalog publik SoyaScan.
     */
    public function katalog(): JsonResponse
    {
        $payload = Cache::remember(self::KATALOG_CACHE_KEY, 300, function () {
            $kategori = Kategori::with([
                'menu' => fn ($q) => $q->where('is_active', true)->orderBy('nama'),
            ])->orderBy('nama')->get();

            // Simpan sebagai array polos (`->all()`), bukan Collection:
            // config/cache.php memakai `'serializable_classes' => false`.
            return [
                'kategori' => $kategori
                    ->filter(fn ($k) => $k->menu->isNotEmpty())
                    ->values()
                    ->map(fn ($k) => [
                        'id' => $k->id,
                        'nama' => $k->nama,
                        'menu' => $this->urutkanUkuran($k->menu)->map(fn ($m) => [
                            'id' => $m->id,
                            'nama' => $m->nama,
                            'rasa' => $m->rasa,
                            'ukuran' => $m->ukuran,
                            'harga' => $m->harga,
                            // Frontend cukup membaca golongan + flag; ia tidak perlu
                            // tahu ukuran mana termasuk apa, dan tidak boleh
                            // menebaknya dari string.
                            'golongan_ukuran' => GolonganUkuran::dari($m->ukuran),
                            'bisa_pilih_sugar' => OpsiMinuman::bisaPilihSugar($m->ukuran),
                            'bisa_pilih_ice' => OpsiMinuman::bisaPilihIce($m->ukuran),
                            'pemanis' => OpsiMinuman::keteranganPemanis($m->rasa),
                        ])->values()->all(),
                    ])->all(),
                'meta' => [
                    'opsi_sugar' => OpsiMinuman::daftarSugar(),
                    'opsi_ice' => OpsiMinuman::daftarIce(),
                    'pemanis_bawaan' => OpsiMinuman::JENIS_GULA,
                    'golongan_ukuran' => GolonganUkuran::semua(),
                ],
            ];
        });

        return response()->json($payload);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Menu::with('kategori');

        if ($request->filled('kategori_id')) {
            $query->where('kategori_id', $request->query('kategori_id'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $menu = $this->urutkanUkuran($query->orderBy('nama')->orderBy('rasa')->get());

        if ($request->filled('golongan')) {
            $golongan = (string) $request->query('golongan');
            $menu = $menu->filter(fn (Menu $m) => GolonganUkuran::dari($m->ukuran) === $golongan)->values();
        }

        return MenuResource::collection($menu);
    }

    public function store(StoreMenuRequest $request): MenuResource
    {
        $menu = Menu::create($request->validated());

        return new MenuResource($menu->load('kategori'));
    }

    public function show(Menu $menu): MenuResource
    {
        return new MenuResource($menu->load('kategori'));
    }

    public function update(UpdateMenuRequest $request, Menu $menu): MenuResource
    {
        $menu->update($request->validated());

        return new MenuResource($menu->load('kategori'));
    }

    public function destroy(Menu $menu): JsonResponse
    {
        // Menu yang sudah dipakai transaksi dinonaktifkan demi histori & FK.
        if ($menu->detailTransaksi()->exists()) {
            $menu->update(['is_active' => false]);

            return response()->json([
                'message' => 'Menu pernah dipakai transaksi, jadi dinonaktifkan (bukan dihapus permanen).',
            ]);
        }

        $menu->delete();

        return response()->json(['message' => 'Menu berhasil dihapus.']);
    }

    /**
     * Urutkan berdasarkan ukuran kemasan (Hot -> 1000ml), bukan alfabetis.
     *
     * @param  Collection<int, Menu>  $menu
     * @return Collection<int, Menu>
     */
    private function urutkanUkuran(Collection $menu): Collection
    {
        return $menu->sortBy(fn (Menu $m) => GolonganUkuran::urutan($m->ukuran))->values();
    }
}
