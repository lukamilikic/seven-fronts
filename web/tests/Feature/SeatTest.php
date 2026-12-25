<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\GameTestCase;

/** Missed turns, replacements and draw votes. */
class SeatTest extends GameTestCase
{
    use RefreshDatabase;

    /** France has missed two order phases in a row. Nobody else has. */
    private function flagged(): Game
    {
        $game = $this->startedGame();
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

    public function test_the_host_approves_a_replacement(): void
    {
        $game = $this->flagged();
        $seat = $this->seat($game, 'FR');
        $quitter = $seat->user;
        $host = User::find($game->host_id);
        $volunteer = User::factory()->create();
        $rival = User::factory()->create();

        $this->assertRefused('not open', fn () => $this->games->requestSeat($volunteer, $this->seat($game, 'DE')));
        $this->assertRefused('already in this game', fn () => $this->games->requestSeat($this->seat($game, 'DE')->user, $seat));
        $request = $this->games->requestSeat($volunteer, $seat);
        $late = $this->games->requestSeat($rival, $seat);
        $this->assertRefused('Only the host', fn () => $this->games->approveRequest($volunteer, $request));

        $this->games->approveRequest($host, $request);
        $seat->refresh();
        $this->assertSame($volunteer->id, $seat->user_id);
        $this->assertNull($seat->flagged_at);
        $this->assertTrue($seat->taken_at->isAfter($game->created_at));
        $this->assertRefused('', fn () => $this->games->approveRequest($host, $late));
        $this->assertRefused('not in this game', fn () => $this->games->saveOrders($quitter, $this->phase($game), [], false));
        $this->holdAll($game, ['FR'], ready: false);
    }

    public function test_the_player_can_return_before_being_replaced(): void
    {
        $game = $this->flagged();
        $request = $this->games->requestSeat(User::factory()->create(), $this->seat($game, 'FR'));
        $this->holdAll($game, ['FR'], ready: false);
        $this->assertRefused('', fn () => $this->games->approveRequest(User::find($game->host_id), $request));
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
