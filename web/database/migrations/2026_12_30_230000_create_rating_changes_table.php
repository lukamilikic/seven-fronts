<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rating_changes', function (Blueprint $table) { // 14.6
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->integer('amount');
            $table->integer('rating')->nullable(); // afterwards. Not known for games from before this table
            $table->boolean('left')->default(false); // paid for leaving, and not at the end of a game
            $table->timestamp('created_at')->index();
            $table->index(['user_id', 'created_at']);
        });
        DB::statement('insert into rating_changes (user_id, game_id, amount, created_at) select s.user_id, s.game_id, s.rating_change, g.updated_at from seats s join games g on g.id = s.game_id where s.rating_change is not null and s.user_id is not null order by g.updated_at, g.id');
    }

    public function down(): void
    {
        Schema::drop('rating_changes');
    }
};
