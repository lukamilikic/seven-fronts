<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A seat's place in a conversation: how far its player has read, and whether it is muted.
 *
 * @property-read ?int $messages_max_id the newest message, where a query asked for it
 * @property-read int $unread how many are new, where a query counted them
 */
class Member extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['muted' => 'boolean'];

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<Seat, $this> */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id', 'conversation_id');
    }
}
