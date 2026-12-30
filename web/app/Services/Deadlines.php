<?php

namespace App\Services;

use App\Events\GameUpdated;
use App\Jobs\SendAlert;
use App\Models\Game;
use App\Models\Phase;
use App\Models\Seat;
use App\Models\User;
use Carbon\CarbonInterface;

/** Everything that moves a deadline, and the reminders that go with it (12.12 to 12.14). */
class Deadlines
{
    use ChangesGames;

    /** 12.12: what one agreement adds to a phase, and the most that can be added to it. */
    public const EXTRA_DAYS = 3;

    public const MOST_EXTRA_DAYS = 12;

    private const GRACE_HOURS = 24;

    public function __construct(private Deciding $deciding) {}

    /** When so many hours have passed from now. A game that rests on weekends does not count Saturdays and Sundays in its own time zone (12.1). */
    public function in(Game $game, int $hours): CarbonInterface
    {
        return $this->later($game, now(), $hours * 60);
    }

    private function later(Game $game, CarbonInterface $from, int $minutes): CarbonInterface
    {
        $at = $from->toImmutable()->setTimezone($game->time_zone);
        if (! $game->weekends_off) {
            return $at->addMinutes($minutes)->utc();
        }
        $at = $at->isWeekend() ? $at->next('Monday') : $at;
        while (($rest = (int) ceil($at->diffInMinutes($weekend = $at->next('Saturday')))) < $minutes) {
            $minutes -= $rest;
            $at = $weekend->addDays(2);
        }

        return $at->addMinutes($minutes)->utc();
    }

    /** How many minutes of a game's time have passed since then. */
    private function counted(Game $game, CarbonInterface $since): int
    {
        $now = now()->toImmutable()->setTimezone($game->time_zone);
        $minutes = 0;
        for ($at = $since->toImmutable()->setTimezone($game->time_zone); $at < $now; $at = $next) {
            $next = $at->addDay()->startOfDay()->min($now);
            $minutes += $game->weekends_off && $at->isWeekend() ? 0 : $at->diffInMinutes($next);
        }

        return (int) ceil($minutes);
    }

    /** The deadline moves once every player who could vote on a draw wants it to (12.12). */
    public function voteTime(User $user, Phase $phase, bool $agree): void
    {
        $this->locked($phase->game_id, function (Game $game) use ($user, $phase, $agree) {
            $phase = $this->mustBeOpen($phase);
            $seat = $this->seatOf($user, $game);
            $this->require($this->deciding->canVote($phase, $seat), 'You cannot ask for more time.');
            $this->require($phase->extra_days < self::MOST_EXTRA_DAYS, 'This phase cannot get any longer.');

            $agree ? $phase->timeVotes()->firstOrCreate(['seat_id' => $seat->id]) : $phase->timeVotes()->where('seat_id', $seat->id)->delete();
            $this->addTimeIfAgreed($game, $phase);
            GameUpdated::dispatch($game->id);
        });
    }

    public function addTimeIfAgreed(Game $game, Phase $phase): void
    {
        $votes = $this->timeVotes($game, $phase);
        if ($votes['of'] === 0 || $votes['for'] < $votes['of']) {
            return;
        }
        $phase->timeVotes()->delete();
        $phase->update(['deadline_at' => $this->later($game, $phase->deadline_at, self::EXTRA_DAYS * 1440), 'extra_days' => $phase->extra_days + self::EXTRA_DAYS]);
        $this->remind($game, $phase);
    }

    /** @return array{for: int, of: int} */
    public function timeVotes(Game $game, Phase $phase): array
    {
        $voters = $this->deciding->voters($game, $phase);

        return ['for' => $phase->timeVotes()->whereIn('seat_id', $voters)->count(), 'of' => $voters->count()];
    }

    /** Nobody loses a turn because the site was down: every open phase gets back the time since `$last` (12.13). */
    public function giveBack(CarbonInterface $last): void
    {
        $open = Phase::whereNull('resolved_at')->where('deadline_at', '>', $last)->pluck('game_id', 'id');
        foreach ($open as $id => $gameId) {
            $this->locked($gameId, function (Game $game) use ($id, $last) {
                $phase = Phase::findOrFail($id);
                $lost = $this->counted($game, $last);
                if ($phase->resolved_at || $lost === 0) {
                    return;
                }
                $phase->update(['deadline_at' => $this->later($game, $phase->deadline_at, $lost), 'lost_minutes' => $phase->lost_minutes + $lost]);
                if ($game->order_hours !== Game::PRACTICE_HOURS) {
                    $game->seats()->whereNotNull('user_id')->pluck('id')->each(fn (int $seat) => SendAlert::dispatch('moved', $seat, $phase->id));
                    $this->remind($game, $phase);
                }
                GameUpdated::dispatch($game->id);
            });
        }
    }

    /** Once per game, a player who has saved nothing gets another day instead of a missed turn (12.14). */
    public function waitForTheLate(Game $game, Phase $phase): bool
    {
        $late = $game->seats()->whereNotNull('user_id')->whereNull('flagged_at')->where('grace_used', false)
            ->whereIn('power', $this->deciding->deciders($phase->state))->whereNotIn('id', $phase->submissions()->select('seat_id'))->get();
        if ($late->isEmpty()) {
            return false;
        }
        $game->seats()->whereKey($late->pluck('id'))->update(['grace_used' => true]);
        $phase->update(['deadline_at' => $this->in($game, self::GRACE_HOURS), 'waited_for' => [...($phase->waited_for ?? []), ...$late->pluck('power')]]);
        $late->each(fn (Seat $seat) => SendAlert::dispatch('grace', $seat->id, $phase->id));
        $this->remind($game, $phase);
        GameUpdated::dispatch($game->id);

        return true;
    }

    /** Plans the reminders before the deadline. Earlier ones for a deadline that has moved find nothing to say. */
    public function remind(Game $game, Phase $phase): void
    {
        $deciding = $game->seats()->whereNotNull('user_id')->whereIn('power', $this->deciding->deciders($phase->state))->pluck('id');
        foreach (SendAlert::REMINDERS as $kind => $before) {
            $at = $phase->deadline_at->copy()->subHours($before);
            if ($at->isFuture()) { // one that does not fit the length of the phase is skipped
                $deciding->each(fn (int $seat) => SendAlert::dispatch($kind, $seat, $phase->id)->delay($at));
            }
        }
    }
}
