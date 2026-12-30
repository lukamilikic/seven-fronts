<?php

use App\Jobs\ResolvePhase;
use App\Models\Phase;
use App\Services\Deadlines;
use App\Services\Deciding;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

// Finds what the queue missed: a phase whose resolution failed or whose job was lost is still open, and is retried here every minute.
// Before the deadline only the phases that someone sealed lately are looked at, so games left lying cost nothing.
Schedule::call(function (Deadlines $deadlines, Deciding $deciding) {
    // A long silence means that the site was down, and nobody could give orders. The time comes back before any turn is opened.
    DB::transaction(function () use ($deadlines) {
        $last = DB::table('heartbeat')->lockForUpdate()->value('at');
        if ($last && now()->diffInMinutes($last, true) > 10) {
            $deadlines->giveBack(Date::parse($last));
        }
        $last ? DB::table('heartbeat')->update(['at' => now()]) : DB::table('heartbeat')->insert(['at' => now()]);
    });
    Phase::whereNull('resolved_at')
        ->where(fn ($q) => $q->where('deadline_at', '<=', now())->orWhereHas('submissions', fn ($q) => $q->where('ready', true)->where('updated_at', '>', now()->subHour())))
        ->with('game.seats')->each(fn (Phase $phase) => $deciding->isDue($phase) && ResolvePhase::dispatch($phase->id));
})->everyMinute()->name('resolve-due-phases');
