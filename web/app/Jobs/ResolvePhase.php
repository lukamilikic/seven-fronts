<?php

namespace App\Jobs;

use App\Services\GameService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Safe to queue twice: resolving checks under a lock that the phase is still open and due. */
class ResolvePhase implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $phaseId)
    {
        // People are waiting for this one, so saved orders and alerts come after it. Only messages and the news of a turn share its queue.
        $this->onQueue('turns');
    }

    public function handle(GameService $games): void
    {
        $games->resolve($this->phaseId);
    }

    /** The scheduler tries again every minute, and /up reports the phase once it is overdue. */
    public function failed(?Throwable $e): void
    {
        Log::critical("Phase {$this->phaseId} could not be resolved.", ['error' => $e?->getMessage()]);
    }
}
