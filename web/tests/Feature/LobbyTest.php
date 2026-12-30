<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\GameTestCase;

class LobbyTest extends GameTestCase
{
    use RefreshDatabase;

    public function test_the_sample_players_get_a_started_game(): void
    {
        $this->seed();
        $game = Game::sole();
        $this->assertSame([GameStatus::Active, 7], [$game->status, $game->seats()->whereNotNull('user_id')->count()]);
    }

    public function test_the_seventh_player_starts_the_game(): void
    {
        $this->freezeSecond();
        $game = $this->lobby();
        $users = User::factory()->count(6)->create();
        foreach ($users->take(5) as $user) {
            $this->lobbies->join($user, $game);
        }
        $this->assertSame(GameStatus::Lobby, $game->refresh()->status);
        $this->assertNull($game->openPhase);

        $this->lobbies->join($users->last(), $game);
        $game->refresh();
        $this->assertSame(GameStatus::Active, $game->status);
        $this->assertEqualsCanonicalizing(['US', 'SU', 'JP', 'IT', 'DE', 'GB', 'FR'], $game->seats->pluck('power')->all());
        $this->assertCount(22, $game->openPhase->state['units']);
        $this->assertCount(22, $game->openPhase->state['centers']);
        $this->assertTrue($game->openPhase->deadline_at->equalTo(now()->addHours(48)));
    }

    public function test_powers_are_random(): void
    {
        $hosts = [];
        for ($i = 0; $i < 12; $i++) {
            $game = $this->startedGame();
            $hosts[] = $game->seats()->where('user_id', $game->host_id)->value('power');
        }
        $this->assertGreaterThan(1, count(array_unique($hosts)));
    }

    public function test_private_games_need_the_invite_code(): void
    {
        $game = $this->lobby(['is_public' => false]);
        $user = User::factory()->create();
        $this->assertRefused('invite link', fn () => $this->lobbies->join($user, $game));
        $this->assertRefused('invite link', fn () => $this->lobbies->join($user, $game, 'wrong'));
        $this->lobbies->join($user, $game, $game->invite_code);
        $this->assertSame(2, $game->seats()->count());
    }

    public function test_nobody_joins_twice_or_late(): void
    {
        $game = $this->startedGame();
        $this->assertRefused('already started', fn () => $this->lobbies->join(User::factory()->create(), $game));
        $lobby = $this->lobby();
        $this->assertRefused('already in this game', fn () => $this->lobbies->join(User::find($lobby->host_id), $lobby));
    }

    public function test_a_game_can_be_for_reliable_players_only(): void
    {
        $game = $this->lobby(['reliable' => true]);
        $quitter = User::factory()->create(['seats_left' => 1]);
        $this->assertRefused('rarely miss', fn () => $this->lobbies->join($quitter, $game));
        $this->lobbies->join(User::factory()->create(), $game); // new, so there is nothing against them
        $this->assertSame(2, $game->seats()->count());

        // Four more games played to the end make it one in five.
        foreach (range(1, 4) as $i) {
            $this->lobbies->join($quitter, $this->lobby());
        }
        Game::where('id', '!=', $game->id)->update(['status' => GameStatus::Ended]);
        $this->lobbies->join($quitter->refresh(), $game);
        $quitter->seats->first()->update(['missed_total' => 11]);
        $this->assertFalse($quitter->isReliable());
    }

    public function test_only_the_agreed_deadlines_are_allowed(): void
    {
        $this->assertRefused('order hours', fn () => $this->lobby(['order_hours' => 1]));
        $this->assertRefused('adjust hours', fn () => $this->lobby(['adjust_hours' => 48]));
    }
}
