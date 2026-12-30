<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

/** Missed turns, replacements and draw votes. */
class SeatTest extends GameTestCase
{
    use RefreshDatabase;

    /** France has missed two order phases in a row. Nobody else has. */
    private function flagged(array $settings = []): Game
    {
        $game = $this->startedGame($settings);
        foreach ([1, 2] as $_) {
            $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']);
            $this->expire($game);
        }

        return $game->refresh();
    }

    public function test_two_misses_in_a_row_flag_the_seat_and_orders_clear_it(): void
    {
        $game = $this->startedGame();
        $this->expire($game);
        $this->assertSame(1, $this->seat($game, 'FR')->missed_phases);
        $this->assertNull($this->seat($game, 'FR')->flagged_at);

        $this->holdAll($game, ['DE'], ready: false);
        $this->expire($game);
        $this->assertNotNull($this->seat($game, 'FR')->flagged_at);
        $this->assertNull($this->seat($game, 'DE')->flagged_at);

        $this->holdAll($game, ['FR'], ready: false);
        $this->assertNull($this->seat($game, 'FR')->flagged_at);
        $this->assertSame(0, $this->seat($game, 'FR')->missed_phases);
    }

    public function test_a_power_without_units_does_not_miss_phases(): void
    {
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], ['BER' => 'DE', 'PAR' => 'FR', 'LON' => 'GB'], 'spring');
        $this->expire($game);
        $this->assertSame(0, $this->seat($game, 'GB')->missed_phases);
        $this->assertSame(1, $this->seat($game, 'DE')->missed_phases);
    }

    public function test_the_first_volunteer_takes_an_open_seat(): void
    {
        $game = $this->flagged();
        $seat = $this->seat($game, 'FR');
        $quitter = $seat->user;
        $volunteer = User::factory()->create();

        $this->assertRefused('not open', fn () => $this->lobbies->takeSeat($volunteer, $this->seat($game, 'DE')));
        $this->assertRefused('already in this game', fn () => $this->lobbies->takeSeat($this->seat($game, 'DE')->user, $seat));
        $late = $seat->fresh();
        $this->lobbies->takeSeat($volunteer, $seat);
        $this->assertRefused('not open', fn () => $this->lobbies->takeSeat(User::factory()->create(), $late));

        $seat->refresh();
        $this->assertSame($volunteer->id, $seat->user_id);
        $this->assertNull($seat->flagged_at);
        $this->assertSame(0, $seat->missed_phases);
        $this->assertTrue($seat->taken_at->isAfter($game->created_at));
        $this->assertRefused('not in this game', fn () => $this->games->saveOrders($quitter, $this->phase($game), [], false));
        $this->holdAll($game, ['FR'], ready: false);
    }

    public function test_a_host_who_quits_can_be_replaced(): void
    {
        $game = $this->startedGame();
        $seat = $game->seats()->where('user_id', $game->host_id)->firstOrFail();
        foreach ([1, 2] as $_) {
            $this->expire($game);
        }
        $this->lobbies->takeSeat($volunteer = User::factory()->create(), $seat);
        $this->assertSame($volunteer->id, $seat->refresh()->user_id);
    }

    public function test_the_player_can_return_before_being_replaced(): void
    {
        $game = $this->flagged();
        $this->holdAll($game, ['FR'], ready: false);
        $this->assertRefused('not open', fn () => $this->lobbies->takeSeat(User::factory()->create(), $this->seat($game, 'FR')));
    }

    public function test_a_public_game_does_not_wait_for_an_open_seat(): void
    {
        $game = $this->flagged();
        $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE']);
        $this->assertSame(3, $this->phase($game)->number);
        $this->actingAs($this->seat($game, 'DE')->user)->get('/')->assertInertia(fn (Page $page) => $page->where('mine.rows.0.mine.waiting', 1));
        $this->holdAll($game, ['GB']);
        $this->assertSame(4, $this->phase($game)->number);

        // Someone who takes the seat, or comes back to it, is waited for again.
        $this->lobbies->takeSeat(User::factory()->create(), $this->seat($game, 'FR'));
        $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']);
        $this->assertSame(4, $this->phase($game)->number);
        $this->holdAll($game, ['FR']);
        $this->assertSame(5, $this->phase($game)->number);
    }

    public function test_a_private_game_waits_for_an_open_seat(): void
    {
        $game = $this->flagged(['is_public' => false]);
        $this->holdAll($game, ['US', 'SU', 'JP', 'IT', 'DE', 'GB']);
        $this->assertSame(3, $this->phase($game)->number);
        $this->actingAs($this->seat($game, 'DE')->user)->get('/')->assertInertia(fn (Page $page) => $page->where('mine.rows.0.mine.waiting', 1));
        $this->expire($game);
        $this->assertSame(4, $this->phase($game)->number);
    }

    public function test_a_phase_only_open_seats_decide_runs_to_its_deadline(): void
    {
        $game = $this->position('builds', ['FR army PAR'], ['PAR' => 'FR', 'AQU' => 'FR']);
        $this->seat($game, 'FR')->update(['flagged_at' => now()]);
        $this->assertFalse($this->games->resolve($this->phase($game)->id));
        $this->expire($game);
        $this->assertSame('orders', $this->phase($game)->state['phase']);
    }

    public function test_a_unanimous_vote_draws_the_game(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        $voters = $game->seats->map->user;
        foreach ($voters as $user) {
            $this->assertSame(GameStatus::Active, $game->refresh()->status);
            $this->games->voteDraw($user, $phase, true);
        }
        $this->assertSame(GameStatus::Drawn, $game->refresh()->status);
        $this->assertNull($game->openPhase);
        $this->travel(5)->days();
        $this->assertFalse($this->games->resolve($phase->id));
    }

    public function test_votes_can_be_withdrawn_and_expire_with_the_phase(): void
    {
        $game = $this->startedGame();
        $users = $game->seats->map->user;
        foreach ($users->take(6) as $user) {
            $this->games->voteDraw($user, $this->phase($game), true);
        }
        $this->games->voteDraw($users[0], $this->phase($game), false);
        $this->games->voteDraw($users[6], $this->phase($game), true);
        $this->assertSame(GameStatus::Active, $game->refresh()->status);

        $this->expire($game);
        $this->games->voteDraw($users[0], $this->phase($game), true);
        $this->assertSame(GameStatus::Active, $game->refresh()->status);
    }

    public function test_only_survivors_vote(): void
    {
        $game = $this->position('orders', ['DE army BER'], ['BER' => 'DE', 'PAR' => 'FR']);
        $this->assertRefused('cannot vote', fn () => $this->games->voteDraw($this->seat($game, 'GB')->user, $this->phase($game), true));
        $this->games->voteDraw($this->seat($game, 'DE')->user, $this->phase($game), true);
        $this->assertSame(GameStatus::Active, $game->refresh()->status);
        $this->games->voteDraw($this->seat($game, 'FR')->user, $this->phase($game), true);
        $this->assertSame(GameStatus::Drawn, $game->refresh()->status);
    }

    public function test_flagged_seats_do_not_block_a_draw(): void
    {
        $game = $this->flagged();
        foreach (['US', 'SU', 'JP', 'IT', 'DE', 'GB'] as $power) {
            $this->games->voteDraw($this->seat($game, $power)->user, $this->phase($game), true);
        }
        $this->assertSame(GameStatus::Drawn, $game->refresh()->status);
    }
}
