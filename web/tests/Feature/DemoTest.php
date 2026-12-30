<?php

namespace Tests\Feature;

use App\Services\ComputerPlayer;
use App\Services\Demo;
use App\Services\Resolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

class DemoTest extends GameTestCase
{
    use RefreshDatabase;

    public function test_a_visitor_can_play_to_the_end_and_start_over(): void
    {
        $this->get('/demo/year')->assertInertia(fn (Page $page) => $page->component('Demo')->where('turn', 'spring 1939 orders')->where('played', null)->where('ended', false));
        $this->post('/demo/year', ['turn' => 'spring 1939 orders', 'orders' => [['at' => 'PAR', 'action' => 'move', 'to' => 'LOW']]])->assertRedirect('/demo/year');
        $this->get('/demo/year')->assertInertia(fn (Page $page) => $page->where('played.state.season', 'spring')->has('played.results.0.outcome')->where('turn', fn (string $turn) => $turn !== 'spring 1939 orders'));
        $this->assertDatabaseCount('games', 0);

        // Orders for a board that is gone change nothing.
        $before = session('demo');
        $this->post('/demo/year', ['turn' => 'spring 1939 orders', 'orders' => []])->assertRedirect('/demo/year');
        $this->assertSame($before, session('demo'));

        $computer = app(ComputerPlayer::class);
        for ($i = 0; ! ($props = $this->get('/demo/year')->inertiaProps())['ended']; $i++) {
            $this->assertLessThan(20, $i, 'The demo does not end.');
            $orders = array_map(fn (array $o) => array_diff_key($o, ['power' => 0]), $computer->orders($props['state'], Demo::POWER));
            $this->post('/demo/year', ['turn' => $props['turn'], 'orders' => $orders])->assertSessionHasNoErrors();
        }
        $this->post('/demo/year/restart')->assertRedirect('/demo/year');
        $this->get('/demo/year')->assertInertia(fn (Page $page) => $page->where('turn', 'spring 1939 orders'));
    }

    public function test_a_new_center_lets_the_visitor_build_at_home_and_then_the_demo_ends(): void
    {
        $state = app(Resolver::class)->opening();
        $state = ['season' => 'autumn', 'phase' => 'builds', 'centers' => ['LOW' => 'FR'] + $state['centers'],
            'units' => array_map(fn (array $u) => $u['at'] === 'PAR' ? ['at' => 'LOW'] + $u : $u, $state['units'])] + $state;
        $this->withSession(['demo' => $state])->get('/demo/year')->assertInertia(fn (Page $page) => $page->where('turn', 'autumn 1939 builds')->where('ended', false));

        $build = fn (string $at) => ['at' => $at, 'action' => 'build', 'unit' => 'army'];
        $this->post('/demo/year', ['turn' => 'autumn 1939 builds', 'orders' => [$build('LOW'), $build('PAR')]])->assertSessionHasNoErrors();
        $props = $this->get('/demo/year')->inertiaProps();
        $this->assertTrue($props['ended']);
        $this->assertContains('PAR', array_column($props['state']['units'], 'at'));
        $this->assertCount(5, array_keys(array_column($props['state']['units'], 'power'), 'FR', true));
    }

    public function test_computer_players_only_give_orders_that_are_possible(): void
    {
        $resolver = app(Resolver::class);
        $computer = app(ComputerPlayer::class);
        $powers = array_keys($resolver->map()['powers']);
        for ($game = 0; $game < 5; $game++) {
            $state = app(Resolver::class)->opening();
            while ($state['phase'] !== 'finished' && $state['year'] < 1945) {
                $orders = array_merge(...array_map(fn (string $power) => $computer->orders($state, $power), $powers));
                $output = $resolver->resolve($state, $orders);
                foreach ($output['results'] as $result) {
                    $this->assertNotContains($result['outcome'], ['invalid', 'no_match'], json_encode([$state['phase'], $result]));
                }
                $state = $output['state'];
            }
            $this->assertGreaterThan(26, count($state['centers'])); // they went out and took neutral centers
        }
    }
}
