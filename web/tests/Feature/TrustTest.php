<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\GameTestCase;

class TrustTest extends GameTestCase
{
    use RefreshDatabase;

    #[TestWith(['DE', 'GB', 'FR', 'FR'])]
    #[TestWith(['DE', 'DE', 'DE', 'FR'])]
    #[TestWith(['GB', 'GB', 'FR', 'GB'])]
    #[TestWith(['GB', 'DE', 'FR', 'FR'])]
    public function test_believing_the_liar_costs_a_province_and_the_second_choice_works_after_it(string $liar, string $trusted, string $paris, string $lowCountries): void
    {
        foreach (['keep' => ['GB', 'DE'], 'break' => ['DE', 'FR']] as $choice => [$hamburg, $rhineland]) {
            $this->withSession(['trust' => ['liar' => $liar, 'rumor' => 'GB', 'rounds' => []]]);
            $this->post('/demo', ['choice' => $trusted])->assertRedirect('/demo');
            $this->get('/demo')->assertInertia(fn (Page $page) => $page->component('Trust')->where('liar', $liar)
                ->where('rounds.0.after.centers.PAR', $paris)->where('rounds.0.after.centers.LOW', $lowCountries)
                ->where('board.year', 1940)->where('board.centers.LOW', 'FR'));

            $this->post('/demo', ['choice' => $choice])->assertRedirect('/demo');
            $this->get('/demo')->assertInertia(fn (Page $page) => $page->where('board', null)->has('rounds', 2)
                ->where('rounds.1.after.centers.HAM', $hamburg)->where('rounds.1.after.centers.RHI', $rhineland));
        }
        $this->assertDatabaseCount('games', 0);
    }

    public function test_the_liar_stays_secret_and_late_answers_change_nothing(): void
    {
        $this->get('/demo')->assertInertia(fn (Page $page) => $page->where('liar', null)->where('rounds', [])->where('board.year', 1939));
        $game = session('trust');
        $this->get('/demo');
        $this->assertSame($game, session('trust')); // reloading does not pick another liar

        $this->post('/demo', ['choice' => 'break'])->assertRedirect('/demo');
        $this->assertSame($game, session('trust'));
        $this->post('/demo', ['choice' => 'GB']);
        $this->post('/demo', ['choice' => 'GB']);
        $this->assertCount(1, session('trust')['rounds']);

        $this->post('/demo/restart')->assertRedirect('/demo');
        $this->get('/demo')->assertInertia(fn (Page $page) => $page->where('rounds', []));
    }
}
