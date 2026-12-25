<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intercepts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['seat_id', 'message_id']);
        });

        // Messages written before intercepts existed were promised to stay private, so they do.
        Schema::table('messages', fn (Blueprint $table) => $table->boolean('interceptable')->default(false));
        Schema::table('messages', fn (Blueprint $table) => $table->boolean('interceptable')->default(true)->change());
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('interceptable'));
        Schema::drop('intercepts');
    }
};
