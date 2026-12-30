<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->boolean('weekends_off')->default(false)); // 12.1
        Schema::table('seats', fn (Blueprint $table) => $table->text('notes')->nullable());
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('weekends_off'));
        Schema::table('seats', fn (Blueprint $table) => $table->dropColumn('notes'));
    }
};
