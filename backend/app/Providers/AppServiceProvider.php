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
        //
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(20)->by('login-ip:' . $request->ip()),
                Limit::perMinute(5)->by('login-email:' . hash('sha256', $email)),
            ];
        });

        RateLimiter::for('register', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perHour(10)->by('register-ip:' . $request->ip()),
                Limit::perDay(3)->by('register-email:' . hash('sha256', $email)),
            ];
        });
    }
}
