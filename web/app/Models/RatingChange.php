<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every step a rating has taken, so that a season can be added up (14.6). */
class RatingChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['left' => 'boolean'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
