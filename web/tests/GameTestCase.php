<?php

namespace Tests;

use App\Models\Game;
use App\Models\Phase;
use App\Models\Seat;
use App\Models\User;
use App\Services\GameService;
use App\Services\Lobby;
use Closure;
use Illuminate\Validation\ValidationException;

/** Runs the real resolver binary, not a stand-in. */
abstract class GameTestCase extends TestCase
{
    protected GameService $games;

    protected Lobby $lobbies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->games = app(GameService::class);
        $this->lobbies = app(Lobby::class);
    }

    protected function lobby(array $settings = []): Game
    {
        return $this->lobbies->create(User::factory()->create(), $settings + [
            'name' => 'Test', 'is_public' => true, 'order_hours' => 48, 'adjust_hours' => 12,
        ]);
    }

    protected function startedGame(array $settings = []): Game
    {
        $game = $this->lobby($settings);
        foreach (User::factory()->count(6)->create() as $user) {
            $this->lobbies->join($user, $game, $game->invite_code);
        }

        return $game->refresh();
    }

    /** A started game whose open phase is replaced by this position. Units are "POWER army|fleet PROVINCE". */
    protected function position(string $phase, array $units, array $centers, string $season = 'autumn'): Game
    {
        $game = $this->startedGame();
        $game->openPhase->update(['state' => [
            'year' => 1940, 'season' => $season, 'phase' => $phase, 'centers' => $centers,
            'units' => array_map(fn ($u) => array_combine(['power', 'type', 'at'], explode(' ', $u)), $units),
        ]]);

        return $game->refresh();
    }

    protected function seat(Game $game, string $power): Seat
    {
        return $game->seats()->where('power', $power)->firstOrFail();
    }

    protected function phase(Game $game): Phase
    {
        return $game->openPhase()->firstOrFail();
    }

    protected function save(Game $game, string $power, array $orders, bool $ready = false): void
    {
        $this->games->saveOrders($this->seat($game, $power)->user, $this->phase($game), $orders, $ready);
    }

    protected function holdAll(Game $game, array $powers, bool $ready = true): void
    {
        foreach ($powers as $power) {
            $unit = collect($this->phase($game)->state['units'])->firstWhere('power', $power);
            $this->save($game, $power, [['at' => $unit['at'], 'action' => 'hold']], $ready);
        }
    }

    /** Moves past the deadline and resolves the open phase. */
    protected function expire(Game $game): Phase
    {
        $phase = $this->phase($game);
        $this->travelTo($phase->deadline_at->addSecond());
        $this->assertTrue($this->games->resolve($phase->id));

        return $phase->refresh();
    }

    protected function unitsAt(Phase $phase): array
    {
        return array_column($phase->state['units'], 'power', 'at');
    }

    protected function assertRefused(string $message, Closure $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, implode(' ', $e->validator->errors()->all()));

            return;
        }
        $this->fail("Expected a refusal: $message");
    }
}
