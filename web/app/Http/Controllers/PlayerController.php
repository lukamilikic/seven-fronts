<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\User;
use App\Services\Resolver;
use Inertia\Inertia;
use Inertia\Response;

/** What everyone may know about a player: how their finished games against other people went. */
class PlayerController extends Controller
{
    public function __invoke(User $user, Resolver $resolver): Response
    {
        $toWin = $resolver->map()['centersToWin'];
        $games = Game::whereNotIn('status', [GameStatus::Lobby, GameStatus::Active])
            ->whereRelation('seats', 'user_id', $user->id)
            ->whereHas('seats', fn ($q) => $q->whereNotNull('user_id'), '>', 1) // practice does not count
            ->with('seats', 'latestPhase')->latest('id')->get();
        $rows = $games->map(function (Game $game) use ($user, $toWin) {
            $seat = $game->seats->firstWhere('user_id', $user->id);
            $centers = $game->latestPhase->centers($seat->power);

            return [
                // Private games stay private: their name and address are left out.
                ...($game->is_public ? $game->only('id', 'name') : ['id' => null, 'name' => 'Private game']),
                'power' => $seat->power,
                'missed' => $seat->missed_total,
                'centers' => $centers,
                'year' => $game->latestPhase->state['year'],
                'result' => match (true) {
                    $game->winner === $seat->power => $centers >= $toWin ? 'won' : 'led',
                    ! $game->latestPhase->fields($seat->power) => 'eliminated',
                    // Whoever walked away does not share it.
                    $game->status === GameStatus::Drawn && ! $seat->flagged_at && in_array($seat->power, $game->sharers ?? [$seat->power], true) => 'drew',
                    default => 'survived',
                },
            ];
        });

        return Inertia::render('Player', [
            'player' => $user->name,
            'since' => $user->created_at->format('F Y'),
            'record' => $rows->countBy('result')->union(['won' => 0, 'led' => 0, 'drew' => 0, 'survived' => 0, 'eliminated' => 0]),
            'missed' => $rows->sum('missed'),
            'left' => $user->seats_left,
            'games' => $rows->take(30),
        ]);
    }
}
