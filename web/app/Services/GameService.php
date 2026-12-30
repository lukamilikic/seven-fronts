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

    /** Years in a row without any center changing hands before the game is a draw (11.4). */
    private const STILL_YEARS = 3;

    /** A practice game waits for its only player, so its deadline is far away. */
    private const PRACTICE_HOURS = 720;

    private const ACTIONS = [
        'orders' => ['hold', 'move', 'support', 'convoy'],
        'retreats' => ['retreat', 'disband'],
        'builds' => ['build', 'disband'],
    ];

    public function __construct(private Resolver $resolver, private Messenger $messenger, private ComputerPlayer $computer) {}

    // ---- lobby ----

    public function create(User $host, array $input): Game
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:80'],
            'is_public' => ['required', 'boolean'],
            'order_hours' => ['required', 'integer', Rule::in([24, 48, 72])],
            'adjust_hours' => ['required', 'integer', Rule::in([12, 24])],
            'last_year' => ['sometimes', 'nullable', 'integer', Rule::in([1943, 1946, 1950])],
            'computers' => ['sometimes', 'boolean'],
            'anonymous' => ['sometimes', 'boolean'],
            'press' => ['sometimes', Rule::in(['all', 'public', 'none'])],
            'reliable' => ['sometimes', 'boolean'],
        ])->validate();
        $this->require(! $data['is_public'] || $host->hasVerifiedEmail(), 'Confirm your email address before you start a public game.');

        return $this->open($host, $data);
    }

    private function open(User $host, array $data): Game
    {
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

    /** A private game against six computer players, which starts at once and moves on whenever the player seals. */
    public function practice(User $user): Game
    {
        $game = $this->open($user, [
            'name' => 'Practice', 'is_public' => false, 'computers' => true,
            'order_hours' => self::PRACTICE_HOURS, 'adjust_hours' => self::PRACTICE_HOURS,
        ]);
        $this->fill($user, $game);

        return $game->refresh();
    }

    /** The host stops waiting: computer players take the seats that are left, and the game starts. */
    public function fill(User $user, Game $game): void
    {
        $this->locked($game->id, function (Game $game) use ($user) {
            $this->require($game->status === GameStatus::Lobby, 'This game has already started.');
            $this->require($game->host_id === $user->id, 'Only the host can do that.');
            for ($i = $game->seats()->count(); $i < count($this->resolver->map()['powers']); $i++) {
                $game->seats()->create(['user_id' => null, 'taken_at' => now()]);
            }
            $this->start($game);
            GameUpdated::dispatch($game->id);
        });
    }

    /** The same settings for the same people. The first of them to ask opens the game, and the others join it. */
    public function rematch(User $user, Game $game): Game
    {
        return $this->locked($game->id, function (Game $game) use ($user) {
            $this->require(! in_array($game->status, [GameStatus::Lobby, GameStatus::Active], true), 'This game is not over yet.');
            $this->seatOf($user, $game);
            $next = $game->rematch_id ? Game::find($game->rematch_id) : null;
            if ($next) {
                if ($next->status === GameStatus::Lobby && ! $next->seats()->where('user_id', $user->id)->exists()) {
                    $this->join($user, $next, $next->invite_code);
                }

                return $next;
            }
            $next = $this->open($user, ['name' => Str::limit($game->name, 70, '').' again', 'is_public' => false]
                + $game->only('order_hours', 'adjust_hours', 'last_year', 'computers', 'anonymous', 'press', 'reliable'));
            $game->update(['rematch_id' => $next->id]);
            GameUpdated::dispatch($game->id);

            return $next;
        });
    }

    /** Before the start a player may leave, and a host who leaves takes the game along. */
    public function leave(User $user, Game $game): void
    {
        $this->locked($game->id, function (Game $game) use ($user) {
            $seat = $this->seatOf($user, $game);
            $this->require($game->status === GameStatus::Lobby, 'This game has already started.');
            GameUpdated::dispatch($game->id);
            $game->host_id === $user->id ? $game->delete() : $seat->delete();
        });
    }

    /** Opens the player's seat at once, instead of after two missed turns (12.7). */
    public function resign(User $user, Game $game): void
    {
        $this->locked($game->id, function (Game $game) use ($user) {
            $seat = $this->seatOf($user, $game);
            $this->require($game->status === GameStatus::Active && ! $seat->flagged_at, 'You cannot give up this seat.');
            $seat->update(['flagged_at' => now()]);
            GameUpdated::dispatch($game->id);
            $phase = $game->openPhase()->first();
            if (! $this->playedByPeople($game)) {
                $this->finish($game, GameStatus::Ended);
            } elseif ($this->allAgree($game, $phase)) {
                $this->finish($game, GameStatus::Drawn); // only this player had not voted
            } else {
                $this->letComputersOrder($game, $phase);
                if ($this->isDue($phase)) {
                    ResolvePhase::dispatch($phase->id)->afterCommit();
                }
            }
        });
    }

    /** The seventh player starts the game. */
    public function join(User $user, Game $game, ?string $inviteCode = null): Seat
    {
        return $this->locked($game->id, function (Game $game) use ($user, $inviteCode) {
            $this->require($game->status === GameStatus::Lobby, 'This game has already started.');
            $this->require(! $game->is_public || $user->hasVerifiedEmail(), 'Confirm your email address before you join a public game.');
            $this->require(! $game->reliable || $user->isReliable(), 'This game is for players who rarely miss a turn or give up their seat.');
            $this->require($game->is_public || hash_equals($game->invite_code, (string) $inviteCode), 'This game needs an invite link.');
            $this->require(! $game->seats()->where('user_id', $user->id)->exists(), 'You are already in this game.');

            $game->seats()->create(['user_id' => $user->id, 'taken_at' => now()]);
            if ($game->seats()->count() === count($this->resolver->map()['powers'])) {
                $this->start($game);
            }

            GameUpdated::dispatch($game->id);

            return $game->seats()->where('user_id', $user->id)->firstOrFail(); // the start deals new ones
        });
    }

    private function start(Game $game): void
    {
        $powers = array_keys($this->resolver->map()['powers']);
        // New rows in the order of the powers, so that nothing about a seat tells when its player joined.
        $players = $game->seats()->get(['user_id', 'taken_at'])->shuffle()->values();
        $game->seats()->delete();
        foreach ($players as $i => $player) {
            $game->seats()->create($player->only('user_id', 'taken_at') + ['power' => $powers[$i]]);
        }
        $game->update(['status' => GameStatus::Active]);
        $this->messenger->between($game, $game->seats()->pluck('id'));
        $this->openPhase($game, $this->opening());
    }

    /** The board before the first turn. */
    public function opening(): array
    {
        $map = $this->resolver->map();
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

        return [
            'year' => $map['startYear'], 'season' => 'spring', 'phase' => 'orders',
            'units' => $units, 'centers' => $centers,
        ];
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

    /**
     * Replaces the player's orders for the phase. Resolves early once everyone awaited is ready (12.2).
     * `$over` is the version that the player saw, if the page says so: '' for none.
     */
    public function saveOrders(User $user, Phase $phase, array $orders, bool $ready, ?string $over = null): void
    {
        $this->locked($phase->game_id, function (Game $game) use ($user, $phase, $orders, $ready, $over) {
            $phase = $this->mustBeOpen($phase);
            $seat = $this->seatOf($user, $game);
            $this->require($this->deciders($phase->state)->contains($seat->power), 'You have nothing to decide in this phase.');

            $kind = $phase->state['phase'];
            $clean = $this->checkOrders($orders, $kind, $ready);

            $saved = $phase->submissions()->where('seat_id', $seat->id)->first();
            $this->require($over === null || $over === ($saved?->version() ?? ''), 'You saved other orders in another window or on another device. Nothing was replaced. Save again if these are the ones you want.');

            $phase->submissions()->updateOrCreate(['seat_id' => $seat->id], ['orders' => $clean, 'ready' => $ready]);
            OrdersSaved::dispatch($user->id);
            if ($clean !== [] && $kind === 'orders') {
                $returned = $seat->flagged_at !== null;
                $seat->update(['missed_phases' => 0, 'flagged_at' => null]); // 12.5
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
        $voters = $game->seats()->get()->filter(fn (Seat $s) => $this->canVote($phase, $s))->pluck('id');

        return $voters->isNotEmpty() && $phase->drawVotes()->whereIn('seat_id', $voters)->count() === $voters->count();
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

            [$status, $winner, $sharers] = $this->ending($game, $phase->state, $output['state']);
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

    /**
     * Whether the game is over once this phase has led to that board, and how (section 11).
     *
     * @return array{?GameStatus, ?string, ?array} the status, the winner, and who shares a draw
     */
    private function ending(Game $game, array $before, array $after): array
    {
        if ($after['phase'] === 'finished') {
            return [GameStatus::Won, $after['winner'], null];
        }
        $yearIsOver = $before['season'] === 'autumn' && $before['phase'] !== 'builds' && ($after['phase'] === 'builds' || $after['season'] === 'spring');
        if ($yearIsOver && $game->last_year && $before['year'] >= $game->last_year) {
            $counts = array_count_values($after['centers']);
            $leaders = array_keys($counts, max($counts));
            $leaders = $this->withoutTheGone($game, $leaders); // a tie goes to whoever is still there (12.8)

            return count($leaders) === 1 ? [GameStatus::Won, $leaders[0], null] : [GameStatus::Drawn, null, $this->inOrder($leaders)];
        }
        if ($yearIsOver && $this->nothingMoved($game, $before['year'], $after['centers'])) {
            return [GameStatus::Drawn, null, $this->survivors($game, new Phase(['state' => $after]))];
        }

        return $this->playedByPeople($game, $after) ? [null, null, null] : [GameStatus::Ended, null, null];
    }

    private function survivors(Game $game, Phase $board): array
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
    private function playedByPeople(Game $game, ?array $state = null): bool
    {
        $board = new Phase(['state' => $state ?? $game->openPhase()->first()->state]);
        $people = $game->seats()->whereNotNull('user_id')->get()->filter(fn (Seat $s) => $board->fields($s->power));

        // With computers at hand a game could run on for years after the last person left it.
        $computers = $game->computers || $game->seats()->whereNull('user_id')->exists();

        return $people->contains(fn (Seat $s) => ! $s->flagged_at || ! $computers);
    }

    /** Ends the game in the middle of a phase, whose board stays the last one. */
    private function finish(Game $game, GameStatus $status): void
    {
        $phase = $game->openPhase()->first();
        $phase->update(['resolved_at' => now()]);
        $game->update(['status' => $status, 'sharers' => $status === GameStatus::Drawn ? $this->survivors($game, $phase) : null]);
        $this->announceEnd($game, $phase);
    }

    /** Computer players write and seal their orders as the phase opens. They see the board and nothing else. */
    private function letComputersOrder(Game $game, Phase $phase): void
    {
        $deciders = $this->deciders($phase->state);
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

    // ---- replacements (12.6) ----

    /** The first volunteer gets the seat. A private game is only visible to people with its invite link. */
    public function takeSeat(User $user, Seat $seat): void
    {
        $this->locked($seat->game_id, function (Game $game) use ($user, $seat) {
            $seat->refresh();
            $this->require($game->status === GameStatus::Active && $seat->isOpen(), 'This seat is not open.');
            $this->require(! $game->seats()->where('user_id', $user->id)->exists(), 'You are already in this game.');

            $this->require(! $game->is_public || $user->hasVerifiedEmail(), 'Confirm your email address before you join a public game.');

            $this->require(! $game->reliable || $user->isReliable(), 'This game is for players who rarely miss a turn or give up their seat.');

            $phase = $game->openPhase()->first();
            $seat->user?->increment('seats_left');
            $seat->update([
                'user_id' => $user->id, 'taken_at' => now(), 'missed_phases' => 0, 'missed_total' => 0, 'flagged_at' => null,
                'seen_phase' => $phase ? $phase->number - 1 : 0,
            ]);
            $this->messenger->handOver($seat);
            if ($phase) {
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
        $this->require(! $phase->resolved_at && $phase->deadline_at->isFuture(), 'This turn is over. The board has changed since you opened it.');

        return $phase;
    }

    private function openPhase(Game $game, array $state, int $number = 1): void
    {
        $hours = $state['phase'] === 'orders' ? $game->order_hours : $game->adjust_hours;
        $phase = $game->phases()->create(['number' => $number, 'state' => $state, 'deadline_at' => now()->addHours($hours)]);

        $this->letComputersOrder($game, $phase);
        $deciders = $this->deciders($state);
        if ($this->isDue($phase)) {
            ResolvePhase::dispatch($phase->id)->afterCommit(); // only computers have something to decide
        }
        if ($game->order_hours === self::PRACTICE_HOURS) {
            return;
        }
        $people = $game->seats()->whereNotNull('user_id')->get();
        foreach ($people as $seat) {
            // Alone among computers, the player has just made the turn open and is watching it.
            if ($people->count() > 1) {
                SendAlert::dispatch('turn', $seat->id, $phase->id);
            }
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
        $people = $game->seats()->whereNotNull('user_id')->pluck('id');
        ($people->count() > 1 ? $people : collect())->each(fn (int $id) => SendAlert::dispatch('ended', $id, $phase->id));
    }

    public function isDue(Phase $phase): bool
    {
        if (! $phase->deadline_at->isFuture()) {
            return true;
        }
        $ready = $phase->submissions()->where('ready', true)->pluck('seat_id');

        return $this->awaited($phase->game, $phase->state)->whereNotIn('id', $ready)->isEmpty();
    }

    /** Seats that hold up the phase until they seal (12.2). A public game waits for open ones only if nobody else decides. */
    public function awaited(Game $game, array $state): Collection
    {
        $deciding = $game->seats->whereIn('power', $this->deciders($state));
        $active = $deciding->whereNull('flagged_at');

        return $game->is_public && $active->isNotEmpty() ? $active : $deciding;
    }

    /** Survivors vote. An open seat and a computer player do not (11.2). */
    public function canVote(Phase $phase, Seat $seat): bool
    {
        return ! $seat->isOpen() && $phase->fields($seat->power);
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
