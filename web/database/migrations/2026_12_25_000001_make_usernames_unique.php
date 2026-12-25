<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX users_name_unique ON users (lower(name))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX users_name_unique');
    }
};
