<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Phase;
use App\Models\RatingChange;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Support\Collection;

/** Whether a game is over, who comes out of it with what (section 11), and what that does to ratings (section 14). */
class Endings
{
    /** Years in a row without any center changing hands before the game is a draw (11.4). */
    private const STILL_YEARS = 3;

    /** 14.2: how many people a rated game needs, and what is at stake for each seat. */
    private const RATED_PEOPLE = 4;

    private const STAKE = 100;

    /** What computer players count as. */
    private const AVERAGE = 1000;

    /** 14.5: the price of a seat that someone else had to take over, on top of a lost game. */
    private const LEAVING_COSTS = 15;

    public function __construct(private Resolver $resolver) {}

    /**
     * Whether the game is over once this phase has led to that board, and how (section 11).
     *
     * @return array{?GameStatus, ?string, ?array} the status, the winner, and who shares a draw
     */
    public function after(Game $game, array $before, array $after): array
    {
        if ($after['phase'] === 'finished') {
            return [GameStatus::Won, $after['winner'], null];
        }
        $yearIsOver = $before['season'] === 'autumn' && $before['phase'] !== 'builds' && ($after['phase'] === 'builds' || $after['season'] === 'spring');
        if ($yearIsOver && $game->last_year && $before['year'] >= $game->last_year) {
            $counts = collect($after['centers'])->countBy();
            $leaders = $counts->filter(fn (int $n) => $n === $counts->max())->keys()->all();
            $leaders = $this->withoutTheGone($game, $leaders); // a tie goes to whoever is still there (12.8)

            return count($leaders) === 1 ? [GameStatus::Won, $leaders[0], null] : [GameStatus::Drawn, null, $this->inOrder($leaders)];
        }
        if ($yearIsOver && $this->nothingMoved($game, $before['year'], $after['centers'])) {
            return [GameStatus::Drawn, null, $this->survivors($game, new Phase(['state' => $after]))];
        }

        return $this->playedByPeople($game, $after) ? [null, null, null] : [GameStatus::Ended, null, null];
    }

    public function survivors(Game $game, Phase $board): array
    {
        return $this->inOrder($this->withoutTheGone($game, $game->seats()->pluck('power')->filter(fn (string $power) => $board->fields($power))->all()));
    }

    /** Leaves out powers whose player has gone, unless that is all of them. */
    private function withoutTheGone(Game $game, array $powers): array
    {
        return array_values(array_diff($powers, $game->seats()->whereNotNull('flagged_at')->pluck('power')->all())) ?: $powers;
    }

    private function inOrder(array $powers): array
    {
        return array_values(array_intersect(array_keys($this->resolver->map()['powers']), $powers));
    }

    /** Whether every center has had the same owner since the start of this year and the two before it. */
    private function nothingMoved(Game $game, int $year, array $centers): bool
    {
        $first = $year - self::STILL_YEARS + 1;
        $years = $game->phases()->get(['id', 'state'])->filter(fn (Phase $p) => $p->state['year'] >= $first && $p->state['season'] === 'spring' && $p->state['phase'] === 'orders');
        ksort($centers);

        return $first >= $this->resolver->map()['startYear'] && $years->count() === self::STILL_YEARS
            && $years->every(function (Phase $p) use ($centers) {
                $then = $p->state['centers'];
                ksort($then);

                return $then === $centers;
            });
    }

    /** Whether any person still plays: not eliminated, and not gone with the seat standing open to a computer. */
    public function playedByPeople(Game $game, ?array $state = null): bool
    {
        $board = new Phase(['state' => $state ?? $game->openPhase()->first()->state]);
        $people = $game->seats()->whereNotNull('user_id')->get()->filter(fn (Seat $s) => $board->fields($s->power));

        // With computers at hand a game could run on for years after the last person left it.
        $computers = $game->computers || $game->seats()->whereNull('user_id')->exists();

        return $people->contains(fn (Seat $s) => ! $s->flagged_at || ! $computers);
    }

    /**
     * How the one point of a rated game is shared out (14.3). Only 18 centers bring all of it.
     *
     * @return array<string, float> by power
     */
    private function parts(Game $game, Phase $board): array
    {
        // The rules ended it, and not 18 centers or a vote: the last year (11.3), or three without a change (11.4).
        $calledOff = $board->state['phase'] === 'finished' && ! ($game->winner && $board->centers($game->winner) >= $this->resolver->map()['centersToWin']);
        if ($calledOff) {
            return $this->bySquares($board, $this->survivors($game, $board));
        }
        $winners = $game->status === GameStatus::Won ? [$game->winner] : ($game->sharers ?? $this->survivors($game, $board));

        return array_fill_keys($winners, 1 / count($winners));
    }

