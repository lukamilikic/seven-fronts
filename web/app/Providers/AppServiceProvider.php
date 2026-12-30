<?php

namespace App\Providers;

use App\Models\Phase;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($proxies = config('game.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }
        // A monitor that watches /up learns that turns have stopped, not only that the site has.
        Event::listen(function (DiagnosingHealth $event) {
            $overdue = Phase::whereNull('resolved_at')->where('deadline_at', '<', now()->subMinutes(5))->count();
            if ($overdue) {
                throw new RuntimeException("$overdue phases are overdue. Are the queue worker and the scheduler running?");
            }
        });
        // Slows password guessing per account without locking out a whole household.
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);
        // Every message can wake up to six people.
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(20)->by($request->user()->id));
        RateLimiter::for('mail', fn (Request $request) => Limit::perHour(5)->by($request->user()->id));
        // Anyone can play the demo, and every turn runs the resolver a few times.
        RateLimiter::for('demo', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        // People showing the demo to a group share one address, so visitors get more room.
        RateLimiter::for('feedback', fn (Request $request) => $request->user()
            ? Limit::perHour(10)->by($request->user()->id)
            : Limit::perHour(30)->by($request->ip()));
    }
}
