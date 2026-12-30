<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Events\GameUpdated;
use App\Models\Game;
use App\Models\User;
use App\Services\Examples;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

class PagesTest extends GameTestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_the_rules(): void
    {
        $this->get('/rules')->assertInertia(fn (Page $page) => $page->component('Rules')->has('sections', 14)
            ->where('sections.0.title', '1. Goal')
            ->where('sections.3.html', fn (string $html) => str_contains($html, '<table>') && ! str_contains($html, '|')));
        $this->actingAs(User::factory()->create())->get('/rules')->assertOk();
    }

    public function test_the_pictures_of_the_examples_show_what_the_text_says(): void
    {
        $outcomes = collect(app(Examples::class)->all())->map(fn (array $e) => collect($e['results'])
            ->map(fn (array $r) => $r['order']['at'].' '.$r['outcome'].(($r['dislodged'] ?? false) ? ' out' : ''))->join(', '));
        $this->assertSame([
            'LON bounced, HAM bounced',
            'RHI moved, HAM supported, LOW held out',
            'RHI bounced, HAM support_cut, LOW held, BER bounced',
            'BAV moved, VIE moved, BER moved',
            'LON moved, NTH convoyed',
            'LON convoy_failed, NTH convoyed out, HAM moved, DEN supported',
        ], $outcomes->all());
    }

    public function test_a_shared_invite_link_shows_the_thumbnail(): void
    {
        $game = $this->lobby(['is_public' => false]);
        $this->followingRedirects()->get("/join/{$game->invite_code}")->assertOk()
            ->assertSee('<meta property="og:image" content="'.url('/share.png').'">', false);
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path('share.png')), 0, 2));
    }

    public function test_the_lobby_lists_the_right_games(): void
    {
        $mine = $this->lobby(['name' => 'Mine']);
        $this->lobby(['name' => 'Open']);
        $this->lobby(['name' => 'Hidden', 'is_public' => false]);
        $flagged = $this->startedGame();
        $this->startedGame();
        $flagged->seats()->first()->update(['flagged_at' => now()]);

        $this->actingAs(User::find($mine->host_id))->get('/')->assertInertia(fn (Page $page) => $page->component('Lobby')
            ->has('mine.rows', 1)->where('mine.rows.0.name', 'Mine')
            ->has('open.rows', 1)->where('open.rows.0.name', 'Open')
            ->has('vacant.rows', 1)->where('vacant.rows.0.id', $flagged->id));
    }

    public function test_long_lists_can_show_more_and_put_unfinished_games_first(): void
    {
        $user = User::factory()->create();
        $settings = ['name' => 'Test', 'is_public' => true, 'order_hours' => 48, 'adjust_hours' => 12];
        $running = $this->lobbies->create($user, $settings);
        for ($i = 0; $i < 21; $i++) {
            $this->lobbies->create($user, $settings)->update(['status' => GameStatus::Drawn]);
        }
        $this->actingAs($user)->get('/')->assertInertia(fn (Page $page) => $page
            ->has('mine.rows', 20)->where('mine.more', true)->where('mine.rows.0.id', $running->id)->where('open.more', false));
        $this->get('/?mine=40')->assertInertia(fn (Page $page) => $page->has('mine.rows', 22)->where('mine.more', false));
    }

    public function test_the_lobby_shows_who_is_waited_for_but_no_orders(): void
    {
        $game = $this->startedGame();
        $germany = $this->seat($game, 'DE')->user;
        $url = "/phases/{$this->phase($game)->id}/orders";
        $this->actingAs($germany)->put($url, ['orders' => [['at' => 'BER', 'action' => 'move', 'to' => 'POL', 'convoy' => false]], 'ready' => true])->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (Page $page) => $page->where('mine.rows.0.centers.BER', 'DE')->where('mine.rows.0.hours', $game->order_hours)
            ->where('mine.rows.0.mine', ['power' => 'DE', 'decides' => true, 'sealed' => true, 'waiting' => 6]));
        $response = $this->actingAs($this->seat($game, 'FR')->user)->get('/')->assertInertia(fn (Page $page) => $page
            ->where('mine.rows.0.mine', ['power' => 'FR', 'decides' => true, 'sealed' => false, 'waiting' => 6]));
        $this->assertStringNotContainsString('submissions', $response->getContent());
        $this->assertStringNotContainsString('"action"', html_entity_decode($response->getContent()));
    }

    public function test_a_game_can_be_created_and_shown(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/games', ['name' => 'New', 'is_public' => false, 'order_hours' => 72, 'adjust_hours' => 24])->assertRedirect();
        $game = Game::firstOrFail();
        $this->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->component('Game')
            ->where('phase', null)->where('game.inviteUrl', url("/join/{$game->invite_code}")));
    }

    public function test_private_games_are_hidden_without_the_link(): void
    {
        $game = $this->lobby(['is_public' => false]);
        $this->actingAs(User::factory()->create());
        $this->get("/games/{$game->id}")->assertNotFound();
        $this->post("/games/{$game->id}/join")->assertNotFound();
        $this->get('/join/wrong')->assertNotFound();
        $this->get("/join/{$game->invite_code}")->assertRedirect();
        $this->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->where('game.inviteUrl', null));
    }

    public function test_a_page_never_contains_another_players_secrets(): void
    {
        $game = $this->startedGame();
        $germany = $this->seat($game, 'DE')->user;
        $france = $this->seat($game, 'FR')->user;
        $this->actingAs($germany)->put("/phases/{$this->phase($game)->id}/orders", [
            'orders' => [['at' => 'BER', 'action' => 'move', 'to' => 'POL', 'convoy' => false]], 'ready' => true,
        ])->assertSessionHasNoErrors();
        $this->put("/phases/{$this->phase($game)->id}/draw", ['agree' => true])->assertSessionHasNoErrors();

        $this->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page
            ->where('mine.orders.0.to', 'POL')->where('mine.ready', true)->where('mine.voted', true));
        foreach ([$france, User::factory()->create()] as $i => $other) {
            $response = $this->actingAs($other)->get("/games/{$game->id}");
            $response->assertDontSee('"to":"POL"', false)->assertDontSee('"action"', false);
            $response->assertInertia(fn (Page $page) => $i === 0
                ? $page->where('mine.orders', null)->where('mine.voted', false)->where('mine.drawProposed', true)->where('phase.results', null)
                : $page->where('mine', null)->where('phase.results', null)->where('game.inviteUrl', null));
        }

        $this->expire($game);
        $this->actingAs($france)->get("/games/{$game->id}/1")->assertInertia(fn (Page $page) => $page
            ->where('mine', null)->has('phase.results')->has('history', 2)->where('phase.label', 'Spring 1939, orders'));
        $this->get("/games/{$game->id}/9")->assertNotFound();
    }

    public function test_a_support_to_hold_saved_by_the_form_is_understood(): void
    {
        $game = $this->startedGame();
        $this->actingAs($this->seat($game, 'FR')->user)->put("/phases/{$this->phase($game)->id}/orders", [
            'orders' => [['at' => 'PAR', 'action' => 'support', 'from' => 'AQU', 'to' => null], ['at' => 'AQU', 'action' => 'hold']], 'ready' => false,
        ])->assertSessionHasNoErrors();
        $results = collect($this->expire($game)->results);
        $this->assertSame('supported', $results->first(fn ($r) => $r['order']['at'] === 'PAR')['outcome']);
    }

    public function test_a_replacement_goes_through_the_pages(): void
    {
        foreach ([true, false] as $public) {
            $game = $this->startedGame(['is_public' => $public]);
            $seat = $this->seat($game, 'FR');
            $seat->update(['flagged_at' => now()]);
            $this->actingAs($volunteer = User::factory()->create());
            if (! $public) {
                $this->post("/seats/{$seat->id}/take")->assertNotFound();
                $this->get("/join/{$game->invite_code}")->assertRedirect();
            }
            $this->post("/seats/{$seat->id}/take")->assertSessionHasNoErrors();
            $this->assertSame($volunteer->id, $seat->refresh()->user_id);
        }
    }

    public function test_outsiders_cannot_listen_to_a_private_game(): void
    {
        config(['broadcasting.default' => 'reverb']);
        require base_path('routes/channels.php');
        $game = $this->lobby(['is_public' => false]);
        $listen = fn (User $user) => $this->actingAs($user)->post('/broadcasting/auth', ['channel_name' => "private-games.{$game->id}", 'socket_id' => '1.1']);
        $listen(User::factory()->create())->assertForbidden();
        $listen(User::find($game->host_id))->assertOk();
    }

    public function test_live_updates_say_nothing_secret(): void
    {
        $game = $this->startedGame();
        Event::fake([GameUpdated::class]);
        $this->holdAll($game, ['DE', 'FR'], ready: false);
        Event::assertNotDispatched(GameUpdated::class);

        $vote = fn (string $power) => $this->games->voteDraw($this->seat($game, $power)->user, $this->phase($game), true);
        $vote('DE');
        Event::assertDispatchedTimes(GameUpdated::class, 1);
        $vote('FR');
        Event::assertDispatchedTimes(GameUpdated::class, 1);
        $this->expire($game);
        Event::assertDispatchedTimes(GameUpdated::class, 2);
        $this->assertSame([], (new GameUpdated($game->id))->broadcastWith());
        $this->assertSame("private-games.{$game->id}", (string) (new GameUpdated($game->id))->broadcastOn());
    }
}
