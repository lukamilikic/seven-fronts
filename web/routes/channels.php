<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('games.{game}', fn (User $user, Game $game) => $game->visibleTo($user));
Broadcast::channel('users.{id}', fn (User $user, int $id) => $user->id === $id);
