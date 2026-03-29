<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('license-verify', function (Request $request) {
            $max = (int) config('license.verify_max_attempts_per_minute', 30);

            return Limit::perMinute($max)->by($request->ip());
        });

        RateLimiter::for('license-generate', function (Request $request) {
            $max = (int) config('license.generate_max_attempts_per_minute', 20);

            return Limit::perMinute($max)->by($request->ip());
        });

        RateLimiter::for('license-heartbeat', function (Request $request) {
            $max = (int) config('license.heartbeat_max_attempts_per_minute', 60);

            return Limit::perMinute($max)->by($request->ip());
        });
    }
}
