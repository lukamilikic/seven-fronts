<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->foreignId('host_id')->constrained('users');
            $table->string('invite_code', 12)->unique();
            $table->boolean('is_public');
            $table->string('status')->index();
            $table->unsignedSmallInteger('order_hours');
            $table->unsignedSmallInteger('adjust_hours');
            $table->string('winner')->nullable();
            $table->timestamps();
        });

        Schema::create('seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('power')->nullable();
            $table->unsignedSmallInteger('missed_phases')->default(0);
            $table->timestamp('flagged_at')->nullable();
            // When the current player sat down. A replacement must not see older private messages.
            $table->timestamp('taken_at');
            $table->timestamps();
            $table->unique(['game_id', 'user_id']);
            $table->unique(['game_id', 'power']);
        });

        Schema::create('seat_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['seat_id', 'user_id']);
        });

        Schema::create('phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->jsonb('state');
            $table->jsonb('results')->nullable();
            $table->timestamp('deadline_at')->index();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['game_id', 'number']);
        });
        DB::statement('CREATE UNIQUE INDEX phases_one_open_per_game ON phases (game_id) WHERE resolved_at IS NULL');

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('phase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $table->jsonb('orders');
            $table->boolean('ready');
            $table->timestamps();
            $table->unique(['phase_id', 'seat_id']);
        });

        Schema::create('draw_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('phase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['phase_id', 'seat_id']);
        });
    }

    public function down(): void
    {
        foreach (['draw_votes', 'submissions', 'phases', 'seat_requests', 'seats', 'games'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
