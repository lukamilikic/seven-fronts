<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells open pages to reload. It carries no game data, so it can never leak any. */
class GameUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(private int $gameId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("games.{$this->gameId}");
    }

    /** Right behind the turns, so that a slow mail or push service never keeps a page waiting. */
    public function broadcastQueue(): string
    {
        return 'turns';
    }

    public function broadcastAs(): string
    {
        return 'updated';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
