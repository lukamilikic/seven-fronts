<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Seat extends Model
{
    protected $guarded = [];

    protected $casts = ['flagged_at' => 'datetime', 'taken_at' => 'datetime'];

    /** A seat without a player is played by the computer. */
    public function isComputer(): bool
    {
        return $this->user_id === null;
    }

    public function playerName(): string
    {
        return $this->isComputer() ? 'Computer' : $this->user->name;
    }

    /** Whether someone may take this seat over (12.6). */
    public function isOpen(): bool
    {
        return $this->isComputer() || $this->flagged_at !== null;
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function intercepts(): HasMany
    {
        return $this->hasMany(Intercept::class);
    }
}