    /** In proportion to the square of each power's centers, so that a big lead is worth much more than a small one. */
    private function bySquares(Phase $board, array $powers): array
    {
        $squares = array_map(fn (string $power) => $board->centers($power) ** 2, array_combine($powers, $powers));

        return array_map(fn (int $square) => $square / max(1, array_sum($squares)), $squares);
    }

    /** What the centers of a seat are worth on this board, for whoever takes it over (14.5). */
    public function partNow(Phase $board, string $power): float
    {
        return $this->bySquares($board, array_keys($this->resolver->map()['powers']))[$power];
    }

    /** @return Collection<int, float> the part of the point that each seat's rating makes likely, by seat */
    private function expected(Collection $seats): Collection
    {
        $weights = $seats->mapWithKeys(fn (Seat $s) => [$s->id => 10 ** (($s->user->rating ?? self::AVERAGE) / 400)]);

        return $weights->map(fn (float $weight) => $weight / $weights->sum());
    }

    /**
     * What this board would do to a player's rating: if the rules ended the game on it, with a draw that everyone voted for, and with 18 centers.
     * Left out while names are hidden, because the numbers depend on everyone's rating.
     *
     * @return array{last: int, draw: int, win: int}|null
     */
    public function outlook(Game $game, Seat $seat, Phase $board): ?array
    {
        $seats = $game->seats;
        $left = $this->survivors($game, $board);
        if (! $game->is_public || $game->status !== GameStatus::Active || $game->hidesNames() || $seat->flagged_at
            || $seats->whereNotNull('user_id')->count() < self::RATED_PEOPLE || ! in_array($seat->power, $left, true)) {
            return null;
        }
        $expected = $this->expected($seats)[$seat->id];

        return [
            'last' => $this->change($seat, $this->bySquares($board, $left)[$seat->power], $expected),
            'draw' => $this->change($seat, 1 / count($left), $expected),
            'win' => $this->change($seat, 1, $expected),
        ];
    }

    /** By how much a rating moves for this part of the point (14.4, and 14.5 for a seat that was taken over). */
    private function change(Seat $seat, float $part, float $expected): int
    {
        return $seat->replaced && ! $seat->flagged_at
            ? max(0, (int) round(self::STAKE * ($part - ($seat->part_at_start ?? $expected))))
            : (int) round(self::STAKE * ($part - $expected));
    }

    /** 14.5: whoever leaves a seat pays for a lost game, and something on top once somebody else has to play it. */
    public function leavingCosts(Seat $seat): int
    {
        $seats = $seat->game->seats()->with('user')->get();
        if (! $seat->game->is_public) {
            return 0;
        }
        $rated = $seats->whereNotNull('user_id')->count() >= self::RATED_PEOPLE;

        return self::LEAVING_COSTS + ($rated ? (int) round(self::STAKE * $this->expected($seats)[$seat->id]) : 0);
    }

    /** 14.5, once somebody else has taken the seat. */
    public function chargeForLeaving(Seat $seat): void
    {
        $costs = $this->leavingCosts($seat);
        User::whereKey($seat->user_id)->incrementEach(['seats_left' => 1, 'rating' => -$costs]);
        if ($costs) {
            $this->note($seat, -$costs, true);
        }
    }

    /** Written down for the season and for the player's own page (14.6). */
    private function note(Seat $seat, int $amount, bool $left = false): void
    {
        RatingChange::create(['user_id' => $seat->user_id, 'game_id' => $seat->game_id, 'amount' => $amount, 'rating' => User::whereKey($seat->user_id)->value('rating'), 'left' => $left]);
    }

    /** Moves everyone's rating by how much better or worse they did than their ratings said they would (14.4). */
    public function rate(Game $game): void
    {
        $seats = $game->seats()->with('user')->get();
        $board = $game->latestPhase()->first();
        if (! $game->is_public || $game->status === GameStatus::Ended || $seats->whereNotNull('user_id')->count() < self::RATED_PEOPLE) {
            return;
        }
        $parts = $this->parts($game, $board);
        $expected = $this->expected($seats);
        foreach ($seats->whereNotNull('user_id')->sortBy('user_id') as $seat) { // always in the same order, as other games may be counting the same players
            if ($seat->user->deleted_at) {
                continue;
            }
            $change = $this->change($seat, $parts[$seat->power] ?? 0, $expected[$seat->id]);
            $seat->update(['rating_change' => $change]);
            User::whereKey($seat->user_id)->incrementEach(['rating' => $change, 'rated_games' => 1]);
            $this->note($seat, $change);
        }
    }
}
