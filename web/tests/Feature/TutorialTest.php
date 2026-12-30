<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tutorial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

class TutorialTest extends GameTestCase
{
    use RefreshDatabase;

    /** What the texts promise, so a change to the map or the rules cannot quietly make them wrong. */
    private const OUTCOMES = [
        1 => 'PAR moved, AQU moved',
        2 => 'PAR bounced, HAM bounced',
        3 => 'PAR bounced, CHN held, LOW held',
        4 => 'PAR moved, CHN supported, LOW held out',
        5 => 'PAR bounced, LOW held, HAM bounced, RHI support_cut',
        6 => 'AQU moved, CHN convoyed',
        7 => 'PRO held out, MIL moved, WME supported',
        8 => 'PRO retreated',
        9 => 'LOW held, RHI held',
        10 => 'PAR built, AQU built',
        11 => 'PAR moved, NTH supported, LOW held out',
        12 => 'LOW moved, NTH moved',
    ];

    public function test_a_new_player_can_pass_every_step_and_only_then_has_passed(): void
    {
        $this->post('/register', ['name' => 'Ada', 'email' => 'ada@example.test', 'password' => 'long enough']);
        $user = User::sole();
        $tutorial = app(Tutorial::class);
        $this->assertCount(Tutorial::count(), self::OUTCOMES);

        foreach (self::OUTCOMES as $number => $outcome) {
            $this->assertFalse($user->refresh()->tutorial_passed);
            $this->get('/tutorial')->assertInertia(fn (Page $page) => $page->component('Tutorial')->where('step.number', $number)->where('attempt', null)->missing('step.others')->missing('step.hint'));
            $this->post("/tutorial/$number", ['orders' => $tutorial->solution($number)])->assertRedirect("/tutorial/$number");
            $this->get("/tutorial/$number")->assertInertia(fn (Page $page) => $page->where('attempt.passed', true)
                ->where('attempt.results', fn ($results) => $outcome === collect($results)->map(fn ($r) => $r['order']['at'].' '.$r['outcome'].(($r['dislodged'] ?? false) ? ' out' : ''))->join(', ')));
        }
        // The last lesson swaps one center for another, and the map shows it.
        $this->assertEquals(['PAR' => 'FR', 'LON' => 'GB', 'LOW' => 'GB', 'RHI' => 'FR'], $tutorial->play(12, $tutorial->solution(12))['after']['centers']);
        $this->assertTrue($user->refresh()->tutorial_passed);
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('tutorialPassed', true));
        $this->get('/tutorial/7')->assertInertia(fn (Page $page) => $page->where('step.number', 7));
    }

    public function test_the_positions_that_follow_from_an_earlier_step(): void
    {
        $tutorial = app(Tutorial::class);
        $this->assertEqualsCanonicalizing(['PAR', 'AQU', 'IBE'], $tutorial->step(8)['state']['dislodged'][0]['options']);
        $this->assertSame('builds', $tutorial->step(10)['state']['phase']);
        $this->assertSame(['FR'], array_values(array_unique($tutorial->step(10)['state']['centers'])));
        $this->assertCount(4, $tutorial->step(10)['state']['centers']);
    }

    public function test_other_orders_are_played_but_do_not_pass(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->post('/tutorial/1', ['orders' => [['at' => 'PAR', 'action' => 'move', 'to' => 'RHI'], ['at' => 'AQU', 'action' => 'hold']]])->assertRedirect('/tutorial/1');
        $this->get('/tutorial/1')->assertInertia(fn (Page $page) => $page->where('attempt.passed', false)->where('attempt.results.0.outcome', 'moved'));
        $this->get('/tutorial')->assertInertia(fn (Page $page) => $page->where('step.number', 1));
        $this->post('/tutorial/1', ['orders' => [['at' => 'PAR', 'action' => 'build']]])->assertSessionHasErrors();
        $this->assertFalse($user->refresh()->tutorial_passed);
    }

    public function test_steps_cannot_be_skipped_but_the_tutorial_can(): void
    {
        $this->get('/tutorial')->assertRedirect('/login');
        $this->actingAs($user = User::factory()->create());
        $last = Tutorial::count();
        $this->get("/tutorial/$last")->assertRedirect('/tutorial');
        $this->post("/tutorial/$last", ['orders' => app(Tutorial::class)->solution($last)])->assertForbidden();
        $this->get('/tutorial/0')->assertNotFound();
        $this->get('/tutorial/99')->assertNotFound();
        $this->get('/tutorial/leave')->assertRedirect('/');
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('tutorialPassed', false));
        $this->assertFalse($user->refresh()->tutorial_passed);
    }
}
