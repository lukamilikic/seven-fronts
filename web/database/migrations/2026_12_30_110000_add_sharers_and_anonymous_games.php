<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->jsonb('sharers')->nullable(); // the powers that share a draw. null in older games: every survivor
            $table->boolean('anonymous')->default(false); // names stay hidden until the game is over
        });
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn(['sharers', 'anonymous']));
    }
};
