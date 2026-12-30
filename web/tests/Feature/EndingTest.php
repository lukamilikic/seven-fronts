<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\User;
use App\Services\Resolver;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

/** How games end besides 18 centers and a vote, and how players come and go. */
class EndingTest extends GameTestCase
{
    use RefreshDatabase;

    private function yearEnds(Game $game, array $state = []): void
    {
        $phase = $this->phase($game);
        $phase->update(['state' => $state + ['season' => 'autumn'] + $phase->state]);
        $this->expire($game);
    }

    public function test_the_leader_wins_after_the_last_year(): void
    {
        $game = $this->startedGame(['last_year' => 1943]);
        $this->yearEnds($game, ['year' => 1942]);
        $this->assertSame(GameStatus::Active, $game->refresh()->status);

        $this->yearEnds($game, ['year' => 1943, 'centers' => ['MOR' => 'FR'] + $this->phase($game)->state['centers']]);
        $this->assertSame([GameStatus::Won, 'FR'], [$game->refresh()->status, $game->winner]); // one center more than the others
        $final = $game->phases()->latest('number')->first();
        $this->assertSame(['finished', 1943, 'FR'], [$final->state['phase'], $final->state['year'], $final->state['winner']]);
        $this->assertSame(1, $final->number - $game->phases()->whereNotNull('results')->max('number'));
    }

