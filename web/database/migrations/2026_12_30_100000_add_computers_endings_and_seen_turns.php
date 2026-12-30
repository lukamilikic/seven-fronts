<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedSmallInteger('last_year')->nullable(); // null: no limit
            $table->boolean('computers')->default(false); // whether the computer plays seats that stand open
            $table->foreignId('rematch_id')->nullable()->constrained('games')->nullOnDelete();
        });
        Schema::table('seats', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change(); // null: a computer player
            $table->unsignedInteger('seen_phase')->default(0); // the last resolved phase this player has watched
            $table->unsignedInteger('intercept_phase')->default(0); // the phase of the last attempt to intercept
            $table->unsignedSmallInteger('missed_total')->default(0);
        });
        // Nobody has to watch turns from before the reveal existed.
        DB::statement('UPDATE seats SET seen_phase = coalesce((SELECT max(number) FROM phases WHERE game_id = seats.game_id AND resolved_at IS NOT NULL), 0)');

        Schema::table('conversations', fn (Blueprint $table) => $table->string('token', 12)->nullable()->unique());
        DB::statement('UPDATE conversations SET token = substr(md5(random()::text || id::text), 1, 12)');
        Schema::table('conversations', fn (Blueprint $table) => $table->string('token', 12)->nullable(false)->change());

        Schema::table('messages', function (Blueprint $table) {
            $table->unsignedInteger('number')->default(0); // counts within its conversation, so ids say nothing about anyone else
            $table->unsignedInteger('phase')->default(1); // the phase it was written in
        });
        DB::statement('UPDATE messages SET number = n.number FROM (SELECT id, row_number() OVER (PARTITION BY conversation_id ORDER BY id) AS number FROM messages) n WHERE n.id = messages.id');
        DB::statement('UPDATE messages SET phase = coalesce((SELECT max(p.number) FROM phases p JOIN conversations c ON c.game_id = p.game_id
            WHERE c.id = messages.conversation_id AND p.created_at <= messages.created_at), 1)');
        Schema::table('messages', fn (Blueprint $table) => $table->unique(['conversation_id', 'number']));

        Schema::table('users', function (Blueprint $table) {
            $table->string('address_hash', 64)->nullable();
            $table->unsignedSmallInteger('seats_left')->default(0); // seats given up or lost to a replacement
        });
        // Accounts from before confirmation was asked for keep all they could do.
        DB::statement('UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL');
        Schema::table('feedback', fn (Blueprint $table) => $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('feedback', fn (Blueprint $table) => $table->dropConstrainedForeignId('game_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['address_hash', 'seats_left']));
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn(['number', 'phase']));
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn('token'));
        Schema::table('seats', fn (Blueprint $table) => $table->dropColumn(['seen_phase', 'intercept_phase', 'missed_total']));
        Schema::table('games', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rematch_id');
            $table->dropColumn(['last_year', 'computers']);
        });
    }
};
