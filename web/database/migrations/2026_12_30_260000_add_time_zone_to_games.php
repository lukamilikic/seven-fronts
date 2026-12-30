<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where the weekend of a game that rests on weekends is counted (12.1).
        Schema::table('games', fn (Blueprint $table) => $table->string('time_zone', 64)->default('UTC'));
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('time_zone'));
    }
};
