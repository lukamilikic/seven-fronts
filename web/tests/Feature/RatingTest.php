<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Game;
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
            $this->games->join($user, $few);
        }
        $this->games->fill($few->seats()->first()->user, $few);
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
        $this->games->takeSeat($new, $this->seat($game, 'FR'));
        $this->assertSame(985, $left->refresh()->rating);
        $this->draw($game);
        $this->assertSame(1600, $new->refresh()->rating); // a seventh is less than was expected of them
        $this->assertGreaterThan(1000, $this->seat($game, 'DE')->user->rating);
    }

    public function test_two_accounts_from_one_address_cannot_share_a_public_game(): void
    {
        [$one, $two] = User::factory()->count(2)->create(['address_hash' => 'same']);
        $game = $this->lobby();
        $this->games->join($one, $game);
        $this->assertRefused('same address', fn () => $this->games->join($two, $game));

        $private = $this->lobby(['is_public' => false]);
        $this->games->join($one, $private, $private->invite_code);
        $this->games->join($two, $private, $private->invite_code);
        $this->assertSame(3, $private->seats()->count());

        $started = $this->startedGame();
        $this->seat($started, 'US')->user->update(['name' => 'Someone']);
        $this->seat($started, 'US')->user->forceFill(['address_hash' => 'same'])->save();
        $this->games->resign($this->seat($started, 'FR')->user, $started);
        $this->assertRefused('same address', fn () => $this->games->takeSeat($two, $this->seat($started, 'FR')));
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
            $next = $this->games->rematch($seat->user, $game);
        }
        $this->assertSame(GameStatus::Active, $next->refresh()->status);
        foreach ($next->seats()->get() as $seat) {
            $this->assertNotSame($before[$seat->user_id], $seat->power);
        }
    }
}
