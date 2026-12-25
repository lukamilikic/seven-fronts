<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A vote for a draw. There is no record of a vote against: not voting is enough. */
class DrawVote extends Model
{
    protected $guarded = [];
}
