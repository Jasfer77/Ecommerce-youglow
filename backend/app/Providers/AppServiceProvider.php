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
        RateLimiter::for('portal-login', function (Request $request) {
            $portal = $request->header('X-YG-Portal') === 'admin' ? 'admin' : 'customer';
            $email = strtolower(trim((string) $request->input('email')));
            $visitor = $request->ip() ?: 'unknown';

            return Limit::perMinute(5)
                ->by(hash('sha256', $portal.'|'.$email.'|'.$visitor))
                ->after(fn ($response) => $response->getStatusCode() >= 400);
        });
    }
}
