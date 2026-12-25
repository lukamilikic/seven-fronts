<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Events\GameUpdated;
use App\Jobs\ResolvePhase;
use App\Jobs\SendAlert;
use App\Models\Game;
use App\Models\Phase;
use App\Models\Seat;
use App\Models\SeatRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Everything that changes a game. Section numbers refer to docs/rules.md.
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

    public function __construct(private Resolver $resolver, private Messenger $messenger) {}

    // ---- lobby ----

    public function create(User $host, array $input): Game
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:80'],
            'is_public' => ['required', 'boolean'],
            'order_hours' => ['required', 'integer', Rule::in([24, 48, 72])],
            'adjust_hours' => ['required', 'integer', Rule::in([12, 24])],
        ])->validate();

        return DB::transaction(function () use ($host, $data) {
            $game = Game::create($data + [
                'host_id' => $host->id,
                'invite_code' => Str::random(12),
                'status' => GameStatus::Lobby,
            ]);
            $game->seats()->create(['user_id' => $host->id, 'taken_at' => now()]);

            return $game;
        });
    }

    /** The seventh player starts the game. */
    public function join(User $user, Game $game, ?string $inviteCode = null): Seat
    {
        return $this->locked($game->id, function (Game $game) use ($user, $inviteCode) {
            $this->require($game->status === GameStatus::Lobby, 'This game has already started.');
            $this->require($game->is_public || hash_equals($game->invite_code, (string) $inviteCode), 'This game needs an invite link.');
            $this->require(! $game->seats()->where('user_id', $user->id)->exists(), 'You are already in this game.');

            $seat = $game->seats()->create(['user_id' => $user->id, 'taken_at' => now()]);
            if ($game->seats()->count() === count($this->resolver->map()['powers'])) {
                $this->start($game);
            }

            GameUpdated::dispatch($game->id);

            return $seat->refresh();
        });
    }

    private function start(Game $game): void
    {
        $map = $this->resolver->map();
        $powers = array_keys($map['powers']);
        foreach ($game->seats()->get()->shuffle()->values() as $i => $seat) {
            $seat->update(['power' => $powers[$i]]);
        }

        $units = [];
        $centers = [];
        foreach ($map['powers'] as $power => $setup) {
            foreach ($setup['units'] as [$type, $at]) {
                $units[] = ['power' => $power, 'type' => $type, 'at' => $at];
            }
            foreach ($setup['home'] as $center) {
                $centers[$center] = $power;
            }
        }
        $game->update(['status' => GameStatus::Active]);
        $this->messenger->between($game, $game->seats()->pluck('id'));
        $this->openPhase($game, [
            'year' => $map['startYear'], 'season' => 'spring', 'phase' => 'orders',
            'units' => $units, 'centers' => $centers,
        ]);
    }

    // ---- playing ----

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

    /** Replaces the player's orders for the phase. Resolves early once everyone is ready (12.2). */
    public function saveOrders(User $user, Phase $phase, array $orders, bool $ready): void
    {
        $this->locked($phase->game_id, function (Game $game) use ($user, $phase, $orders, $ready) {
            $phase = $this->mustBeOpen($phase);
            $seat = $this->seatOf($user, $game);
            $this->require($this->deciders($phase->state)->contains($seat->power), 'You have nothing to decide in this phase.');

            $kind = $phase->state['phase'];
            $clean = $this->checkOrders($orders, $kind, $ready);

            $phase->submissions()->updateOrCreate(['seat_id' => $seat->id], ['orders' => $clean, 'ready' => $ready]);
            if ($clean !== [] && $kind === 'orders') {
                $returned = $seat->flagged_at !== null;
                $seat->update(['missed_phases' => 0, 'flagged_at' => null]); // 12.5
                $seat->requests()->delete();
                if ($returned) {
                    GameUpdated::dispatch($game->id);
                }
            }
            if ($this->isDue($phase)) {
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
            $this->require($this->canVote($phase, $seat), 'You cannot vote on a draw.');
            $voters = $game->seats()->get()->filter(fn (Seat $s) => $this->canVote($phase, $s))->pluck('id');
            $before = $phase->drawVotes()->exists();

            if (! $agree) {
                $phase->drawVotes()->where('seat_id', $seat->id)->delete();
            } else {
                $phase->drawVotes()->firstOrCreate(['seat_id' => $seat->id]);
            }
            if ($phase->drawVotes()->whereIn('seat_id', $voters)->count() === $voters->count()) {
                $phase->update(['resolved_at' => now()]);
                $game->update(['status' => GameStatus::Drawn]);
                $this->announceEnd($game, $phase);
            }
            // Announces only what 11.2 lets everyone see, never that one more player voted.
            if ($game->status === GameStatus::Drawn || $before !== $phase->drawVotes()->exists()) {
                GameUpdated::dispatch($game->id);
            }
        });
    }

    /** Returns false, and changes nothing, if the phase is already resolved or not due yet. */
    public function resolve(int $phaseId): bool
    {
        return $this->locked(Phase::findOrFail($phaseId)->game_id, function (Game $game) use ($phaseId) {
            $phase = Phase::findOrFail($phaseId);
            if ($phase->resolved_at || ! $this->isDue($phase)) {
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

            if ($output['state']['phase'] === 'finished') {
                $game->update(['status' => GameStatus::Won, 'winner' => $output['state']['winner']]);
                // Keeps the final board. It is closed from the start.
                $final = $game->phases()->create([
                    'number' => $phase->number + 1, 'state' => $output['state'],
                    'deadline_at' => now(), 'resolved_at' => now(),
                ]);
                $this->announceEnd($game, $final);
            } else {
                $this->openPhase($game, $output['state'], $phase->number + 1);
            }
            GameUpdated::dispatch($game->id);

            return true;
        });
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
            if ($seat->missed_phases >= self::MISSES_BEFORE_FLAG) {
                $seat->flagged_at ??= now();
            }
            $seat->save();
        }
    }

    // ---- replacements (12.6) ----

    public function requestSeat(User $user, Seat $seat): SeatRequest
    {
        return $this->locked($seat->game_id, function (Game $game) use ($user, $seat) {
            $seat->refresh();
            $this->require($game->status === GameStatus::Active && $seat->flagged_at, 'This seat is not open.');
            $this->require(! $game->seats()->where('user_id', $user->id)->exists(), 'You are already in this game.');

            GameUpdated::dispatch($game->id);

            return $seat->requests()->firstOrCreate(['user_id' => $user->id]);
        });
    }

    public function approveRequest(User $host, SeatRequest $request): void
    {
        $this->locked($request->seat->game_id, function (Game $game) use ($host, $request) {
            $seat = $request->seat()->firstOrFail();
            $this->require($game->host_id === $host->id, 'Only the host can approve this.');
            $this->require($game->status === GameStatus::Active && $seat->flagged_at, 'This seat is not open.');
            $this->require($seat->requests()->whereKey($request->id)->exists(), 'This request is gone.');
            $this->require(! $game->seats()->where('user_id', $request->user_id)->exists(), 'This player is already in the game.');

            $seat->update(['user_id' => $request->user_id, 'taken_at' => now(), 'missed_phases' => 0, 'flagged_at' => null]);
            $this->messenger->handOver($seat);
            $seat->requests()->delete();
            if ($phase = $game->openPhase()->first()) {
                $phase->submissions()->where('seat_id', $seat->id)->delete();
                $phase->drawVotes()->where('seat_id', $seat->id)->delete();
            }
            GameUpdated::dispatch($game->id);
        });
    }

    // ---- helpers ----

    private function mustBeOpen(Phase $phase): Phase
    {
        $phase = $phase->fresh();
        $this->require(! $phase->resolved_at && $phase->deadline_at->isFuture(), 'This phase is closed.');

        return $phase;
    }

    private function openPhase(Game $game, array $state, int $number = 1): void
    {
        $hours = $state['phase'] === 'orders' ? $game->order_hours : $game->adjust_hours;
        $phase = $game->phases()->create(['number' => $number, 'state' => $state, 'deadline_at' => now()->addHours($hours)]);

        $deciders = $this->deciders($state);
        foreach ($game->seats()->get() as $seat) {
            SendAlert::dispatch('turn', $seat->id, $phase->id);
            // A reminder that does not fit the length of the phase is skipped.
            foreach ($deciders->contains($seat->power) ? SendAlert::REMINDERS : [] as $kind => $before) {
                if ($before < $hours) {
                    SendAlert::dispatch($kind, $seat->id, $phase->id)->delay($phase->deadline_at->copy()->subHours($before));
                }
            }
        }
    }

    private function announceEnd(Game $game, Phase $phase): void
    {
        $game->seats()->pluck('id')->each(fn (int $id) => SendAlert::dispatch('ended', $id, $phase->id));
    }

    private function isDue(Phase $phase): bool
    {
        if (! $phase->deadline_at->isFuture()) {
            return true;
        }
        $ready = $phase->submissions()->where('ready', true)->pluck('seat_id');

        return ! $phase->game->seats()->whereIn('power', $this->deciders($phase->state))->whereNotIn('id', $ready)->exists();
    }

    /** Survivors vote. A flagged seat counts as vacant (11.2). */
    public function canVote(Phase $phase, Seat $seat): bool
    {
        return ! $seat->flagged_at && $phase->fields($seat->power);
    }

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
        };

        return $powers->unique()->values();
    }
}
