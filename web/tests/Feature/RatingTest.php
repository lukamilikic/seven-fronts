<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\RatingChange;
use App\Models\User;
use App\Services\Messenger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\GameTestCase;

/** Ratings (section 14), and the choices a host has since 12.14. */
class RatingTest extends GameTestCase
{
    use RefreshDatabase;

    private function draw(Game $game, array $powers = ['US', 'SU', 'JP', 'IT', 'DE', 'GB', 'FR']): void
    {
        foreach ($powers as $power) {
            $this->games->voteDraw($this->seat($game, $power)->user, $this->phase($game), true);
        }
    }

    public function test_a_win_among_equals_brings_86_and_a_loss_costs_14(): void
    {
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], array_fill_keys(['BER', 'HAM', 'VIE', 'BAV', 'POL', 'RHI', 'LOW', 'DEN', 'BAL', 'MIL', 'RME', 'TRI', 'LEN', 'MOS', 'VLA', 'CAS', 'LON', 'SCO'], 'DE') + ['PAR' => 'FR']);
        $this->expire($game);
        $this->assertSame(GameStatus::Won, $game->refresh()->status);
        $this->assertSame([1086, 1], [$this->seat($game, 'DE')->user->rating, $this->seat($game, 'DE')->user->rated_games]);
        $this->assertSame([986, -14], [$this->seat($game, 'FR')->user->rating, $this->seat($game, 'FR')->rating_change]);

        $this->actingAs($this->seat($game, 'FR')->user)->get('/players')->assertInertia(fn (Assert $page) => $page->component('Ladder')
            ->has('players', 7)->where('players.0.rating', 1086)->where('players.0.games', 1));
        $this->get('/players/'.rawurlencode($this->seat($game, 'DE')->user->name))->assertInertia(fn (Assert $page) => $page
            ->where('rating.now', 1086)->where('rating.place', 1)->where('powers.0.power', 'DE')->where('powers.0.best', 1));
    }

    public function test_private_games_and_games_with_few_people_are_not_rated(): void
    {
        $private = $this->startedGame(['is_public' => false]);
        $this->draw($private);
        $this->assertSame(GameStatus::Drawn, $private->refresh()->status);
        $this->assertNull($this->seat($private, 'FR')->rating_change);

        $few = $this->lobby();
        foreach (User::factory()->count(2)->create() as $user) {
            $this->lobbies->join($user, $few);
        }
        $this->lobbies->fill($few->seats()->first()->user, $few);
        $people = $few->seats()->whereNotNull('user_id')->pluck('power')->all();
        $this->draw($few, $people);
        $this->assertSame(GameStatus::Drawn, $few->refresh()->status);
        $this->assertSame(0, $few->seats()->whereNotNull('rating_change')->count());
    }

    public function test_leaving_a_seat_costs_points_and_stepping_in_never_does(): void
    {
        $game = $this->startedGame();
        $left = $this->seat($game, 'FR')->user;
        $this->games->resign($left, $game);
        $new = User::factory()->create(['rating' => 1600]);
        $this->lobbies->takeSeat($new, $this->seat($game, 'FR'));
        $this->assertSame(971, $left->refresh()->rating); // 14 for the lost game, and 15 for the seat
        $this->draw($game);
        $this->assertSame(1600, $new->refresh()->rating); // a seventh is less than was expected of them
        $this->assertGreaterThan(1000, $this->seat($game, 'DE')->user->rating);
    }

    public function test_the_seat_of_an_eliminated_power_is_neither_given_up_nor_taken(): void
    {
        $game = $this->position('orders', ['DE army BER', 'GB fleet LON'], ['BER' => 'DE', 'LON' => 'GB']);
        $seat = $this->seat($game, 'FR');
        $this->assertRefused('out of the game', fn () => $this->games->resign($seat->user, $game));
        $seat->update(['flagged_at' => now()]);
        $this->assertRefused('out of the game', fn () => $this->lobbies->takeSeat(User::factory()->create(), $seat));
        $this->assertSame([1000, 0], [$seat->user->refresh()->rating, $seat->user->seats_left]);
    }

    public function test_a_season_adds_up_what_ratings_gained_and_lost_in_it(): void
    {
        $this->travelTo('2027-02-10 12:00');
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], array_fill_keys(['BER', 'HAM', 'VIE', 'BAV', 'POL', 'RHI', 'LOW', 'DEN', 'BAL', 'MIL', 'RME', 'TRI', 'LEN', 'MOS', 'VLA', 'CAS', 'LON', 'SCO'], 'DE') + ['PAR' => 'FR']);
        $left = $this->seat($game, 'FR')->user;
        $this->games->resign($left, $game);
        $this->lobbies->takeSeat(User::factory()->create(), $this->seat($game, 'FR'));
        $winner = $this->seat($game, 'DE')->user;
        $this->expire($game);
        $this->travelTo('2027-05-01 12:00');
        $this->draw($this->startedGame());

        $this->actingAs($winner)->get('/players?season=2027-1')->assertInertia(fn (Assert $page) => $page
            ->where('season.over', true)->where('season.until', '2027-03-31')->where('seasons', ['2027-2', '2027-1'])
            ->has('players', 7) // not the one who stepped in
            ->where('players.0', ['name' => $winner->name, 'rating' => 86, 'games' => 1])
            ->where('players.6', ['name' => $left->name, 'rating' => -29, 'games' => 0]));
        $this->get('/players')->assertInertia(fn (Assert $page) => $page->where('season', null));
        $this->get('/players?season=nonsense')->assertInertia(fn (Assert $page) => $page->where('season', null));
        $this->get('/players?season[]=2027-1')->assertInertia(fn (Assert $page) => $page->where('season', null));
        $this->get('/players/'.rawurlencode($winner->name))->assertInertia(fn (Assert $page) => $page->has('steps', 1)->where('steps.0.rating', 1086)->where('steps.0.amount', 86));
    }

    public function test_a_draw_that_the_rules_call_goes_by_the_centers_and_a_voted_one_does_not(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        $phase->update(['state' => ['centers' => ['MOR' => 'FR'] + $phase->state['centers']] + $phase->state]);
        while ($game->refresh()->status === GameStatus::Active) {
            $this->expire($game); // everyone holds, so after three years it is over
        }
        $changes = $game->seats()->pluck('rating_change', 'power');
        // Four centers for France and three for each of the others: 16 and 9 of 70 parts.
        $this->assertSame([GameStatus::Drawn, true, true], [$game->status, $changes['FR'] > 0, $changes['DE'] < 0]);

        $this->draw($voted = $this->startedGame());
        $this->assertSame([0], $voted->seats()->pluck('rating_change')->unique()->values()->all());
    }

    public function test_the_list_can_be_kept_to_one_kind_of_messages(): void
    {
        $silent = $this->startedGame(['press' => 'none']);
        $this->draw($silent);
        $this->draw($this->startedGame(['press' => 'all']));
        $player = $this->seat($silent, 'DE')->user;
        $this->actingAs($player)->get('/players?press=none')->assertInertia(fn (Assert $page) => $page
            ->where('press', 'none')->has('players', 7)->where('players', fn ($players) => collect($players)->contains('name', $player->name)));
        $this->get('/players?press=public')->assertInertia(fn (Assert $page) => $page->has('players', 0));
        $this->get('/players?press=nonsense')->assertInertia(fn (Assert $page) => $page->where('press', null)->has('players', 14));
        $this->get('/players/'.rawurlencode($player->name))->assertInertia(fn (Assert $page) => $page->has('kinds', 1)->where('kinds.0.press', 'none')->where('kinds.0.games', 1));
    }

    public function test_three_finished_games_of_a_kind_come_before_a_better_average_from_fewer(): void
    {
        [$often, $once, $quitter] = User::factory()->count(3)->create()->all();
        foreach (range(1, 3) as $i) {
            $game = $this->startedGame();
            RatingChange::create(['user_id' => $often->id, 'game_id' => $game->id, 'amount' => 5, 'rating' => 1000, 'left' => false]);
            RatingChange::create(['user_id' => $quitter->id, 'game_id' => $game->id, 'amount' => 10, 'rating' => 1000, 'left' => true]);
        }
        RatingChange::create(['user_id' => $once->id, 'game_id' => $game->id, 'amount' => 50, 'rating' => 1050, 'left' => false]);
        $this->actingAs($once)->get('/players?press=all')->assertInertia(fn (Assert $page) => $page
            ->where('players', fn ($players) => collect($players)->pluck('name')->all() === [$often->name, $once->name, $quitter->name]));
    }

    public function test_a_narrow_lead_when_time_runs_out_is_no_full_win(): void
    {
        $game = $this->position('orders', ['DE army BER', 'FR army PAR', 'GB fleet LON'],
            ['BER' => 'DE', 'HAM' => 'DE', 'VIE' => 'DE', 'PAR' => 'FR', 'AQU' => 'FR', 'LON' => 'GB']);
        $game->update(['last_year' => 1940]);
        $this->expire($game->refresh());
        $this->assertSame('DE', $game->refresh()->winner);
        $changes = $game->seats()->pluck('rating_change', 'power');
        // Nine, four and one of fourteen parts, less the seventh that was expected of each.
        $this->assertSame([50, 14, -7, -14], [$changes['DE'], $changes['FR'], $changes['GB'], $changes['US']]);
    }

    public function test_whoever_takes_over_gains_only_what_they_add(): void
    {
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], ['BER' => 'DE', 'HAM' => 'DE', 'VIE' => 'DE', 'PAR' => 'FR']);
        $this->games->resign($this->seat($game, 'DE')->user, $game);
        $this->lobbies->takeSeat($new = User::factory()->create(), $this->seat($game, 'DE'));
        $game->update(['last_year' => 1940]);
        $this->expire($game->refresh());
        $this->assertSame([GameStatus::Won, 'DE'], [$game->refresh()->status, $game->winner]);
        $this->assertSame([1000, 1], [$new->refresh()->rating, $new->rated_games]);
    }

    public function test_a_deleted_account_stays_out_of_the_list(): void
    {
        $game = $this->startedGame();
        $gone = $this->seat($game, 'FR')->user;
        $this->actingAs($gone)->delete('/account', ['current_password' => 'password'])->assertRedirect('/login');
        $this->draw($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']);
        $this->assertSame(GameStatus::Drawn, $game->refresh()->status);
        $this->assertSame([1000, 0], [$gone->refresh()->rating, $gone->rated_games]);
        $this->actingAs($this->seat($game, 'DE')->user)->get('/players')->assertInertia(fn (Assert $page) => $page->has('players', 6)
            ->has('powers', 7)->where('powers.0.games', 1));
    }

    public function test_the_page_says_what_the_board_would_do_to_the_rating(): void
    {
        $game = $this->position('orders', ['DE army BER', 'FR army PAR', 'GB fleet LON'], ['BER' => 'DE', 'HAM' => 'DE', 'VIE' => 'DE', 'PAR' => 'FR', 'LON' => 'GB']);
        $game->update(['last_year' => 1946]);
        $user = $this->seat($game, 'FR')->user;
        $says = fn (?array $outlook) => $this->actingAs($user)->get("/games/{$game->id}")->assertInertia(fn (Assert $page) => $page->where('outlook', $outlook));
        $says(['last' => -5, 'draw' => 19, 'win' => 86]); // 1 of 9 + 1 + 1, one of three, all
        $this->seat($game, 'GB')->update(['flagged_at' => now()]);
        $says(['last' => -4, 'draw' => 36, 'win' => 86]); // an open seat gets nothing
        $game->update(['anonymous' => true]);
        $says(null);
    }

    public function test_a_seat_that_was_taken_over_does_not_count_for_the_season(): void
    {
        $game = $this->startedGame(['is_public' => true]);
        $this->games->resign($this->seat($game, 'FR')->user, $game);
        $new = User::factory()->create(['rating' => 400]);
        $this->lobbies->takeSeat($new, $this->seat($game, 'FR'));
        $this->draw($game);
        $this->actingAs($new)->get('/players?season='.now()->format('Y').'-'.now()->quarter)->assertInertia(fn (Assert $page) => $page
            ->where('players', fn ($players) => ! collect($players)->contains('name', $new->name)));
    }

    public function test_two_accounts_from_one_address_cannot_share_a_public_game(): void
    {
        [$one, $two] = User::factory()->count(2)->create(['address_hash' => 'same']);
        $game = $this->lobby();
        $this->lobbies->join($one, $game);
        $this->assertRefused('same address', fn () => $this->lobbies->join($two, $game));

        $private = $this->lobby(['is_public' => false]);
        $this->lobbies->join($one, $private, $private->invite_code);
        $this->lobbies->join($two, $private, $private->invite_code);
        $this->assertSame(3, $private->seats()->count());

        $started = $this->startedGame();
        $this->seat($started, 'US')->user->update(['name' => 'Someone']);
        $this->seat($started, 'US')->user->forceFill(['address_hash' => 'same'])->save();
        $this->games->resign($this->seat($started, 'FR')->user, $started);
        $this->assertRefused('same address', fn () => $this->lobbies->takeSeat($two, $this->seat($started, 'FR')));
    }

    public function test_the_game_waits_a_day_for_each_player_but_only_once(): void
    {
        $game = $this->startedGame(['grace' => true]);
        $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']);
        $phase = $this->phase($game);
        $this->travelTo($phase->deadline_at->addSecond());
        $this->assertFalse($this->games->resolve($phase->id));
        $this->assertSame(['FR'], $phase->refresh()->waited_for);
        $this->assertEqualsWithDelta(24, now()->diffInHours($phase->deadline_at), 0.1);

        $this->expire($game);
        $this->assertSame(2, $this->phase($game)->number);
        $this->assertSame(1, $this->seat($game, 'FR')->missed_total);
        $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']);
        $this->expire($game); // France is late again, and nobody waits
        $this->assertSame(3, $this->phase($game)->number);
    }

    public function test_messages_open_at_the_end_only_if_the_host_said_so(): void
    {
        $messenger = app(Messenger::class);
        foreach ([true, false] as $reveal) {
            $game = $this->startedGame(['reveal' => $reveal]);
            $secret = $messenger->write($this->seat($game, 'FR')->user, $game, [$this->seat($game, 'DE')->id], 'Between us');
            $messenger->intercept($this->seat($game, 'GB')->user, $game, $this->seat($game, 'FR')->id);
            $url = "/games/{$game->id}/messages/{$secret->conversation->token}";
            $this->actingAs($this->seat($game, 'US')->user)->get($url)->assertNotFound();
            $this->draw($game);
            $response = $this->get($url);
            $reveal ? $response->assertInertia(fn (Assert $page) => $page->where('thread.messages.0.body', 'Between us')->where('thread.messages.0.spies', ['GB'])
                ->has('chats', 2)->where('chats.1.opened', true)) : $response->assertNotFound();
        }
    }

    public function test_a_message_can_carry_a_plan(): void
    {
        $game = $this->startedGame();
        $url = "/games/{$game->id}/messages";
        $to = [$this->seat($game, 'GB')->id];
        $this->actingAs($this->seat($game, 'FR')->user)->post($url, ['seats' => $to, 'plan' => [
            ['at' => 'PAR', 'action' => 'move', 'to' => 'LOW'], ['at' => 'LON', 'action' => 'hold'], ['at' => 'XXX', 'action' => 'hold'],
        ]])->assertSessionHasNoErrors();
        $message = app(Messenger::class)->messages($this->seat($game, 'GB'), $game->conversations()->where('is_public', false)->first(), 10)['messages'][0];
        $this->assertEquals(['phase' => 1, 'orders' => [
            ['power' => 'FR', 'at' => 'PAR', 'action' => 'move', 'to' => 'LOW'], ['power' => 'GB', 'at' => 'LON', 'action' => 'hold'],
        ]], $message['plan']);
        $this->post($url, ['seats' => $to])->assertSessionHasErrors('body');
        $this->post($url, ['seats' => $to, 'plan' => [['at' => 'PAR', 'action' => 'jump']]])->assertSessionHasErrors();
        $this->assertSame([], $this->phase($game)->submissions()->get()->all());
    }

    public function test_a_rematch_deals_everyone_another_power(): void
    {
        $game = $this->startedGame();
        $before = $game->seats()->pluck('power', 'user_id');
        $this->draw($game);
        foreach ($game->seats()->with('user')->get() as $seat) {
            $next = $this->lobbies->rematch($seat->user, $game);
        }
        $this->assertSame(GameStatus::Active, $next->refresh()->status);
        foreach ($next->seats()->get() as $seat) {
            $this->assertNotSame($before[$seat->user_id], $seat->power);
        }
    }
}
