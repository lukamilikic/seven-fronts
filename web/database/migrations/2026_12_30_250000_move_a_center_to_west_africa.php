<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The map has a center in West Africa in place of the one in Brazil. Whoever owns the old one gets the new one, so that games on the way go on. */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('BRA', 'WAF');
    }

    public function down(): void
    {
        $this->move('WAF', 'BRA');
    }

    private function move(string $from, string $to): void
    {
        DB::statement("UPDATE phases SET state = jsonb_set(state #- array['centers', ?], array['centers', ?], state #> array['centers', ?]) WHERE state #> array['centers', ?] IS NOT NULL", [$from, $to, $from, $from]);
    }
};
