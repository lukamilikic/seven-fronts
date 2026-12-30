<?php

use App\Jobs\ResolvePhase;
use App\Models\Phase;
use App\Services\GameService;
use Illuminate\Support\Facades\Schedule;

// Finds what the queue missed: a phase whose resolution failed or whose job was lost is still open, and is retried here every minute.
Schedule::call(function (GameService $games) {
    Phase::whereNull('resolved_at')
        ->where(fn ($q) => $q->where('deadline_at', '<=', now())->orWhereRelation('submissions', 'ready', true))
        ->with('game.seats')->each(fn (Phase $phase) => $games->isDue($phase) && ResolvePhase::dispatch($phase->id));
})->everyMinute()->name('resolve-due-phases');
