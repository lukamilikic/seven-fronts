<?php

namespace Tests\Feature;

use App\Models\Feedback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_players_send_feedback_and_only_the_owner_reads_it(): void
    {
        $this->withoutVite();
        [$owner, $player] = User::factory()->count(2)->create();
        $this->get('/feedback')->assertRedirect('/login');
        $this->actingAs($player)->post('/feedback', ['body' => ' '])->assertSessionHasErrors('body');
        $this->post('/feedback', ['body' => str_repeat('a', 2001)])->assertSessionHasErrors('body');
        $this->post('/feedback', ['body' => 'More maps', 'user_id' => $owner->id])->assertSessionHasNoErrors();
        $this->assertSame([$player->id], Feedback::pluck('user_id')->all());

        $form = fn (Page $page) => $page->component('Feedback')->where('rows', null);
        $this->get('/feedback')->assertInertia($form); // nobody is the owner until OWNER_ID is set
        config(['game.owner_id' => $owner->id]);
        $this->get('/feedback')->assertInertia($form)->assertDontSee('More maps');
        $this->actingAs($owner)->get('/feedback')->assertInertia(fn (Page $page) => $page->component('Feedback')
            ->has('rows', 1)->where('rows.0.player', $player->name)->where('rows.0.body', 'More maps')->where('more', false));
    }

    public function test_demo_players_send_feedback_without_an_account(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        config(['game.owner_id' => $owner->id]);
        for ($i = 0; $i < 30; $i++) {
            $this->from('/demo')->post('/feedback', ['body' => 'Fun', 'user_id' => $owner->id])->assertRedirect('/demo');
        }
        $this->post('/feedback', ['body' => 'Fun'])->assertTooManyRequests();
        $this->assertSame(30, Feedback::whereNull('user_id')->count());
        $this->actingAs($owner)->get('/feedback')->assertInertia(fn (Page $page) => $page->has('rows', 30)->where('rows.0.player', null));
    }

    public function test_feedback_has_an_hourly_limit(): void
    {
        $this->actingAs(User::factory()->create());
        for ($i = 0; $i < 10; $i++) {
            $this->post('/feedback', ['body' => 'Again'])->assertRedirect();
        }
        $this->post('/feedback', ['body' => 'Again'])->assertTooManyRequests();
    }
}
