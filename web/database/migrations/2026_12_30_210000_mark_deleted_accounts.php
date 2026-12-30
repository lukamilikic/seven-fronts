<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('deleted_at')->nullable());
        Schema::table('seats', fn (Blueprint $table) => $table->float('part_at_start')->nullable()); // 14.5
        DB::table('users')->where('email', 'like', 'former-%@invalid')->update(['deleted_at' => now(), 'rating' => 1000, 'rated_games' => 0]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('deleted_at'));
        Schema::table('seats', fn (Blueprint $table) => $table->dropColumn('part_at_start'));
    }
};
