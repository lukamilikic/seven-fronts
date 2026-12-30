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
    private const LISTED = 100;

    /** The ladder: everyone who has finished a rated game (section 14 of the rules). */
    public function index(): Response
    {
        return Inertia::render('Ladder', [
            'players' => User::where('rated_games', '>', 0)->orderByDesc('rating')->orderBy('id')->limit(self::LISTED)->get()
                ->map(fn (User $u) => ['name' => $u->name, 'rating' => $u->rating, 'games' => $u->rated_games]),
        ]);
    }

    public function show(User $user, Resolver $resolver): Response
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
                'change' => $seat->rating_change,
                'result' => match (true) {
                    $game->winner === $seat->power => $centers >= $toWin ? 'won' : 'led',
                    ! $game->latestPhase->fields($seat->power) => 'eliminated',
                    $game->status === GameStatus::Drawn && in_array($seat->power, $game->sharers ?? [$seat->power], true) => 'drew',
                    default => 'survived',
                },
            ];
        });

        return Inertia::render('Player', [
            'player' => $user->name,
            'since' => $user->created_at->format('F Y'),
            'rating' => $user->rated_games ? [
                'now' => $user->rating, 'games' => $user->rated_games,
                'place' => User::where('rated_games', '>', 0)->where('rating', '>', $user->rating)->count() + 1,
            ] : null,
            'record' => $rows->countBy('result')->union(['won' => 0, 'led' => 0, 'drew' => 0, 'survived' => 0, 'eliminated' => 0]),
            'powers' => $rows->groupBy('power')->map(fn ($own, string $power) => [
                'power' => $power, 'games' => $own->count(),
                'best' => $own->whereIn('result', ['won', 'led'])->count(), 'shared' => $own->where('result', 'drew')->count(),
                'centers' => round($own->avg('centers'), 1),
            ])->sortByDesc('games')->values(),
            'missed' => $rows->sum('missed'),
            'left' => $user->seatsGivenUp(),
            'games' => $rows->take(30),
        ]);
    }
}
