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
        RateLimiter::for('admin-login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('comments', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('reactions', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('livekit-tokens', fn (Request $request) => Limit::perMinute(12)->by(($request->user()?->id ? 'admin:'.$request->user()->id : 'public:'.$request->ip())));
    }
}
