<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What every change to a game shares: one lock per game, and refusals the player can read. */
trait ChangesGames
{
    /** @param Closure(Game): mixed $change */
    private function locked(int $gameId, Closure $change): mixed
    {
        return DB::transaction(fn () => $change(Game::lockForUpdate()->findOrFail($gameId)));
    }

    private function require(mixed $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['game' => $message]);
        }
    }

    private function seatOf(User $user, Game $game): Seat
    {
        $seat = $game->seats()->where('user_id', $user->id)->first();
        $this->require($seat, 'You are not in this game.');

        return $seat;
    }
}
