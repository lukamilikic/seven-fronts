<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Jobs\SendAlert;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use App\Services\ComputerPlayer;
use App\Services\Deciding;
use App\Services\Resolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

/** Computer players in real games. */
class ComputerTest extends GameTestCase
{
    use RefreshDatabase;

    public function test_a_practice_game_moves_on_whenever_the_player_seals(): void
    {
        $this->actingAs($user = User::factory()->create())->post('/practice')->assertRedirect();
        $game = $user->fresh()->id ? Game::sole() : null;
        $mine = $game->seats()->where('user_id', $user->id)->sole();
        $this->assertSame(6, $game->seats()->whereNull('user_id')->count());
        $this->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->where('game.practice', true)->where('phase.waiting', 1)
            ->where('seats', fn ($seats) => collect($seats)->where('computer', true)->count() === 6));

        for ($i = 0; $i < 8 && $game->refresh()->status === GameStatus::Active; $i++) {
            $phase = $this->phase($game);
            if (! app(Deciding::class)->deciders($phase->state)->contains($mine->power)) {
                $this->fail('The game waits, although only computer players have something to decide.');
            }
            $orders = $phase->state['phase'] === 'orders' ? [['at' => collect($phase->state['units'])->firstWhere('power', $mine->power)['at'], 'action' => 'hold']] : [];
            $this->games->saveOrders($user, $phase, $orders, true);
            $this->assertNotNull($phase->refresh()->resolved_at);
        }
        $this->assertGreaterThan(8, $game->phases()->max('number') + 1);
    }

    public function test_only_the_host_fills_the_seats_that_are_left(): void
    {
        $game = $this->lobby();
        $this->lobbies->join($guest = User::factory()->create(), $game);
        $this->assertRefused('Only the host', fn () => $this->lobbies->fill($guest, $game));
        $this->actingAs(User::find($game->host_id))->post("/games/{$game->id}/fill")->assertSessionHasNoErrors();
        $this->assertSame([GameStatus::Active, 7, 5], [$game->refresh()->status, $game->seats()->count(), $game->seats()->whereNull('user_id')->count()]);
        $this->assertRefused('already started', fn () => $this->lobbies->fill(User::find($game->host_id), $game));
    }

    public function test_a_person_can_take_a_computers_place(): void
    {
        $game = $this->lobby();
        $this->lobbies->fill(User::find($game->host_id), $game);
        $seat = $game->seats()->whereNull('user_id')->first();
        $this->lobbies->takeSeat($user = User::factory()->create(), $seat);
        $this->assertSame($user->id, $seat->refresh()->user_id);
        // Its orders were the computer's, so the new player writes their own.
        $this->assertFalse($this->phase($game)->submissions()->where('seat_id', $seat->id)->exists());
    }

    public function test_computers_do_not_read_vote_or_block_a_draw(): void
    {
        $game = $this->lobby();
        $host = User::find($game->host_id);
        $this->lobbies->fill($host, $game);
        $computer = $game->seats()->whereNull('user_id')->first();
        $this->actingAs($host)->post("/games/{$game->id}/messages", ['seats' => [$computer->id], 'body' => 'hello'])->assertSessionHasErrors(['game' => 'Computer players do not read messages.']);
        $this->games->voteDraw($host, $this->phase($game), true);
        $this->assertSame(GameStatus::Drawn, $game->refresh()->status);
    }

    public function test_the_computer_plays_an_open_seat_if_the_host_wants_that(): void
    {
        foreach ([true, false] as $computers) {
            $game = $this->startedGame(['is_public' => false, 'computers' => $computers]);
            foreach ([1, 2] as $_) {
                $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']);
                $this->expire($game);
            }
            $seat = $this->seat($game, 'FR');
            $this->assertNotNull($seat->flagged_at);
            $this->assertSame($computers, $this->phase($game)->submissions()->where('seat_id', $seat->id)->where('ready', true)->exists());
            // The player can still come back and write their own.
            $this->holdAll($game, ['FR'], ready: false);
            $this->assertNull($this->seat($game, 'FR')->flagged_at);
        }
    }

    public function test_a_game_that_only_computers_would_play_on_ends(): void
    {
        $game = $this->lobby(['computers' => true]);
        $host = User::find($game->host_id);
        $this->lobbies->fill($host, $game);
        $this->actingAs($host)->post("/games/{$game->id}/resign")->assertSessionHasNoErrors();
        $this->assertSame(GameStatus::Ended, $game->refresh()->status);
        $this->assertNull($game->openPhase);

        $game = $this->position('orders', ['DE army BER', 'IT army BAV', 'IT army VIE'], ['VIE' => 'IT', 'BAV' => 'IT', 'BER' => 'DE'], 'spring');
        Seat::where('game_id', $game->id)->where('power', '!=', 'DE')->update(['user_id' => null]);
        $phase = $this->phase($game);
        $phase->submissions()->delete();
        $phase->submissions()->create(['seat_id' => $this->seat($game, 'IT')->id, 'ready' => true, 'orders' => [
            ['at' => 'BAV', 'action' => 'move', 'to' => 'BER'], ['at' => 'VIE', 'action' => 'support', 'from' => 'BAV', 'to' => 'BER'],
        ]]);
        $this->expire($game);
        for ($i = 0; $i < 4 && $game->refresh()->status === GameStatus::Active; $i++) {
            $phase = $this->phase($game);
            $phase->update(['state' => ['units' => array_values(array_filter($phase->state['units'], fn ($u) => $u['power'] !== 'DE')), 'dislodged' => [], 'centers' => ['BER' => 'IT', 'VIE' => 'IT', 'BAV' => 'IT']] + $phase->state]);
            $this->expire($game);
        }
        $this->assertSame(GameStatus::Ended, $game->refresh()->status);
    }

    public function test_a_public_game_filled_with_computers_does_not_run_on_without_people(): void
    {
        $game = $this->lobby(['is_public' => true, 'computers' => false]);
        $host = User::find($game->host_id);
        $this->lobbies->fill($host, $game);
        $this->games->resign($host, $game);
        $this->assertSame([GameStatus::Ended, 1], [$game->refresh()->status, $game->phases()->count()]);
    }

    public function test_seats_of_computers_are_offered_in_the_lobby(): void
    {
        $game = $this->lobby(['is_public' => true]);
        $this->lobbies->fill(User::find($game->host_id), $game);
        $listed = fn () => $this->actingAs(User::factory()->create())->get('/')->inertiaProps('vacant.rows');
        $this->assertSame([$game->id], array_column($listed(), 'id'));
        $phase = $this->phase($game);
        $human = $game->seats()->whereNotNull('user_id')->value('power');
        $phase->update(['state' => ['units' => array_values(array_filter($phase->state['units'], fn ($u) => $u['power'] === $human))] + $phase->state]);
        $this->assertSame([], $listed()); // every computer is off the board
    }

    public function test_nobody_is_alerted_to_turns_they_made_open_themselves(): void
    {
        Queue::fake([SendAlert::class]);
        $this->lobbies->practice(User::factory()->create());
        Queue::assertNothingPushed();
    }

    public function test_computers_never_send_two_units_to_one_place_and_do_use_convoys(): void
    {
        $bot = app(ComputerPlayer::class);
        $state = app(Resolver::class)->opening();
        for ($i = 0; $i < 60; $i++) {
            foreach (['IT', 'DE', 'FR'] as $power) {
                $goals = array_column(array_filter($bot->orders($state, $power), fn (array $o) => $o['action'] === 'move'), 'to');
                $this->assertSame($goals, array_unique($goals));
            }
        }
        // An army with nothing to win at home, a fleet beside it, and empty centers across the water.
        $state = ['units' => [['power' => 'GB', 'type' => 'army', 'at' => 'SCO'], ['power' => 'GB', 'type' => 'fleet', 'at' => 'NTH']], 'centers' => ['LON' => 'GB', 'SCO' => 'GB']] + $state;
        $seen = collect(range(1, 40))->map(fn () => array_column($bot->orders($state, 'GB'), 'action', 'at'));
        $this->assertTrue($seen->contains(['SCO' => 'move', 'NTH' => 'convoy']));
    }
}
