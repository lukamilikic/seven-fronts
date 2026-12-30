<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** How games begin, and who sits in them: joining, leaving, rematches and replacements (12.6 to 12.11, 12.16). */
class Lobby
{
    use ChangesGames;

    public function __construct(private Resolver $resolver, private Messenger $messenger, private GameService $games, private Endings $endings) {}

    public function create(User $host, array $input): Game
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:80'],
            'is_public' => ['required', 'boolean'],
            'order_hours' => ['required', 'integer', Rule::in([24, 48, 72])],
            'adjust_hours' => ['required', 'integer', Rule::in([12, 24])],
            'last_year' => ['sometimes', 'nullable', Rule::in([1943, 1946, 1950, 'drawn'])],
            'computers' => ['sometimes', 'boolean'],
            'anonymous' => ['sometimes', 'boolean'],
            'press' => ['sometimes', Rule::in(['all', 'public', 'none'])],
            'reliable' => ['sometimes', 'boolean'],
            'grace' => ['sometimes', 'boolean'],
            'reveal' => ['sometimes', 'boolean'],
            'weekends_off' => ['sometimes', 'boolean'],
            'time_zone' => ['sometimes', 'nullable', 'string'], // sent by the browser, not chosen
        ])->validate();
        // Where the host lives would be a hint at who they are.
        $data['time_zone'] = ($data['weekends_off'] ?? false) && ! ($data['anonymous'] ?? false) ? User::zone($data['time_zone'] ?? null) : 'UTC';
        $this->require(! $data['is_public'] || $host->hasVerifiedEmail(), 'Confirm your email address before you start a public game.');

        return $this->open($host, $data);
    }

    private function open(User $host, array $data): Game
    {
        if (($data['last_year'] ?? null) === 'drawn') { // 11.3
            $data = ['last_year' => Game::drawLastYear(), 'last_year_drawn' => true] + $data;
        }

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
            'order_hours' => Game::PRACTICE_HOURS, 'adjust_hours' => Game::PRACTICE_HOURS,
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
                + ['last_year' => $game->last_year_drawn ? 'drawn' : $game->last_year]
                + $game->only('order_hours', 'adjust_hours', 'computers', 'anonymous', 'press', 'reliable', 'grace', 'reveal', 'weekends_off', 'time_zone'));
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

    /** For an account that is about to go: leaves the games that wait, and gives up the seats in the others. */
    public function leaveAll(User $user): void
    {
        foreach ($user->seats()->with('game')->get() as $seat) {
            if ($seat->game->status === GameStatus::Lobby) {
                $this->leave($user, $seat->game);
            } elseif ($seat->game->status === GameStatus::Active && ! $seat->flagged_at && $seat->game->openPhase?->fields($seat->power) !== false) { // a power that is out has no seat to give up
                $this->games->resign($user, $seat->game);
            }
        }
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
            $this->requireStranger($user, $game);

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
        // In a rematch nobody plays the same power again, where that can be arranged.
        $had = Seat::whereRelation('game', 'rematch_id', $game->id)->whereNotNull('user_id')->pluck('power', 'user_id');
        for ($i = 0; $i < 100 && $players->contains(fn (Seat $s, int $at) => $s->user_id && $had->get($s->user_id) === $powers[$at]); $i++) {
            $players = $players->shuffle()->values();
        }
        $game->seats()->delete();
        foreach ($players as $i => $player) {
            $game->seats()->create($player->only('user_id', 'taken_at') + ['power' => $powers[$i]]);
        }
        $game->update(['status' => GameStatus::Active]);
        $this->messenger->between($game, $game->seats()->pluck('id'));
        $this->games->openPhase($game, $this->resolver->opening());
    }

    /** The first volunteer gets the seat. A private game is only visible to people with its invite link. */
    public function takeSeat(User $user, Seat $seat): void
    {
        $this->locked($seat->game_id, function (Game $game) use ($user, $seat) {
            $seat->refresh();
            $this->require($game->status === GameStatus::Active && $seat->isOpen(), 'This seat is not open.');
            $this->require(! $game->seats()->where('user_id', $user->id)->exists(), 'You are already in this game.');

            $this->require(! $game->is_public || $user->hasVerifiedEmail(), 'Confirm your email address before you join a public game.');

            $this->require(! $game->reliable || $user->isReliable(), 'This game is for players who rarely miss a turn or give up their seat.');

            $this->requireStranger($user, $game);

            $phase = $game->openPhase()->first();
            $this->require(! $phase || $phase->fields($seat->power), 'This power is out of the game.');
            if ($seat->user && ! $seat->user->deleted_at) {
                $this->endings->chargeForLeaving($seat);
            }
            $seat->update([
                'replaced' => true, 'part_at_start' => $phase ? $this->endings->partNow($phase, $seat->power) : null, 'grace_used' => false, 'notes' => null,
                'user_id' => $user->id, 'taken_at' => now(), 'missed_phases' => 0, 'missed_total' => 0, 'flagged_at' => null,
                'seen_phase' => $phase ? $phase->number - 1 : 0,
            ]);
            $this->messenger->handOver($seat);
            if ($phase) {
                $phase->submissions()->where('seat_id', $seat->id)->delete();
                $phase->drawVotes()->where('seat_id', $seat->id)->delete();
                $phase->timeVotes()->where('seat_id', $seat->id)->delete();
            }
            GameUpdated::dispatch($game->id);
        });
    }

    /** One person with two accounts looks the same as two people in one home, who can play a private game (12.16). */
    private function requireStranger(User $user, Game $game): void
    {
        $this->require(! $game->is_public || ! $user->address_hash || ! $game->seats()->whereRelation('user', 'address_hash', $user->address_hash)->exists(),
            'Someone in this game signs in from the same address as you. People who share a home can play together in a private game.');
    }
}
