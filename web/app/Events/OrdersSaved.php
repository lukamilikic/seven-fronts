<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells only the player's own other windows and devices to look again. */
class OrdersSaved implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(private int $userId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("users.{$this->userId}");
    }

    /** Ahead of the alerts and of everything that can wait. */
    public function broadcastQueue(): string
    {
        return 'turns';
    }

    public function broadcastAs(): string
    {
        return 'orders';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
