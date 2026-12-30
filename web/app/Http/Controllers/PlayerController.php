<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** What everyone may know about a player: how their finished games against other people went. */
class PlayerController extends Controller
{
    public function __invoke(User $user): Response
    {
        $games = Game::whereNotIn('status', [GameStatus::Lobby, GameStatus::Active])
            ->whereRelation('seats', 'user_id', $user->id)
            ->whereHas('seats', fn ($q) => $q->whereNotNull('user_id'), '>', 1) // practice does not count
            ->with('seats', 'latestPhase')->latest('id')->get();
        $rows = $games->map(function (Game $game) use ($user) {
            $seat = $game->seats->firstWhere('user_id', $user->id);

            return [
                // Private games stay private: their name and address are left out.
                ...($game->is_public ? $game->only('id', 'name') : ['id' => null, 'name' => 'Private game']),
                'power' => $seat->power,
                'missed' => $seat->missed_total,
                'centers' => count(array_keys($game->latestPhase->state['centers'], $seat->power, true)),
                'year' => $game->latestPhase->state['year'],
                'result' => match (true) {
                    $game->winner === $seat->power => 'won',
                    ! $game->latestPhase->fields($seat->power) => 'eliminated',
                    $game->status === GameStatus::Drawn => 'drew',
                    default => 'survived',
                },
            ];
        });

        return Inertia::render('Player', [
            'player' => $user->name,
            'since' => $user->created_at->format('F Y'),
            'record' => Arr::only($rows->countBy('result')->all(), ['won', 'drew', 'survived', 'eliminated']) + ['won' => 0, 'drew' => 0, 'survived' => 0, 'eliminated' => 0],
            'missed' => $rows->sum('missed'),
            'left' => $user->seats_left,
            'games' => $rows->take(30),
        ]);
    }
}
