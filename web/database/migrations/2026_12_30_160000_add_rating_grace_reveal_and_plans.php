<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->integer('rating')->default(1000); // section 14 of the rules
            $table->unsignedInteger('rated_games')->default(0);
            $table->index(['rated_games', 'rating']);
        });
        Schema::table('seats', function (Blueprint $table) {
            $table->integer('rating_change')->nullable();
            $table->boolean('grace_used')->default(false);
            $table->boolean('replaced')->default(false); // someone took it over (12.6)
        });
        Schema::table('games', function (Blueprint $table) {
            $table->boolean('grace')->default(false); // 12.14
            $table->boolean('reveal')->default(false); // 12.15
        });
        Schema::table('phases', fn (Blueprint $table) => $table->json('waited_for')->nullable());
        Schema::table('messages', fn (Blueprint $table) => $table->json('plan')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['rated_games', 'rating']);
            $table->dropColumn(['rating', 'rated_games']);
        });
        Schema::table('seats', fn (Blueprint $table) => $table->dropColumn(['rating_change', 'grace_used', 'replaced']));
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn(['grace', 'reveal']));
        Schema::table('phases', fn (Blueprint $table) => $table->dropColumn('waited_for'));
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('plan'));
    }
};
