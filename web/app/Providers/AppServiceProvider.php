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
    /** What makes this server unfit for the public, if anything. */
    public static function unsafe(): ?string
    {
        return match (true) {
            config('app.debug') => 'APP_DEBUG is on, so errors would show passwords and code to visitors.',
            in_array(config('broadcasting.connections.reverb.secret'), [null, '', 'local-secret'], true) => 'REVERB_APP_SECRET is missing or still the example, so anyone could listen in on live updates.',
            default => null,
        };
    }

    public function boot(): void
    {
        // Better no site than one that gives away its players.
        if ($this->app->isProduction() && ! $this->app->runningInConsole() && $problem = self::unsafe()) {
            throw new RuntimeException("$problem See \"Put it on a server\" in the README.");
        }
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
        // Drafts save themselves, so this leaves room for someone who changes their mind every second.
        RateLimiter::for('game', fn (Request $request) => Limit::perMinute(120)->by($request->user()->id));
        RateLimiter::for('mail', fn (Request $request) => Limit::perHour(5)->by($request->user()->id));
        // Anyone can play the demo, and every turn runs the resolver a few times.
        RateLimiter::for('demo', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        // People showing the demo to a group share one address, so visitors get more room.
        RateLimiter::for('feedback', fn (Request $request) => $request->user()
            ? Limit::perHour(10)->by($request->user()->id)
            : Limit::perHour(30)->by($request->ip()));
    }
}
