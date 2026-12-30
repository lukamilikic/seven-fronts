<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->string('press')->default('all')); // all, public or none

        // Older draws did not record who shares them. After a last year that is only whoever was tied for the lead (11.3).
        foreach (DB::table('games')->where('status', 'drawn')->whereNull('sharers')->whereNotNull('last_year')->get(['id', 'last_year']) as $game) {
            $final = json_decode(DB::table('phases')->where('game_id', $game->id)->orderByDesc('number')->value('state'), true);
            if ($final['phase'] === 'finished' && $final['year'] >= $game->last_year) {
                $counts = array_count_values($final['centers']);
                DB::table('games')->where('id', $game->id)->update(['sharers' => json_encode(array_keys($counts, max($counts), true))]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('press'));
    }
};
