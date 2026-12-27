<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

class DashboardCache
{
    private const GENERATION_KEY = 'dashboard:cache-generation';

    public static function generation(): int
    {
        return (int) Cache::get(self::GENERATION_KEY, 0);
    }

    public static function invalidate(): void
    {
        Cache::add(self::GENERATION_KEY, 0);
        Cache::increment(self::GENERATION_KEY);
    }
}
