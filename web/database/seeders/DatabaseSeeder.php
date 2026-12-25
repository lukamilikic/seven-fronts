<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\GameService;
use Illuminate\Database\Seeder;

/** For local play: player1@example.test to player7@example.test, password "password", in one started game. */
class DatabaseSeeder extends Seeder
{
    public function run(GameService $games): void
    {
        $players = collect(range(1, 7))->map(fn (int $i) => User::factory()->create(['name' => "Player $i", 'email' => "player$i@example.test"]));
        $game = $games->create($players[0], ['name' => 'Practice game', 'is_public' => true, 'order_hours' => 24, 'adjust_hours' => 12]);
        $players->skip(1)->each(fn (User $user) => $games->join($user, $game));
    }
}
