<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\GameTestCase;

class NotesTest extends GameTestCase
{
    use RefreshDatabase;

    public function test_notes_are_only_for_whoever_wrote_them(): void
    {
        $game = $this->startedGame();
        $url = "/games/{$game->id}/notes";
        $notes = fn (string $power) => $this->actingAs($this->seat($game, $power)->user)->get("/games/{$game->id}")->inertiaProps('notes');
        $this->actingAs($this->seat($game, 'DE')->user)->put($url, ['notes' => 'France lies', 'over' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['France lies', ''], [$notes('DE'), $notes('FR')]);
        $this->actingAs($this->seat($game, 'DE')->user)->put($url, ['notes' => str_repeat('x', 10001), 'over' => 'France lies'])->assertSessionHasErrors('notes');
        $this->put($url, ['notes' => null, 'over' => 'France lies'])->assertSessionHasNoErrors();
        $this->assertSame('', $notes('DE'));
        $this->actingAs(User::factory()->create())->put($url, ['notes' => 'x', 'over' => ''])->assertNotFound();
    }

    public function test_a_second_device_does_not_wipe_out_the_first(): void
    {
        $game = $this->startedGame();
        $this->actingAs($this->seat($game, 'DE')->user);
        $put = fn (string $notes, string $over) => $this->put("/games/{$game->id}/notes", compact('notes', 'over'));
        $put('phone', '')->assertSessionHasNoErrors();
        $put('desk', '')->assertSessionHasErrors('over');
        $this->assertSame('phone', $this->seat($game, 'DE')->notes);
        $put('phone', '')->assertSessionHasNoErrors(); // the same once more, after an answer that got lost
        $put('phone, desk', 'phone')->assertSessionHasNoErrors();
        $this->assertSame('phone, desk', $this->seat($game, 'DE')->notes);
    }

    public function test_a_replacement_does_not_get_them_and_deleting_the_account_erases_them(): void
    {
        $game = $this->startedGame();
        foreach (['DE', 'FR'] as $power) {
            $this->seat($game, $power)->update(['notes' => 'secret']);
        }
        $seat = $this->seat($game, 'DE');
        $seat->update(['flagged_at' => now()]);
        $this->lobbies->takeSeat(User::factory()->create(), $seat);
        $this->actingAs($this->seat($game, 'FR')->user)->delete('/account', ['current_password' => 'password'])->assertRedirect('/login');
        $this->assertDatabaseMissing('seats', ['notes' => 'secret']);
    }
}
