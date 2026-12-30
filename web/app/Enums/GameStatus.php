<?php

namespace App\Enums;

enum GameStatus: string
{
    case Lobby = 'lobby';
    case Active = 'active';
    case Won = 'won';
    case Drawn = 'drawn';
    /** Nobody who plays is left: only computer players, or no one at all. */
    case Ended = 'ended';
}
