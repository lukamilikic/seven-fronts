<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\User;
use App\Services\Deadlines;
use App\Services\Lobby;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\GameTestCase;

class PhaseTest extends GameTestCase
{
    use RefreshDatabase;

    private const ALL = ['US', 'SU', 'JP', 'IT', 'DE', 'GB', 'FR'];

    public function test_saved_orders_count_at_the_deadline_without_ready(): void
    {
        $game = $this->startedGame();
        $this->save($game, 'DE', [['at' => 'BER', 'action' => 'move', 'to' => 'POL']]);
        $old = $this->expire($game);

        $this->assertNotNull($old->resolved_at);
        $new = $this->phase($game);
        $this->assertSame(2, $new->number);
        $this->assertSame('autumn', $new->state['season']);
        $units = $this->unitsAt($new);
        $this->assertSame('DE', $units['POL']);
        $this->assertArrayNotHasKey('BER', $units);
        $this->assertCount(21, $units);
        $this->assertTrue($new->deadline_at->equalTo($old->resolved_at->addHours(48)));
    }

    public function test_orders_cannot_be_given_for_another_power(): void
    {
        $game = $this->startedGame();
        $this->save($game, 'FR', [['power' => 'DE', 'at' => 'BER', 'action' => 'move', 'to' => 'POL']]);
        $this->assertArrayNotHasKey('power', $this->phase($game)->submissions()->first()->orders[0]);
        $old = $this->expire($game);
        $this->assertSame('DE', $this->unitsAt($this->phase($game))['BER']);
        $this->assertContains('invalid', array_column($old->results, 'outcome'));
    }

    public function test_the_phase_resolves_early_once_everyone_is_ready(): void
    {
        $game = $this->startedGame();
        $this->holdAll($game, array_slice(self::ALL, 0, 6));
        $this->holdAll($game, ['FR'], ready: false);
        $this->assertSame(1, $this->phase($game)->number);
        $this->holdAll($game, ['FR']);
        $this->assertSame(2, $this->phase($game)->number);
    }

    public function test_an_old_window_does_not_replace_newer_orders_unasked(): void
    {
        $game = $this->startedGame();
        $url = "/phases/{$this->phase($game)->id}/orders";
        $order = fn (string $to) => ['orders' => [['at' => 'BER', 'action' => 'move', 'to' => $to, 'convoy' => false]], 'ready' => false];
        $this->actingAs($this->seat($game, 'DE')->user);
        $seen = fn () => $this->get("/games/{$game->id}")->inertiaProps('mine.version');

        $this->assertSame('', $old = $seen());
        $this->put($url, $order('POL') + ['over' => $old])->assertSessionHasNoErrors();
        $this->put($url, $order('BAV') + ['over' => $old])->assertSessionHasErrors();
        $this->assertSame('POL', $this->phase($game)->submissions()->first()->orders[0]['to']);
        $this->put($url, $order('BAV') + ['over' => $seen()])->assertSessionHasNoErrors();
        $this->assertSame('BAV', $this->phase($game)->submissions()->first()->orders[0]['to']);
    }

    public function test_unmarking_ready_stops_early_resolution(): void
    {
        $game = $this->startedGame();
        $this->holdAll($game, array_slice(self::ALL, 0, 6));
        $this->holdAll($game, ['US'], ready: false);
        $this->holdAll($game, ['FR']);
        $this->assertSame(1, $this->phase($game)->number);
    }

    public function test_a_phase_resolves_only_when_due_and_only_once(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        $this->assertFalse($this->games->resolve($phase->id));
        $this->expire($game);
        $this->assertFalse($this->games->resolve($phase->id));
        $this->assertSame(2, $game->phases()->count());
    }

    public function test_orders_are_refused_after_the_deadline_even_before_resolution(): void
    {
        $game = $this->startedGame();
        $this->travelTo($this->phase($game)->deadline_at);
        $this->assertRefused('This turn is over', fn () => $this->holdAll($game, ['DE']));
        $this->assertRefused('This turn is over', fn () => $this->games->voteDraw($this->seat($game, 'DE')->user, $this->phase($game), true));
    }

    public function test_outsiders_and_malformed_orders_are_refused(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        $hold = [['at' => 'BER', 'action' => 'hold']];
        $this->assertRefused('not in this game', fn () => $this->games->saveOrders(User::factory()->create(), $phase, $hold, false));
        $this->assertRefused('action', fn () => $this->save($game, 'DE', [['at' => 'BER', 'action' => 'build']]));
        $this->assertRefused('duplicate', fn () => $this->save($game, 'DE', [...$hold, ...$hold]));
        $this->assertRefused('orders', fn () => $this->save($game, 'DE', [], ready: true));
    }

