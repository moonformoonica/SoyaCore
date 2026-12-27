<?php

namespace App\Models\Concerns;

use App\Support\DashboardCache;

trait InvalidatesDashboardCache
{
    protected static function bootInvalidatesDashboardCache(): void
    {
        static::saved(static fn () => DashboardCache::invalidate());
        static::deleted(static fn () => DashboardCache::invalidate());
    }
}
