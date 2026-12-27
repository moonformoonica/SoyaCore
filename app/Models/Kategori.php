<?php

namespace App\Models;

use App\Http\Controllers\MenuController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * @property int $id
 * @property string $nama
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read Collection<int, Menu> $menu
 */
class Kategori extends Model
{
    protected $table = 'kategori';

    protected $fillable = [
        'nama',
    ];

    protected static function booted(): void
    {
        $lupaKatalog = static fn () => Cache::forget(MenuController::KATALOG_CACHE_KEY);
        static::saved($lupaKatalog);
        static::deleted($lupaKatalog);
    }

    public function menu(): HasMany
    {
        return $this->hasMany(Menu::class, 'kategori_id');
    }
}
