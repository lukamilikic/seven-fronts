<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Slows password guessing per account without locking out a whole household.
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);
        // Every message can wake up to six people.
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(20)->by($request->user()->id));
        // Anyone can play the demo, and every turn runs the resolver a few times.
        RateLimiter::for('demo', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        // People showing the demo to a group share one address, so visitors get more room.
        RateLimiter::for('feedback', fn (Request $request) => $request->user()
            ? Limit::perHour(10)->by($request->user()->id)
            : Limit::perHour(30)->by($request->ip()));
    }
}
