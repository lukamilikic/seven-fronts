<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Events\GameUpdated;
use App\Events\OrdersSaved;
use App\Jobs\ResolvePhase;
use App\Jobs\SendAlert;
use App\Models\Game;
use App\Models\Phase;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Playing a game: orders, votes, and opening one turn after another. Section numbers refer to docs/rules.md.
 *
 * Every change locks the game's row first, so orders, votes and resolution never overlap.
 */
class GameService
{
    use ChangesGames;

    private const MISSES_BEFORE_FLAG = 2;

    private const ACTIONS = [
        'orders' => ['hold', 'move', 'support', 'convoy'],
        'retreats' => ['retreat', 'disband'],
        'builds' => ['build', 'disband'],
    ];

    public function __construct(private Resolver $resolver, private ComputerPlayer $computer, private Endings $endings, private Deciding $deciding, private Deadlines $deadlines) {}

    /** Whether an order is possible is the resolver's job. This only checks its shape. */
    public function checkOrders(array $orders, string $kind, bool $ready): array
    {
        return Validator::make(['orders' => $orders], [
            'orders' => [Rule::requiredIf($ready && $kind === 'orders'), 'array', 'list', 'max:40'],
            'orders.*.action' => ['required', Rule::in(self::ACTIONS[$kind])],
            'orders.*.at' => ['required', 'string', 'size:3', 'distinct'],
            'orders.*.from' => ['sometimes', 'nullable', 'string', 'size:3'],
            'orders.*.to' => ['sometimes', 'nullable', 'string', 'size:3'],
            'orders.*.convoy' => ['sometimes', 'boolean:strict'],
            'orders.*.unit' => ['sometimes', 'nullable', Rule::in(['army', 'fleet'])],
        ])->validate()['orders'] ?? [];
    }

    /**
     * Replaces the player's orders for the phase. Resolves early once everyone awaited is ready (12.2).
     * `$over` is the version that the player saw, if the page says so: '' for none.
     */
    public function saveOrders(User $user, Phase $phase, array $orders, bool $ready, ?string $over = null): void
    {
        $this->locked($phase->game_id, function (Game $game) use ($user, $phase, $orders, $ready, $over) {
            $phase = $this->mustBeOpen($phase);
            $seat = $this->seatOf($user, $game);
            $this->require($this->deciding->deciders($phase->state)->contains($seat->power), 'You have nothing to decide in this phase.');

            $kind = $phase->state['phase'];
            $clean = $this->checkOrders($orders, $kind, $ready);

            $saved = $phase->submissions()->where('seat_id', $seat->id)->first();
            $this->require($over === null || $over === ($saved?->version() ?? ''), 'You saved other orders in another window or on another device. Nothing was replaced.');

            $phase->submissions()->updateOrCreate(['seat_id' => $seat->id], ['orders' => $clean, 'ready' => $ready]);
            OrdersSaved::dispatch($user->id);
            $news = ($saved->ready ?? false) !== $ready; // the others see how many are still to seal
            if ($clean !== [] && $kind === 'orders') {
                $news = $news || $seat->flagged_at !== null;
                $seat->update(['missed_phases' => 0, 'flagged_at' => null]); // 12.5
            }
            if ($news) {
                GameUpdated::dispatch($game->id);
            }
            if ($this->deciding->isDue($phase)) {
                ResolvePhase::dispatch($phase->id)->afterCommit();
            }
        });
    }

    /** The first vote is the proposal. The game ends when every surviving, unflagged seat has voted (11.2). */
    public function voteDraw(User $user, Phase $phase, bool $agree): void
    {
        $this->locked($phase->game_id, function (Game $game) use ($user, $phase, $agree) {
            $phase = $this->mustBeOpen($phase);
            $seat = $this->seatOf($user, $game);
            $this->require($this->deciding->canVote($phase, $seat), 'You cannot vote on a draw.');
            $before = $phase->drawVotes()->exists();

            if (! $agree) {
                $phase->drawVotes()->where('seat_id', $seat->id)->delete();
            } else {
                $phase->drawVotes()->firstOrCreate(['seat_id' => $seat->id]);
            }
            if ($this->allAgree($game, $phase)) {
                $this->finish($game, GameStatus::Drawn);
            }
            // Announces only what 11.2 lets everyone see, never that one more player voted.
            if ($game->status === GameStatus::Drawn || $before !== $phase->drawVotes()->exists()) {
                GameUpdated::dispatch($game->id);
            }
        });
    }

    private function allAgree(Game $game, Phase $phase): bool
    {
        $voters = $this->deciding->voters($game, $phase);

        return $voters->isNotEmpty() && $phase->drawVotes()->whereIn('seat_id', $voters)->count() === $voters->count();
    }

    /** Opens the player's seat at once, instead of after two missed turns (12.8). */
    public function resign(User $user, Game $game): void
    {
        $this->locked($game->id, function (Game $game) use ($user) {
            $seat = $this->seatOf($user, $game);
            $this->require($game->status === GameStatus::Active && ! $seat->flagged_at, 'You cannot give up this seat.');
            $phase = $game->openPhase()->first();
            $this->require(! $phase || $phase->fields($seat->power), 'Your power is out of the game, so there is no seat to give up. It costs you nothing more to stop here.');
            $seat->update(['flagged_at' => now()]);
            GameUpdated::dispatch($game->id);
            if (! $this->endings->playedByPeople($game)) {
                $this->finish($game, GameStatus::Ended);
            } elseif ($this->allAgree($game, $phase)) {
                $this->finish($game, GameStatus::Drawn); // only this player had not voted
            } else {
                $this->deadlines->addTimeIfAgreed($game, $phase);
                $this->letComputersOrder($game, $phase);
                if ($this->deciding->isDue($phase)) {
                    ResolvePhase::dispatch($phase->id)->afterCommit();
                }
            }
        });
    }

