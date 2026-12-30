<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('phase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['phase_id', 'seat_id']);
        });
        Schema::table('phases', function (Blueprint $table) {
            $table->unsignedSmallInteger('extra_days')->default(0); // agreed by the players (12.12)
            $table->unsignedInteger('lost_minutes')->default(0); // given back after an outage (12.13)
        });
        // One row: when the scheduler last ran.
        Schema::create('heartbeat', fn (Blueprint $table) => $table->timestamp('at'));
    }

    public function down(): void
    {
        Schema::dropIfExists('heartbeat');
        Schema::table('phases', fn (Blueprint $table) => $table->dropColumn(['extra_days', 'lost_minutes']));
        Schema::dropIfExists('time_votes');
    }
};