    public function test_a_failing_resolver_loses_nothing_and_is_retried(): void
    {
        $game = $this->startedGame();
        $this->save($game, 'DE', [['at' => 'BER', 'action' => 'move', 'to' => 'POL']]);
        $phase = $this->phase($game);
        $this->travelTo($phase->deadline_at->addSecond());

        $works = config('game.resolver');
        config(['game.resolver' => '/bin/false']);
        try {
            $this->games->resolve($phase->id);
            $this->fail('The failure should surface');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Resolver exited with 1', $e->getMessage());
        }
        $this->assertNull($phase->refresh()->resolved_at);
        $this->assertSame(1, $phase->submissions()->count());
        $this->assertSame(0, $this->seat($game, 'FR')->missed_phases);

        config(['game.resolver' => $works]);
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertSame('DE', $this->unitsAt($this->phase($game))['POL']);
    }

    public function test_the_scheduler_leaves_phases_alone_until_they_are_due(): void
    {
        $game = $this->startedGame();
        $this->artisan('schedule:run');
        $this->assertSame(1, $this->phase($game)->number);
        $this->travelTo($this->phase($game)->deadline_at);
        DB::table('heartbeat')->update(['at' => now()->subMinute()]); // it ran every minute until now
        $this->artisan('schedule:run');
        $this->assertSame(2, $this->phase($game)->number);
    }

    public function test_time_lost_to_an_outage_is_given_back(): void
    {
        $game = $this->startedGame();
        $this->artisan('schedule:run');
        $due = $this->phase($game)->deadline_at;

        // Down from an hour before the deadline until an hour after it.
        DB::table('heartbeat')->update(['at' => $due->copy()->subHour()]);
        $this->travelTo($due->copy()->addHour());
        $this->artisan('schedule:run');
        $phase = $this->phase($game);
        $this->assertSame(1, $phase->number);
        $this->assertEquals($due->copy()->addHours(2), $phase->deadline_at);
        $this->assertSame(120, $phase->lost_minutes);
        $this->assertSame(0, $this->seat($game, 'FR')->missed_total);

        $this->artisan('schedule:run'); // only once
        $this->assertEquals($phase->deadline_at, $this->phase($game)->deadline_at);
    }

    public function test_the_players_can_agree_on_more_time(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        $ask = fn (string $power, bool $agree = true) => app(Deadlines::class)->voteTime($this->seat($game, $power)->user, $phase, $agree);
        foreach (['US', 'SU', 'JP', 'IT', 'DE'] as $power) {
            $ask($power);
        }
        $ask('US', false);
        $ask('GB');
        $this->assertSame(['for' => 5, 'of' => 7], app(Deadlines::class)->timeVotes($game, $phase));
        $this->assertEquals($phase->deadline_at, $this->phase($game)->deadline_at);

        // Whoever leaves no longer stands in the way.
        $ask('US');
        $this->games->resign($this->seat($game, 'FR')->user, $game);
        $this->assertEquals($phase->deadline_at->copy()->addDays(3), $this->phase($game)->deadline_at);
        $this->assertSame(0, $phase->timeVotes()->count());

        $phase->update(['extra_days' => 12]);
        $this->assertRefused('any longer', fn () => $ask('US'));
    }

    public function test_retreats_wait_only_for_the_dislodged_player(): void
    {
        $game = $this->position('orders', ['DE army BER', 'DE army VIE', 'FR army POL', 'GB fleet LON'],
            ['BER' => 'DE', 'VIE' => 'DE', 'LON' => 'GB', 'PAR' => 'FR'], 'spring');
        $this->save($game, 'DE', [
            ['at' => 'BER', 'action' => 'move', 'to' => 'POL'],
            ['at' => 'VIE', 'action' => 'support', 'from' => 'BER', 'to' => 'POL'],
        ], ready: true);
        $this->holdAll($game, ['FR', 'GB']);

        $retreat = $this->phase($game);
        $this->assertSame('retreats', $retreat->state['phase']);
        $this->assertEqualsWithDelta(12, now()->diffInHours($retreat->deadline_at), 0.01);
        $this->assertRefused('nothing to decide', fn () => $this->save($game, 'DE', [], ready: true));
        $to = $retreat->state['dislodged'][0]['options'][0];
        $this->save($game, 'FR', [['at' => 'POL', 'action' => 'retreat', 'to' => $to]], ready: true);
        $this->assertSame('orders', $this->phase($game)->state['phase']);
        $this->assertSame('FR', $this->unitsAt($this->phase($game))[$to]);
    }

    public function test_builds_are_made_and_missed_builds_are_waived(): void
    {
        $centers = ['BER' => 'DE', 'HAM' => 'DE', 'PAR' => 'FR', 'AQU' => 'FR'];
        $game = $this->position('builds', ['DE army BER', 'FR army PAR'], $centers);
        $this->save($game, 'DE', [['at' => 'HAM', 'action' => 'build', 'unit' => 'fleet']], ready: true);
        $this->assertSame('builds', $this->phase($game)->state['phase']);
        $this->expire($game);

        $next = $this->phase($game)->state;
        $this->assertSame([1941, 'spring', 'orders'], [$next['year'], $next['season'], $next['phase']]);
        $this->assertSame(['BER' => 'DE', 'PAR' => 'FR', 'HAM' => 'DE'], $this->unitsAt($this->phase($game)));
        $this->assertSame(0, $this->seat($game, 'FR')->missed_phases);
    }

