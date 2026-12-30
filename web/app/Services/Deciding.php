<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Phase;
use App\Models\Seat;
use Illuminate\Support\Collection;

/** Who has something to decide in a phase, whom it waits for, and who may vote. Changes nothing. */
class Deciding
{
    public function __construct(private Resolver $resolver) {}

    /** Powers with something to decide in this phase. */
    public function deciders(array $state): Collection
    {
        $units = collect($state['units']);
        $powers = match ($state['phase']) {
            'orders' => $units->pluck('power'),
            'retreats' => collect($state['dislodged'])->filter(fn ($d) => $d['options'] !== [])->pluck('power'),
            'builds' => collect($this->resolver->map()['powers'])->filter(function ($setup, $power) use ($state, $units) {
                $owed = count(array_keys($state['centers'], $power, true)) - $units->where('power', $power)->count();
                $free = collect($setup['home'])->contains(fn ($h) => ($state['centers'][$h] ?? null) === $power && ! $units->contains('at', $h));

                return $owed < 0 || ($owed > 0 && $free);
            })->keys(),
            default => collect(),
        };

        return $powers->unique()->values();
    }

    /** Seats that hold up the phase until they seal (12.2). A public game waits for open ones only if nobody else decides. */
    public function awaited(Game $game, array $state): Collection
    {
        $deciding = $game->seats->whereIn('power', $this->deciders($state));
        $active = $deciding->whereNull('flagged_at');

        return $game->is_public && $active->isNotEmpty() ? $active : $deciding;
    }

    public function isDue(Phase $phase): bool
    {
        if (! $phase->deadline_at->isFuture()) {
            return true;
        }
        $ready = $phase->submissions()->where('ready', true)->pluck('seat_id');

        return $this->awaited($phase->game, $phase->state)->whereNotIn('id', $ready)->isEmpty();
    }

    /** Survivors vote. An open seat and a computer player do not (11.2). */
    public function canVote(Phase $phase, Seat $seat): bool
    {
        return ! $seat->isOpen() && $phase->fields($seat->power);
    }

    public function voters(Game $game, Phase $phase): Collection
    {
        return $game->seats()->get()->filter(fn (Seat $s) => $this->canVote($phase, $s))->pluck('id');
    }
}
