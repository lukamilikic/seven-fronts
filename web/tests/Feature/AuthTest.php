<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

class AuthTest extends GameTestCase
{
    use RefreshDatabase;

    private const NEW = ['name' => 'Ada', 'email' => 'Ada@Example.test', 'password' => 'long enough', 'password_confirmation' => 'long enough'];

    public function test_guests_are_sent_to_sign_in(): void
    {
        foreach (['/', '/games/'.$this->lobby()->id] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->get('/login')->assertOk();
    }

    public function test_an_account_can_be_made_and_used(): void
    {
        $this->post('/register', ['tutorial_passed' => true] + self::NEW)->assertRedirect('/tutorial');
        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => 'ada@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'ADA@example.test', 'password' => 'long enough'])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_names_and_addresses_are_unique_whatever_the_case(): void
    {
        User::factory()->create(['name' => 'ada', 'email' => 'ada@example.test']);
        $this->post('/register', self::NEW)->assertSessionHasErrors(['name', 'email']);
        $this->post('/register', ['name' => ' <b>', 'password_confirmation' => 'other'] + self::NEW)->assertSessionHasErrors(['name', 'password']);
    }

    public function test_a_forgotten_password_can_be_reset_once(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $known = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);
        $unknown = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@example.test']);
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($mail) use (&$token) {
            return $token = $mail->token;
        });
        $reset = ['token' => $token, 'email' => $user->email, 'password' => 'brand new one', 'password_confirmation' => 'brand new one'];
        $this->get("/reset-password/$token?email={$user->email}")->assertInertia(fn (Page $page) => $page->component('Auth')
            ->where('mode', 'reset')->where('token', $token)->where('email', $user->email));
        $this->post('/reset-password', $reset)->assertRedirect('/login');
        $this->post('/reset-password', $reset)->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'brand new one'])->assertRedirect('/');
    }

    public function test_password_guessing_is_slowed_down(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'a@example.test', 'password' => 'x'])->assertRedirect();
        }
        $this->post('/login', ['email' => 'a@example.test', 'password' => 'x'])->assertTooManyRequests();
        $this->post('/login', ['email' => 'b@example.test', 'password' => 'x'])->assertRedirect();
    }

    public function test_an_invite_link_survives_signing_up(): void
    {
        $game = $this->lobby(['is_public' => false]);
        $this->get("/join/{$game->invite_code}")->assertRedirect('/login');
        $this->post('/register', self::NEW)->assertRedirect('/tutorial');
        $this->get('/tutorial/leave')->assertRedirect("/join/{$game->invite_code}");
        $this->get("/join/{$game->invite_code}")->assertRedirect("/games/{$game->id}");
        $this->post("/games/{$game->id}/join")->assertRedirect();
        $this->assertSame(2, $game->seats()->count());
    }
}