    public function test_eighteen_centers_win_the_game(): void
    {
        $map = json_decode(file_get_contents(config('game.map')), true);
        $centers = array_keys(array_filter($map['provinces'], fn ($p) => $p['center'] ?? false));
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], array_fill_keys(array_slice(array_diff($centers, ['PAR']), 0, 18), 'DE'));
        $this->expire($game);

        $game->refresh();
        $this->assertSame(GameStatus::Won, $game->status);
        $this->assertSame('DE', $game->winner);
        $this->assertNull($game->openPhase);
        $this->assertSame('finished', $game->phases()->latest('number')->first()->state['phase']);
    }

    public function test_a_game_that_rests_on_weekends_does_not_count_them(): void
    {
        $game = $this->startedGame(['weekends_off' => true]);
        $in = function (string $now, int $hours) use ($game) {
            $this->travelTo($now);

            return app(Deadlines::class)->in($game, $hours)->format('D H:i');
        };
        $this->assertSame('Thu 10:00', $in('2027-01-05 10:00', 48)); // a Tuesday
        $this->assertSame('Fri 23:00', $in('2027-01-08 22:00', 1));
        $this->assertSame('Sat 00:00', $in('2027-01-08 22:00', 2)); // the last moment that counts
        $this->assertSame('Mon 10:00', $in('2027-01-08 10:00', 24));
        $this->assertSame('Tue 00:00', $in('2027-01-09 15:00', 24)); // written on the weekend itself
        $this->assertSame('Mon 10:00', $in('2027-01-01 10:00', 24 * 6));
        $game->update(['weekends_off' => false]);
        $this->assertSame('Sat 10:00', $in('2027-01-08 10:00', 24));
        $game->update(['weekends_off' => true]);
        $this->travelTo('2027-01-08 10:00');
        $this->phase($game)->update(['deadline_at' => now()]);
        $this->assertTrue($this->games->resolve($this->phase($game)->id));
        $this->assertSame('Tue 10:00', $this->phase($game)->deadline_at->format('D H:i'));
    }

    public function test_the_weekend_is_the_one_where_the_host_lives(): void
    {
        $game = $this->startedGame(['weekends_off' => true, 'time_zone' => 'America/New_York']);
        $in = function (string $now, int $hours) use ($game) {
            $this->travelTo($now);

            return app(Deadlines::class)->in($game, $hours)->format('D H:i');
        };
        $this->assertSame('Sat 04:00', $in('2027-01-09 02:00', 2)); // still Friday evening there
        $this->assertSame('Tue 02:00', $in('2027-01-09 02:00', 24));
        $this->assertSame('Tue 04:00', $in('2027-03-13 03:00', 26)); // the clocks change on that weekend

        $input = ['name' => 'Zones', 'is_public' => false, 'order_hours' => 24, 'adjust_hours' => 12, 'weekends_off' => true, 'time_zone' => 'Asia/Tokyo'];
        $lobby = app(Lobby::class);
        $host = User::factory()->create();
        $this->assertSame('Asia/Tokyo', $lobby->create($host, $input)->refresh()->time_zone);
        $this->assertSame('Asia/Kolkata', $lobby->create($host, ['time_zone' => 'Asia/Calcutta'] + $input)->refresh()->time_zone); // as Chrome still calls it
        $this->assertSame('UTC', $lobby->create($host, ['time_zone' => 'Mars/Olympus'] + $input)->refresh()->time_zone);
        // It would give away something about a host whose name is hidden.
        $this->assertSame('UTC', $lobby->create($host, ['anonymous' => true] + $input)->refresh()->time_zone);
    }

    public function test_time_that_is_added_skips_the_weekend_too(): void
    {
        $game = $this->startedGame(['weekends_off' => true]);
        $phase = $this->phase($game);
        $due = fn () => $phase->refresh()->deadline_at->format('D H:i');
        $this->travelTo('2027-01-07 10:00');
        $phase->update(['deadline_at' => '2027-01-07 23:00']); // a Thursday
        $game->seats->each(fn ($seat) => app(Deadlines::class)->voteTime($seat->user, $phase, true));
        $this->assertSame('Tue 23:00', $due());

        // Down from Friday evening to early on Monday: three hours of this game's time.
        $phase->update(['deadline_at' => '2027-01-15 22:30']);
        $this->travelTo('2027-01-18 01:00');
        app(Deadlines::class)->giveBack(CarbonImmutable::parse('2027-01-15 22:00'));
        $this->assertSame(['Mon 01:30', 180], [$due(), $phase->lost_minutes]);
        // Down only while nothing counted.
        $phase->update(['deadline_at' => '2027-01-25 08:00']);
        $this->travelTo('2027-01-24 12:00');
        app(Deadlines::class)->giveBack(CarbonImmutable::parse('2027-01-23 12:00'));
        $this->assertSame('Mon 08:00', $due());
    }
}
