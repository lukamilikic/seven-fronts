<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells only the people in the conversation, so nobody else learns that two powers are talking. */
class MessagePosted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param array<int> $userIds */
    public function __construct(private array $userIds) {}

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("users.$id"), $this->userIds);
    }

    /** Ahead of the alerts and of everything that can wait. */
    public function broadcastQueue(): string
    {
        return 'turns';
    }

    public function broadcastAs(): string
    {
        return 'message';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
