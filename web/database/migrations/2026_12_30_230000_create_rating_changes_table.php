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
        // Games from before this table count for the season in which their last turn was opened. What leaving a seat cost was not kept.
        DB::statement(<<<'SQL'
            insert into rating_changes (user_id, game_id, amount, created_at)
            select s.user_id, s.game_id, s.rating_change, coalesce(p.ended_at, g.updated_at)
            from seats s join games g on g.id = s.game_id
            left join (select game_id, max(resolved_at) as ended_at from phases group by game_id) p on p.game_id = g.id
            where s.rating_change is not null and s.user_id is not null
            order by 4, g.id
            SQL);
    }

    public function down(): void
    {
        Schema::drop('rating_changes');
    }
};
