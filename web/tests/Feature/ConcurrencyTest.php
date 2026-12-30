<?php

namespace Tests\Feature;

use App\Jobs\ResolvePhase;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Tests\GameTestCase;

/** Uses real worker processes, so it cannot run inside one test transaction. */
class ConcurrencyTest extends GameTestCase
{
    use DatabaseMigrations;

    public function test_workers_racing_for_one_phase_resolve_it_once(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        $phase->update(['deadline_at' => now()->subMinute()]);
        for ($i = 0; $i < 4; $i++) {
            ResolvePhase::dispatch($phase->id)->onConnection('database');
        }

        // A slow resolver that logs each call keeps the workers overlapping.
        $log = tempnam(sys_get_temp_dir(), 'calls');
        $slow = tempnam(sys_get_temp_dir(), 'slow');
        file_put_contents($slow, "#!/bin/sh\necho call >> $log\nsleep 2\nexec ".config('game.resolver')."\n");
        chmod($slow, 0755);
        try {
            $results = Process::pool(function (Pool $pool) use ($slow) {
                for ($i = 0; $i < 4; $i++) {
                    $pool->path(base_path())->env(['RESOLVER_PATH' => $slow])
                        ->command(['php', 'artisan', 'queue:work', 'database', '--queue=turns', '--stop-when-empty', '--tries=1']);
                }
            })->start()->wait();

            foreach ($results as $result) {
                $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
            }
            $this->assertSame("call\n", file_get_contents($log));
        } finally {
            unlink($log);
            unlink($slow);
        }
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame([1, 2], $game->phases()->orderBy('number')->pluck('number')->all());
    }

    public function test_two_people_cannot_take_the_same_seat(): void
    {
        $game = $this->startedGame();
        $seat = $this->seat($game, 'FR');
        $seat->update(['flagged_at' => now()]);
        $people = User::factory()->count(4)->create();
        $results = Process::pool(function (Pool $pool) use ($people, $seat) {
            foreach ($people as $user) {
                $pool->path(base_path())->command(['php', 'artisan', 'tinker', '--execute',
                    'try { app(App\Services\GameService::class)->takeSeat(App\Models\User::find('.$user->id.'), App\Models\Seat::find('.$seat->id.')); echo "taken"; } catch (Illuminate\Validation\ValidationException $e) { echo "refused"; }']);
            }
        })->start()->wait();

        $answers = collect($results)->map(fn ($r) => trim($r->output()))->sort()->values()->all();
        $this->assertSame(['refused', 'refused', 'refused', 'taken'], $answers);
        $this->assertContains($seat->refresh()->user_id, $people->pluck('id'));
        $this->assertSame(1, $game->seats()->whereIn('user_id', $people->pluck('id'))->count());
    }

    public function test_orders_changed_while_the_turn_is_being_opened_are_refused(): void
    {
        $game = $this->startedGame();
        $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB', 'FR']);
        $phase = $game->phases()->first();
        $game->phases()->where('number', 2)->delete();
        $phase->update(['resolved_at' => null, 'results' => null]);
        ResolvePhase::dispatch($phase->id)->onConnection('database');

        $slow = tempnam(sys_get_temp_dir(), 'slow');
        file_put_contents($slow, "#!/bin/sh\ntouch $slow.on\nsleep 2\nexec ".config('game.resolver')."\n");
        chmod($slow, 0755);
        $worker = Process::path(base_path())->env(['RESOLVER_PATH' => $slow])->start(['php', 'artisan', 'queue:work', 'database', '--queue=turns', '--once', '--tries=1']);
        for ($i = 0; $i < 100 && ! file_exists("$slow.on"); $i++) {
            usleep(100_000);
        }
        $this->assertRefused('This turn is over', fn () => $this->games->saveOrders($this->seat($game, 'FR')->user, $phase, [['at' => 'PAR', 'action' => 'hold']], false));
        $this->assertTrue($worker->wait()->successful());
        unlink($slow);
        unlink("$slow.on");
        $this->assertTrue($phase->submissions()->where('seat_id', $this->seat($game, 'FR')->id)->first()->ready);
        $this->assertSame(2, $this->phase($game)->number);
    }
}
