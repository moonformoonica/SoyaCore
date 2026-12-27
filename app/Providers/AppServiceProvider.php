<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        $tooMany = static fn (Request $request, array $headers) => response()->json([
            'error' => 'terlalu_banyak_percobaan',
            'message' => 'Terlalu banyak percobaan login. Silakan coba lagi nanti.',
        ], 429, $headers);

        RateLimiter::for('login', static function (Request $request) use ($tooMany) {
            $email = Str::transliterate(Str::lower(trim((string) $request->input('email', ''))));
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($email.'|'.$ip)->response($tooMany),
                Limit::perMinute(20)->by('login_ip|'.$ip)->response($tooMany),
            ];
        });
    }
}
