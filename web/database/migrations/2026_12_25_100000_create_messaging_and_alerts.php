<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A conversation is a fixed set of seats: two, some, or the whole game.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->string('key'); // its seat ids in order, so the same people always share one conversation
            $table->boolean('is_public');
            $table->timestamps();
            $table->unique(['game_id', 'key']);
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('read_to')->default(0); // the last message id this player has seen
            $table->boolean('muted')->default(false);
            $table->unique(['conversation_id', 'seat_id']);
            $table->index('seat_id');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->text('body');
            $table->timestamp('created_at');
            $table->index(['conversation_id', 'id']);
        });

        // A replacement sees only private messages with a higher id than this (rule 12.6).
        Schema::table('seats', fn (Blueprint $table) => $table->unsignedBigInteger('messages_after')->default(0));

        Schema::table('users', function (Blueprint $table) {
            $table->jsonb('muted_alerts')->default('[]');
            $table->boolean('email_alerts')->default(true);
            $table->string('quiet_from', 5)->nullable();
            $table->string('quiet_to', 5)->nullable();
            $table->string('timezone')->default('UTC');
        });

        // Games that started before messaging existed get their public channel too.
        DB::statement("INSERT INTO conversations (game_id, key, is_public, created_at, updated_at)
            SELECT game_id, string_agg(id::text, '-' ORDER BY id), true, now(), now() FROM seats WHERE power IS NOT NULL GROUP BY game_id");
        DB::statement('INSERT INTO members (conversation_id, seat_id) SELECT c.id, s.id FROM conversations c JOIN seats s ON s.game_id = c.game_id');
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['muted_alerts', 'email_alerts', 'quiet_from', 'quiet_to', 'timezone']));
        Schema::table('seats', fn (Blueprint $table) => $table->dropColumn('messages_after'));
        foreach (['messages', 'members', 'conversations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
