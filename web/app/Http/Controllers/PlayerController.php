<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\RatingChange;
use App\Models\Seat;
use App\Models\User;
use App\Services\Resolver;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** What everyone may know about a player: how their finished games against other people went. */
class PlayerController extends Controller
{
    private const LISTED = 100;

    private const MEASURED = 300;

    /** Games of one kind before an average says anything. Players with fewer come last and get no place. */
    private const ENOUGH = 3;

    /** Steps of a rating on a player's own page. */
    private const STEPS = 60;

    /** The ladder: everyone who has finished a rated game (section 14 of the rules). */
    public function index(Request $request): Response
    {
        $season = $this->season($request->query('season'));
        $press = in_array($request->query('press'), ['all', 'public', 'none'], true) ? $request->query('press') : null;

        return Inertia::render('Ladder', [
            'press' => $press,
            'players' => $press || $season ? $this->standings($season, $press) : User::where('rated_games', '>', 0)->orderByDesc('rating')->orderBy('id')->limit(self::LISTED)->get()
                ->map(fn (User $u) => ['name' => $u->name, 'rating' => $u->rating, 'games' => $u->rated_games]),
            'season' => $season ? ['id' => $season->format('Y').'-'.$season->quarter, 'from' => $season->toDateString(), 'until' => $season->copy()->endOfQuarter()->toDateString(), 'over' => $season->copy()->endOfQuarter()->isPast()] : null,
            'seasons' => $this->seasons(),
            'powers' => Cache::remember('powers', 3600, fn () => $this->byPower()),
        ]);
    }

    /** The first day of a season such as 2026-4: a quarter of a year, in UTC (14.6). */
    private function season(mixed $id): ?Carbon
    {
        return is_string($id) && preg_match('/^(20\d\d)-([1-4])$/', $id, $m) ? Carbon::create((int) $m[1], 3 * (int) $m[2] - 2, 1, 0, 0, 0, 'UTC') : null;
    }

    /** @return array<string> this season, and every earlier one in which a rating moved */
    private function seasons(): array
    {
        return RatingChange::selectRaw("distinct to_char(created_at, 'YYYY-Q') as season")->pluck('season')->push(now()->format('Y').'-'.now()->quarter)->unique()->sortDesc()->values()->all();
    }

    /**
     * What the ratings gained and lost: added up in a season, and on average in games with one kind of messages, so that playing well counts there and not playing often.
     * A seat taken over can only gain, so it does not count here.
     */
    private function standings(?Carbon $season, ?string $press): Collection
    {
        return RatingChange::with('user')
            ->when($season, fn ($q) => $q->whereBetween('created_at', [$season, $season->copy()->endOfQuarter()]))
            ->when($press, fn ($q) => $q->whereIn('game_id', Game::where('press', $press)->select('id')))
            ->whereHas('user', fn ($q) => $q->whereNull('deleted_at'))
            ->where(fn ($q) => $q->where('left', true)->orWhereNotExists(fn ($q) => $q->from('seats')->whereColumn('seats.game_id', 'rating_changes.game_id')->whereColumn('seats.user_id', 'rating_changes.user_id')->where('replaced', true)))
            ->groupBy('user_id')->selectRaw('user_id, '.($press ? 'round(avg(amount), 1)' : 'sum(amount)').' as total, count(*) filter (where not "left") as games')
            ->when($press, fn ($q) => $q->orderByRaw('(count(*) filter (where not "left") >= ?) desc', [self::ENOUGH]))->orderByDesc('total')->orderBy('user_id')->limit(self::LISTED)->get()
            ->map(fn (RatingChange $row) => ['name' => $row->user->name, 'rating' => (float) $row->getAttribute('total'), 'games' => (int) $row->getAttribute('games')]);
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
            'steps' => RatingChange::where('user_id', $user->id)->whereNotNull('rating')->latest('id')->limit(self::STEPS)->get()->reverse()->values()
                ->map(fn (RatingChange $c) => ['at' => $c->created_at->toIso8601String(), 'rating' => $c->rating, 'amount' => $c->amount]),
            'record' => $rows->countBy('result')->union(['won' => 0, 'led' => 0, 'drew' => 0, 'survived' => 0, 'eliminated' => 0]),
            'powers' => $rows->groupBy('power')->map(fn ($own, string $power) => [
                'power' => $power, 'games' => $own->count(),
                'best' => $own->whereIn('result', ['won', 'led'])->count(), 'shared' => $own->where('result', 'drew')->count(),
                'centers' => round($own->avg('centers'), 1),
            ])->sortByDesc('games')->values(),
            // Winning by writing letters and winning in silence are different skills.
            'kinds' => RatingChange::join('games', 'games.id', 'rating_changes.game_id')->where('user_id', $user->id)
                ->groupBy('press')->selectRaw('press, sum(amount) as total, count(*) filter (where not "left") as games')->orderByDesc('games')->get()
                ->map(fn (RatingChange $row) => ['press' => $row->getAttribute('press'), 'games' => (int) $row->getAttribute('games'), 'gained' => (int) $row->getAttribute('total')]),
            'missed' => $rows->sum('missed'),
            'left' => $user->seatsGivenUp(),
            'games' => $rows->take(30),
        ]);
    }
}
