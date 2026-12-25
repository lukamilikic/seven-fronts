<?php

namespace App\Jobs;

use App\Services\GameService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Safe to queue twice: resolving checks under a lock that the phase is still open and due. */
class ResolvePhase implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $phaseId) {}

    public function handle(GameService $games): void
    {
        $games->resolve($this->phaseId);
    }
}