    /** Returns false if the phase is already resolved, not due yet, or waits another day for someone. */
    public function resolve(int $phaseId): bool
    {
        return $this->locked(Phase::findOrFail($phaseId)->game_id, function (Game $game) use ($phaseId) {
            $phase = Phase::findOrFail($phaseId);
            if ($phase->resolved_at || ! $this->deciding->isDue($phase)) {
                return false;
            }

            if ($game->grace && ! $phase->deadline_at->isFuture() && $this->deadlines->waitForTheLate($game, $phase)) {
                return false;
            }

            $submissions = $phase->submissions()->get()->keyBy('seat_id');
            $seats = $game->seats()->get();
            $orders = $seats->flatMap(fn (Seat $seat) => array_map(
                fn (array $order) => ['power' => $seat->power] + $order,
                $submissions[$seat->id]->orders ?? [],
            ))->all();
            $output = $this->resolver->resolve($phase->state, $orders);

            if ($phase->state['phase'] === 'orders') {
                $this->countMisses($phase, $seats, $submissions);
            }
            $phase->update(['results' => $output['results'], 'resolved_at' => now()]);

            [$status, $winner, $sharers] = $this->endings->after($game, $phase->state, $output['state']);
            if ($status) {
                // Keeps the final board. It is closed from the start.
                $final = $game->phases()->create([
                    'number' => $phase->number + 1, 'deadline_at' => now(), 'resolved_at' => now(),
                    'state' => ['year' => $phase->state['year'], 'season' => 'autumn', 'phase' => 'finished', 'winner' => $winner] + $output['state'],
                ]);
                $game->update(['status' => $status, 'winner' => $winner, 'sharers' => $sharers]);
                $this->announceEnd($game, $final);
            } else {
                $this->openPhase($game, $output['state'], $phase->number + 1);
            }
            GameUpdated::dispatch($game->id);

            return true;
        });
    }

    public function openPhase(Game $game, array $state, int $number = 1): void
    {
        $hours = $state['phase'] === 'orders' ? $game->order_hours : $game->adjust_hours;
        $phase = $game->phases()->create(['number' => $number, 'state' => $state, 'deadline_at' => $this->deadlines->in($game, $hours)]);

        $this->letComputersOrder($game, $phase);
        if ($this->deciding->isDue($phase)) {
            ResolvePhase::dispatch($phase->id)->afterCommit(); // only computers have something to decide
        }
        if ($game->order_hours === Game::PRACTICE_HOURS) {
            return;
        }
        $people = $game->seats()->whereNotNull('user_id')->get();
        // Alone among computers, the player has just made the turn open and is watching it.
        if ($people->count() > 1) {
            $people->each(fn (Seat $seat) => SendAlert::dispatch('turn', $seat->id, $phase->id));
        }
        $this->deadlines->remind($game, $phase);
    }

    /** Ends the game in the middle of a phase, whose board stays the last one. */
    private function finish(Game $game, GameStatus $status): void
    {
        $phase = $game->openPhase()->first();
        $phase->update(['resolved_at' => now()]);
        $game->update(['status' => $status, 'sharers' => $status === GameStatus::Drawn ? $this->endings->survivors($game, $phase) : null]);
        $this->announceEnd($game, $phase);
    }

    /** Computer players write and seal their orders as the phase opens. They see the board and nothing else. */
    private function letComputersOrder(Game $game, Phase $phase): void
    {
        $deciders = $this->deciding->deciders($phase->state);
        foreach ($game->seats()->get() as $seat) {
            $plays = $seat->isComputer() || ($game->computers && $seat->flagged_at);
            if (! $plays || ! $deciders->contains($seat->power) || $phase->submissions()->where('seat_id', $seat->id)->where('ready', true)->exists()) {
                continue;
            }
            $orders = array_map(fn (array $order) => Arr::except($order, 'power'), $this->computer->orders($phase->state, $seat->power));
            $phase->submissions()->updateOrCreate(['seat_id' => $seat->id], ['orders' => array_values($orders), 'ready' => true]);
        }
    }

    /** 12.4 and 12.5. */
    private function countMisses(Phase $phase, Collection $seats, Collection $submissions): void
    {
        $fielding = array_column($phase->state['units'], 'power');
        foreach ($seats as $seat) {
            if (! in_array($seat->power, $fielding, true) || ($submissions[$seat->id]->orders ?? []) !== []) {
                continue;
            }
            $seat->missed_phases++;
            $seat->missed_total++;
            if ($seat->missed_phases >= self::MISSES_BEFORE_FLAG) {
                $seat->flagged_at ??= now();
            }
            $seat->save();
        }
    }

    private function announceEnd(Game $game, Phase $phase): void
    {
        $this->endings->rate($game);
        $people = $game->seats()->whereNotNull('user_id')->pluck('id');
        ($people->count() > 1 ? $people : collect())->each(fn (int $id) => SendAlert::dispatch('ended', $id, $phase->id));
    }
}
