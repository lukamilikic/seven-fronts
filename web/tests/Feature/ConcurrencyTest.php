<?php

namespace Tests\Feature;

use App\Jobs\ResolvePhase;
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
}
