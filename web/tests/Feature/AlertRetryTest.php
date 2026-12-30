<?php

namespace Tests\Feature;

use App\Jobs\SendAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\GameTestCase;

/** With the real queue, because trying again is the queue's work. */
class AlertRetryTest extends GameTestCase
{
    use RefreshDatabase;

    public function test_a_mail_server_that_is_down_for_a_moment_costs_nobody_their_alert(): void
    {
        $game = $this->startedGame();
        $server = new class extends AbstractTransport
        {
            public bool $down = true;

            public int $taken = 0;

            protected function doSend(SentMessage $message): void
            {
                throw_if($this->down, new TransportException('Connection refused'));
                $this->taken++;
            }

            public function __toString(): string
            {
                return 'moody';
            }
        };
        Mail::extend('moody', fn () => $server);
        config(['mail.mailers.moody' => ['transport' => 'moody'], 'mail.default' => 'moody']);
        DB::table('jobs')->delete();
        SendAlert::dispatch('turn', $this->seat($game, 'DE')->id, $this->phase($game)->id)->onConnection('database');
        $work = fn () => $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'alerts', '--once' => true])->run();

        $work();
        $this->assertSame([0, 1, 0], [$server->taken, DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
        $server->down = false;
        $work(); // too early
        $this->assertSame(0, $server->taken);
        $this->travel(61)->seconds();
        $work();
        $this->assertSame([1, 0], [$server->taken, DB::table('jobs')->count()]);
    }
}
