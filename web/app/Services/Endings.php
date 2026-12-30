<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Phase;
use App\Models\Seat;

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

    /** 14.4: the price of a seat that someone else had to take over. */
    public const LEAVING_COSTS = 15;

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

    /** Moves everyone's rating by how much better or worse they did than their ratings said they would (14.3). */
    public function rate(Game $game): void
    {
        $seats = $game->seats()->with('user')->get();
        $board = $game->latestPhase()->first();
        if (! $game->is_public || $game->status === GameStatus::Ended || $seats->whereNotNull('user_id')->count() < self::RATED_PEOPLE) {
            return;
        }
        $shares = $game->status === GameStatus::Won ? [$game->winner] : ($game->sharers ?? $this->survivors($game, $board));
        $weight = fn (Seat $s) => 10 ** (($s->user->rating ?? self::AVERAGE) / 400);
        $all = $seats->sum($weight);
        foreach ($seats->whereNotNull('user_id') as $seat) {
            $won = in_array($seat->power, $shares, true) ? 1 / count($shares) : 0;
            $change = (int) round(self::STAKE * ($won - $weight($seat) / $all));
            if ($seat->replaced && ! $seat->flagged_at) {
                $change = max(0, $change); // whoever stepped in for someone else has nothing to lose
            }
            $seat->update(['rating_change' => $change]);
            $seat->user->increment('rating', $change, ['rated_games' => $seat->user->rated_games + 1]);
        }
    }
}
