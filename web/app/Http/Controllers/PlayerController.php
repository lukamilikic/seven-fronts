<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use App\Services\Resolver;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** What everyone may know about a player: how their finished games against other people went. */
class PlayerController extends Controller
{
    private const LISTED = 100;

    private const MEASURED = 300;

    /** The ladder: everyone who has finished a rated game (section 14 of the rules). */
    public function index(): Response
    {
        return Inertia::render('Ladder', [
            'players' => User::where('rated_games', '>', 0)->orderByDesc('rating')->orderBy('id')->limit(self::LISTED)->get()
                ->map(fn (User $u) => ['name' => $u->name, 'rating' => $u->rating, 'games' => $u->rated_games]),
            'powers' => Cache::remember('powers', 3600, fn () => $this->byPower()),
        ]);
    }

    /** How each power has done in the last rated games. People play the map differently than computers do. */
    private function byPower(): array
    {
        $games = Game::where('is_public', true)->whereHas('seats', fn ($q) => $q->whereNotNull('rating_change'))->with('seats', 'latestPhase')->latest('id')->limit(self::MEASURED)->get();

        return $games->flatMap(fn (Game $game) => $game->seats->map(fn (Seat $seat) => [
            'power' => $seat->power, 'centers' => $game->latestPhase->centers($seat->power),
            'first' => $game->winner === $seat->power, 'shared' => $game->status === GameStatus::Drawn && in_array($seat->power, $game->sharers ?? [], true),
        ]))->groupBy('power')->map(fn ($rows, string $power) => [
            'power' => $power, 'games' => $rows->count(), 'first' => $rows->where('first', true)->count(), 'shared' => $rows->where('shared', true)->count(),
            'out' => $rows->where('centers', 0)->count(), 'centers' => round($rows->avg('centers'), 1),
        ])->sortByDesc('centers')->values()->all();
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
