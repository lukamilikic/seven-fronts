<?php

namespace App\Models;

use App\Enums\GameStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Game extends Model
{
    /** A practice game waits for its only player, so its deadline is far away. */
    public const PRACTICE_HOURS = 720;

    /** The first and the last year that can be drawn (11.3). */
    public const LAST_YEARS_DRAWN = [1945, 1950];

    protected $guarded = [];

    protected $casts = ['status' => GameStatus::class, 'is_public' => 'boolean', 'computers' => 'boolean', 'anonymous' => 'boolean', 'reliable' => 'boolean', 'grace' => 'boolean', 'reveal' => 'boolean', 'weekends_off' => 'boolean', 'last_year_drawn' => 'boolean', 'sharers' => 'array'];

    /** Every autumn from the first year on is the last one with a chance of one in three, so nobody can count on another. */
    public static function drawLastYear(): int
    {
        [$year, $latest] = self::LAST_YEARS_DRAWN;
        while ($year < $latest && random_int(1, 3) > 1) {
            $year++;
        }

        return $year;
    }

    /** The last year as far as anyone may know it (11.3). */
    public function knownLastYear(): int|string|null
    {
        return $this->last_year_drawn && in_array($this->status, [GameStatus::Lobby, GameStatus::Active], true) ? 'drawn' : $this->last_year;
    }

    /** Whether players are still only their powers to each other. */
    public function hidesNames(): bool
    {
        return $this->anonymous && in_array($this->status, [GameStatus::Lobby, GameStatus::Active], true);
    }

    /** Whether every private message lies open: the host chose so, and the game is over (12.15). */
    public function opensMessages(): bool
    {
        return $this->reveal && ! in_array($this->status, [GameStatus::Lobby, GameStatus::Active], true);
    }

    /** Once a game is over, everyone may talk. */
    public function allowsMessages(bool $public): bool
    {
        return $this->status !== GameStatus::Active || $this->press === 'all' || ($public && $this->press === 'public');
    }

    /** Public games are open to every account. Private ones need a seat or, for this session, the invite link. */
    public function visibleTo(User $user): bool
    {
        return $this->is_public || session("invited.{$this->id}") || $this->seats()->where('user_id', $user->id)->exists();
    }

    /** @return HasMany<Seat, $this> */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    /** @return HasMany<Conversation, $this> */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /** @return HasMany<Phase, $this> */
    public function phases(): HasMany
    {
        return $this->hasMany(Phase::class);
    }

    /** @return HasOne<Phase, $this> */
    public function openPhase(): HasOne
    {
        return $this->hasOne(Phase::class)->whereNull('resolved_at');
    }

    /** @return HasOne<Phase, $this> */
    public function latestPhase(): HasOne
    {
        return $this->hasOne(Phase::class)->ofMany('number', 'max');
    }
}
