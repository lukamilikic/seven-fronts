<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One phase of a game. `state` is the board as the phase begins, in the resolver's format. */
class Phase extends Model
{
    protected $guarded = [];

    protected $casts = [
        'state' => 'array',
        'results' => 'array',
        'waited_for' => 'array',
        'deadline_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** For example "Spring 1939, orders". */
    public function label(): string
    {
        return ucfirst($this->state['season'])." {$this->state['year']}, {$this->state['phase']}";
    }

    public function centers(string $power): int
    {
        return count(array_keys($this->state['centers'], $power, true));
    }

    /** Whether this power is still in the game (10.5). */
    public function fields(string $power): bool
    {
        return in_array($power, $this->state['centers'], true) || in_array($power, array_column($this->state['units'], 'power'), true);
    }

    /** @return HasMany<Submission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** @return HasMany<DrawVote, $this> */
    public function drawVotes(): HasMany
    {
        return $this->hasMany(DrawVote::class);
    }

    /** @return HasMany<TimeVote, $this> */
    public function timeVotes(): HasMany
    {
        return $this->hasMany(TimeVote::class);
    }
}
