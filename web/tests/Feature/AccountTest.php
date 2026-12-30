<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\User;
use App\Notifications\AddressChanged;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\GameTestCase;

class AccountTest extends GameTestCase
{
    use RefreshDatabase;

    public function test_a_new_password_signs_out_everyone_else(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'other', 'user_id' => $user->id, 'payload' => '', 'last_activity' => 0]);
        $new = ['password' => 'a new password'];

        $this->actingAs($user)->put('/account/password', $new + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertDatabaseCount('sessions', 1);
        $this->put('/account/password', $new + ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('a new password', $user->refresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other']);
        $this->assertAuthenticated();
    }

    public function test_a_forgotten_password_signs_out_whoever_is_in(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'intruder', 'user_id' => $user->id, 'payload' => '', 'last_activity' => 0]);
        $new = ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'a new password'];
        $this->post('/reset-password', $new)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'intruder']);
    }

    public function test_a_new_address_has_to_be_confirmed(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $old = $user->email;
        $taken = User::factory()->create()->email;
        $this->actingAs($user)->put('/account/email', ['email' => $taken, 'current_password' => 'password'])->assertSessionHasErrors('email');
        $this->put('/account/email', ['email' => 'New@example.test', 'current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('new@example.test', $user->refresh()->email);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentOnDemand(AddressChanged::class, fn ($n, $channels, $to) => $to->routes['mail'] === $old);
    }

    public function test_a_deleted_account_leaves_no_trace_of_the_person_and_no_hole_in_the_games(): void
    {
        $game = $this->startedGame();
        $user = $this->seat($game, 'FR')->user;
        $everyone = [$this->seat($game, 'DE')->id];
        $this->actingAs($user)->post("/games/{$game->id}/messages", ['seats' => $everyone, 'body' => 'hello'])->assertSessionHasNoErrors();
        $waiting = $this->lobbies->create($user, ['name' => 'Mine', 'is_public' => false, 'order_hours' => 24, 'adjust_hours' => 12]);
        $user->updatePushSubscription('https://fcm.googleapis.com/x', 'key', 'token');
        [$name, $email] = [$user->name, $user->email];

        $this->delete('/account', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->delete('/account', ['current_password' => 'password'])->assertRedirect('/login');
        $this->assertGuest();
        $user->refresh();
        $this->assertSame("Former player #$user->id", $user->name);
        $this->assertDatabaseMissing('users', ['name' => $name])->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertDatabaseCount('push_subscriptions', 0);
        $this->assertNull($waiting->fresh());
        $this->assertTrue($this->seat($game, 'FR')->isOpen());
        $this->assertSame(GameStatus::Active, $game->refresh()->status);
        $this->assertDatabaseCount('messages', 1);
        $this->post('/login', ['email' => $email, 'password' => 'password'])->assertSessionHasErrors();
    }

    public function test_an_eliminated_player_can_delete_the_account_while_the_game_goes_on(): void
    {
        $game = $this->position('orders', ['DE army BER', 'GB fleet LON'], ['BER' => 'DE', 'LON' => 'GB']);
        $user = $this->seat($game, 'FR')->user;
        $this->actingAs($user)->delete('/account', ['current_password' => 'password'])->assertRedirect('/login');
        $this->assertNotNull($user->refresh()->deleted_at);
        $this->assertSame(GameStatus::Active, $game->refresh()->status);
    }

    public function test_a_server_with_example_secrets_is_recognized(): void
    {
        config(['app.debug' => false, 'broadcasting.connections.reverb.secret' => 'something long']);
        $this->assertNull(AppServiceProvider::unsafe());
        config(['broadcasting.connections.reverb.secret' => 'local-secret']);
        $this->assertStringContainsString('REVERB_APP_SECRET', AppServiceProvider::unsafe());
        config(['app.debug' => true]);
        $this->assertStringContainsString('APP_DEBUG', AppServiceProvider::unsafe());
    }

    public function test_numbers_too_long_for_the_database_are_not_found(): void
    {
        $game = $this->startedGame();
        $long = str_repeat('9', 20);
        $this->actingAs($this->seat($game, 'FR')->user);
        foreach (["/games/$long", "/games/{$game->id}/99999999999", "/tutorial/$long", "/games/$long/messages"] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->put("/phases/$long/orders")->assertStatus(405);
    }
}
