<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A fixed set of seats that share messages. The public channel is the one with every seat.
 *
 * @property-read ?int $messages_max_id the newest message, where a query asked for it
 */
class Conversation extends Model
{
    protected $guarded = [];

    protected $casts = ['is_public' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(fn (Conversation $c) => $c->token ??= Str::random(12));
    }

    /** Addresses use a random name: a running number would tell players how much the others are writing. */
    public function getRouteKeyName(): string
    {
        return 'token';
    }

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** @return HasMany<Member, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
