<?php

use App\Jobs\ResolvePhase;
use App\Models\Phase;
use Illuminate\Support\Facades\Schedule;

// A phase whose resolution failed is still open and overdue, so it is retried here every minute.
Schedule::call(function () {
    Phase::whereNull('resolved_at')->where('deadline_at', '<=', now())->pluck('id')
        ->each(fn (int $id) => ResolvePhase::dispatch($id));
})->everyMinute()->name('resolve-due-phases');