    public function test_a_last_year_drawn_at_random_stays_secret_until_the_end(): void
    {
        $host = User::factory()->create();
        $this->actingAs($host)->post('/games', ['name' => 'Secret', 'is_public' => false, 'order_hours' => 24, 'adjust_hours' => 12, 'last_year' => 'drawn'])->assertRedirect();
        $game = Game::latest('id')->first();
        $this->assertTrue($game->last_year_drawn);
        $this->assertContains($game->last_year, range(1945, 1950));
        $this->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->where('game.lastYear', 'drawn'));
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('mine.rows.0.terms.last_year', 'drawn'));
        $game->update(['status' => GameStatus::Ended]);
        $this->assertSame($game->last_year, $game->knownLastYear());
    }

    public function test_leaders_who_are_tied_after_the_last_year_draw(): void
    {
        $game = $this->startedGame(['last_year' => 1943]);
        $this->yearEnds($game, ['year' => 1943, 'centers' => ['BER' => 'DE', 'PAR' => 'FR'], 'units' => [['power' => 'DE', 'type' => 'army', 'at' => 'BER'], ['power' => 'FR', 'type' => 'army', 'at' => 'PAR']]]);
        $this->assertSame([GameStatus::Drawn, null, ['DE', 'FR']], [$game->refresh()->status, $game->winner, $game->sharers]);
    }

    public function test_only_the_tied_leaders_share_that_draw(): void
    {
        $game = $this->startedGame(['last_year' => 1943]);
        $army = fn (string $power, string $at) => ['power' => $power, 'type' => 'army', 'at' => $at];
        $this->yearEnds($game, ['year' => 1943, 'centers' => ['BER' => 'DE', 'HAM' => 'DE', 'PAR' => 'FR', 'AQU' => 'FR', 'MIL' => 'IT'], 'units' => [$army('DE', 'BER'), $army('FR', 'PAR'), $army('IT', 'MIL')]]);
        $this->assertSame([GameStatus::Drawn, ['DE', 'FR']], [$game->refresh()->status, $game->sharers]);
        foreach (['DE' => 'drew', 'IT' => 'survived', 'GB' => 'eliminated'] as $power => $result) {
            $this->actingAs($user = $this->seat($game, $power)->user)->get('/players/'.rawurlencode($user->name))->assertInertia(fn (Page $page) => $page->where('games.0.result', $result));
        }
    }

    public function test_a_tie_after_the_last_year_goes_to_whoever_is_still_there(): void
    {
        $game = $this->startedGame(['last_year' => 1943]);
        $this->seat($game, 'FR')->update(['flagged_at' => now()]);
        $this->yearEnds($game, ['year' => 1943, 'centers' => ['BER' => 'DE', 'PAR' => 'FR'], 'units' => [['power' => 'DE', 'type' => 'army', 'at' => 'BER'], ['power' => 'FR', 'type' => 'army', 'at' => 'PAR']]]);
        $this->assertSame([GameStatus::Won, 'DE'], [$game->refresh()->status, $game->winner]);
    }

    public function test_giving_up_can_complete_a_draw_that_everyone_else_wants(): void
    {
        $game = $this->startedGame();
        foreach (['US', 'SU', 'JP', 'IT', 'DE', 'GB'] as $power) {
            $this->games->voteDraw($this->seat($game, $power)->user, $this->phase($game), true);
        }
        $this->assertSame(GameStatus::Active, $game->refresh()->status);
        $this->games->resign($quitter = $this->seat($game, 'FR')->user, $game);
        $this->assertSame([GameStatus::Drawn, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']], [$game->refresh()->status, $game->sharers]);
        $this->actingAs($quitter)->get('/players/'.rawurlencode($quitter->name))->assertInertia(fn (Page $page) => $page->where('left', 1)->where('games.0.result', 'survived'));
    }

    public function test_names_can_stay_hidden_until_the_end(): void
    {
        $game = $this->startedGame(['anonymous' => true]);
        $name = $this->seat($game, 'FR')->user->name;
        $page = $this->actingAs($this->seat($game, 'DE')->user)->get("/games/{$game->id}");
        $this->assertStringNotContainsString($name, $page->getContent());
        $game->update(['status' => GameStatus::Drawn]);
        $this->assertStringContainsString($name, $this->get("/games/{$game->id}")->getContent());
    }

    public function test_the_order_of_the_seats_does_not_tell_who_joined_first(): void
    {
        $game = $this->startedGame(['anonymous' => true]);
        $powers = array_keys(app(Resolver::class)->map()['powers']);
        $this->assertSame($powers, $game->seats()->orderBy('id')->pluck('power')->all());
        $this->assertSame(7, $game->seats()->distinct()->count('user_id'));
        $this->assertTrue($game->seats()->where('user_id', $game->host_id)->exists());
    }

    public function test_the_page_for_a_missing_player_knows_who_is_looking(): void
    {
        $this->actingAs($user = User::factory()->create())->get('/players/Nobody')->assertNotFound()
            ->assertInertia(fn (Page $page) => $page->component('Error')->where('user.name', $user->name));
    }

    public function test_guests_of_a_cancelled_game_are_told(): void
    {
        $this->actingAs(User::factory()->create())->get('/games/999999')->assertRedirect('/')->assertSessionHas('status');
        $this->get('/no/such/page')->assertNotFound()->assertInertia(fn (Page $page) => $page->component('Error')->where('code', 404));
    }

    public function test_three_years_without_a_change_are_a_draw(): void
    {
        $game = $this->startedGame();
        $phases = 0;
        while ($game->refresh()->status === GameStatus::Active && $phases++ < 30) {
            $this->expire($game); // everyone holds, so nothing ever changes hands
        }
        $this->assertSame(GameStatus::Drawn, $game->status);
        $final = $game->phases()->latest('number')->first();
        $this->assertSame([1941, 'finished'], [$final->state['year'], $final->state['phase']]);
        $this->actingAs($this->seat($game, 'DE')->user)->put("/games/{$game->id}/seen", ['up_to' => 99]);
        $this->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->has('years', 4)->where('years.3.year', 1941)->where('game.status', 'drawn'));
    }

    public function test_the_same_players_can_play_again(): void
    {
        $game = $this->startedGame(['last_year' => 1946]);
        [$first, $second] = $game->seats->map->user->all();
        $this->assertRefused('not over', fn () => $this->lobbies->rematch($first, $game));
        $game->update(['status' => GameStatus::Drawn]);
        $this->assertRefused('not in this game', fn () => $this->lobbies->rematch(User::factory()->create(), $game));

        $next = $this->lobbies->rematch($first, $game);
        $this->assertSame($next->id, $this->lobbies->rematch($second, $game->refresh())->id);
        $this->assertSame($next->id, $this->lobbies->rematch($second, $game->refresh())->id);
        $this->assertSame([2, 1946, false], [$next->seats()->count(), $next->last_year, $next->is_public]);
    }

    public function test_a_guest_leaves_the_lobby_and_a_host_closes_it(): void
    {
        $game = $this->lobby();
        $this->lobbies->join($guest = User::factory()->create(), $game);
        $this->actingAs($guest)->post("/games/{$game->id}/leave")->assertRedirect('/');
        $this->assertSame(1, $game->seats()->count());
        $this->actingAs(User::find($game->host_id))->post("/games/{$game->id}/leave");
        $this->assertDatabaseCount('games', 0);

        $running = $this->startedGame();
        $this->assertRefused('already started', fn () => $this->lobbies->leave($this->seat($running, 'DE')->user, $running));
    }

    public function test_giving_up_opens_the_seat_at_once(): void
    {
        $game = $this->startedGame();
        $quitter = $this->seat($game, 'FR')->user;
        $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']);
        $this->assertSame(1, $this->phase($game)->number);
        $this->actingAs($quitter)->post("/games/{$game->id}/resign")->assertSessionHasNoErrors();
        $this->assertSame(2, $this->phase($game)->number); // nobody waits for the one who left

        $this->lobbies->takeSeat(User::factory()->create(), $this->seat($game, 'FR'));
        $this->assertSame(1, $quitter->refresh()->seats_left);
    }

    public function test_the_record_counts_finished_games_against_people(): void
    {
        $user = User::factory()->create(['name' => 'Ada L.']);
        $results = [];
        foreach (['won', 'led', 'drew', 'eliminated', 'survived', 'private', 'practice'] as $result) {
            $game = $this->startedGame(['name' => "Game $result", 'is_public' => $result !== 'private']);
            $seat = $this->seat($game, 'DE');
            $seat->update(['user_id' => $user->id]);
            $game->update(match ($result) {
                'drew', 'private', 'practice' => ['status' => GameStatus::Drawn],
                default => ['status' => GameStatus::Won, 'winner' => in_array($result, ['won', 'led'], true) ? 'DE' : 'FR'],
            });
            if ($result === 'won') { // with fewer than 18 it is only a lead
                $centers = array_keys(array_filter(app(Resolver::class)->map()['provinces'], fn (array $p) => $p['center'] ?? false));
                $game->openPhase->update(['state' => ['centers' => array_fill_keys(array_slice($centers, 0, 18), 'DE')] + $game->openPhase->state]);
            }
            if ($result === 'eliminated') {
                $game->openPhase->update(['state' => ['units' => [], 'centers' => ['PAR' => 'FR']] + $game->openPhase->state]);
            }
            if ($result === 'practice') {
                $game->seats()->whereKeyNot($seat->id)->update(['user_id' => null]);
            }
            $results[] = $result;
        }
        $this->actingAs(User::factory()->create())->get('/players/Ada%20L.')->assertInertia(fn (Page $page) => $page->component('Player')
            ->where('record', ['led' => 1, 'won' => 1, 'drew' => 2, 'survived' => 1, 'eliminated' => 1])->has('games', 6)->missing('email')
            ->where('games.0.name', 'Private game')->where('games.0.id', null));
    }

    public function test_public_games_need_a_confirmed_address(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $game = $this->lobby();
        $settings = ['name' => 'Mine', 'order_hours' => 24, 'adjust_hours' => 12];
        $this->assertRefused('Confirm your email', fn () => $this->lobbies->join($user, $game));
        $this->assertRefused('Confirm your email', fn () => $this->lobbies->create($user, $settings + ['is_public' => true]));
        $this->lobbies->create($user, $settings + ['is_public' => false]);

        $this->actingAs($user)->post('/verify-email');
        Notification::assertSentTo($user, VerifyEmail::class, function ($mail) use ($user) {
            $this->get($mail->toMail($user)->actionUrl)->assertRedirect('/');

            return true;
        });
        $this->lobbies->join($user->refresh(), $game);
        $this->assertSame(2, $game->seats()->count());
    }

    public function test_a_report_shows_the_owner_who_shares_an_address(): void
    {
        $game = $this->startedGame();
        [$a, $b, $c] = $game->seats->map->user->all();
        $a->forceFill(['address_hash' => 'same'])->save();
        $b->forceFill(['address_hash' => 'same'])->save();
        $this->actingAs(User::factory()->create())->post('/feedback', ['body' => 'x', 'game_id' => $game->id])->assertNotFound();
        $this->actingAs($c)->post('/feedback', ['body' => 'These two are one person', 'game_id' => $game->id])->assertSessionHasNoErrors();
        $this->get('/feedback')->assertInertia(fn (Page $page) => $page->where('rows', null));
        config(['game.owner_id' => $c->id]);
        $this->get('/feedback')->assertInertia(fn (Page $page) => $page->where('rows.0.game.sharing', [[$a->name, $b->name]]))->assertDontSee('address_hash');
    }

    public function test_the_health_check_notices_turns_that_do_not_open(): void
    {
        $game = $this->startedGame();
        $this->get('/up')->assertOk();
        $this->travelTo($this->phase($game)->deadline_at->addMinutes(6));
        $this->get('/up')->assertStatus(500);
        $this->artisan('schedule:run');
        $this->get('/up')->assertOk();
    }

    public function test_a_lost_job_does_not_stall_a_game_that_is_ready(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        foreach ($game->seats as $seat) {
            $unit = collect($phase->state['units'])->firstWhere('power', $seat->power);
            $phase->submissions()->create(['seat_id' => $seat->id, 'ready' => true, 'orders' => [['at' => $unit['at'], 'action' => 'hold']]]);
        }
        $this->artisan('schedule:run');
        $this->assertSame(2, $this->phase($game)->number);
    }
}
