<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

/** Players are shown what happened while they were away, once. */
class RevealTest extends GameTestCase
{
    use RefreshDatabase;

    public function test_a_player_first_sees_every_turn_they_missed(): void
    {
        $game = $this->startedGame();
        $url = "/games/{$game->id}";
        $this->actingAs($this->seat($game, 'DE')->user)->get($url)->assertOk();
        $this->save($game, 'DE', [['at' => 'BER', 'action' => 'move', 'to' => 'POL']]);
        $this->expire($game);
        $this->expire($game);

        $this->get($url)->assertRedirect("$url/1");
        $this->get("$url/1")->assertInertia(fn (Page $page) => $page->where('unseen', [1, 2])
            ->where('phase.after.units', fn ($units) => collect($units)->contains(['power' => 'DE', 'type' => 'army', 'at' => 'POL'])));
        $this->get($url)->assertRedirect("$url/1"); // looking is not enough, so a hidden tab cannot use it up
        $this->put("$url/seen", ['up_to' => 1])->assertRedirect($url);
        $this->get($url)->assertRedirect("$url/2");
        $this->put("$url/seen", ['up_to' => 99]);
        $this->get($url)->assertOk()->assertInertia(fn (Page $page) => $page->where('phase.number', 3)->where('phase.after', null)->where('unseen', []));

        // A number from the future hides nothing that is still to come, and going back is always possible.
        $this->expire($game);
        $this->get($url)->assertRedirect("$url/3");
        $this->put("$url/seen", ['up_to' => 1]);
        $this->get($url)->assertRedirect("$url/3");
        $this->get("$url/1")->assertOk();
    }

    public function test_watchers_and_replacements_start_with_the_present(): void
    {
        $game = $this->startedGame();
        $this->expire($game);
        $this->actingAs(User::factory()->create())->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->where('phase.number', 2)->where('unseen', []));
        $this->put("/games/{$game->id}/seen", ['up_to' => 1])->assertNotFound();

        $seat = $this->seat($game, 'FR');
        $seat->update(['flagged_at' => now()]);
        $this->lobbies->takeSeat($volunteer = User::factory()->create(), $seat);
        $this->actingAs($volunteer)->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->where('phase.number', 2));
    }

    public function test_a_message_arriving_does_not_swap_the_page(): void
    {
        $game = $this->startedGame();
        $this->expire($game);
        $this->actingAs($this->seat($game, 'DE')->user);
        $version = $this->get("/games/{$game->id}/1")->inertiaPage()['version'];
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Inertia-Partial-Component' => 'Game', 'X-Inertia-Partial-Data' => 'chats'])
            ->get("/games/{$game->id}")->assertOk()->assertJsonMissingPath('props.phase');
    }

    public function test_the_page_tells_how_many_have_not_sealed_but_not_who(): void
    {
        $game = $this->startedGame();
        $this->holdAll($game, ['DE', 'FR']);
        $this->actingAs($this->seat($game, 'DE')->user)->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->where('phase.waiting', 5)->missing('seats.0.sealed'));
    }

    public function test_centers_are_counted_year_by_year(): void
    {
        $game = $this->startedGame();
        while ($this->phase($game)->state['year'] === 1939) {
            $this->expire($game);
        }
        $this->actingAs($this->seat($game, 'DE')->user)->get("/games/{$game->id}/1")->assertInertia(fn (Page $page) => $page->has('years', 2)
            ->where('years.0.year', null)->where('years.0.centers.FR', 3)->where('years.1.year', 1939));
    }

    public function test_trying_orders_saves_nothing_and_reveals_nothing(): void
    {
        $game = $this->startedGame();
        $this->save($game, 'FR', [['at' => 'PAR', 'action' => 'move', 'to' => 'LOW']], true);
        $this->actingAs($this->seat($game, 'DE')->user);
        $response = $this->postJson("/games/{$game->id}/try", ['orders' => [
            ['at' => 'HAM', 'action' => 'move', 'to' => 'LOW'], ['at' => 'LON', 'action' => 'move', 'to' => 'NTH'], ['at' => 'ZZZ', 'action' => 'hold'],
        ]])->assertOk();
        $results = collect($response->json('results'))->keyBy('order.at');
        $this->assertSame(['moved', 'moved'], [$results['HAM']['outcome'], $results['LON']['outcome']]); // France's real order would have stopped the first
        $this->assertSame('GB', $results['LON']['order']['power']);
        $this->assertArrayNotHasKey('PAR', $results->reject(fn ($r) => $r['outcome'] === 'held')->all());
        $this->assertSame(1, $this->phase($game)->submissions()->count());
        $this->assertSame(1, $this->phase($game)->number);

        // One turn further, on the board that the first idea led to.
        $next = $response->json('next');
        $this->assertSame(['autumn', 'orders'], [$next['state']['season'], $next['state']['phase']]);
        $later = $this->postJson("/games/{$game->id}/try", ['orders' => [['at' => 'NTH', 'action' => 'move', 'to' => 'DEN']], 'from' => $next['from']])->assertOk();
        $this->assertSame(['spring', 1940], [$later->json('next.state.season'), $later->json('next.state.year')]); // builds are filled in
        $this->assertSame('GB', $later->json('after.centers.DEN') ?? $later->json('next.state.centers.DEN'));
        $this->postJson("/games/{$game->id}/try", ['orders' => [], 'from' => json_encode($next['state'])])->assertUnprocessable();

        $private = $this->startedGame(['is_public' => false]);
        $this->postJson("/games/{$private->id}/try", ['orders' => []])->assertNotFound();
    }
}
