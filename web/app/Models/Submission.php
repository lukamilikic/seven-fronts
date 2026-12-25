<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One player's saved orders for one phase. */
class Submission extends Model
{
    protected $guarded = [];

    protected $casts = ['orders' => 'array', 'ready' => 'boolean'];
}
