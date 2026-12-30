<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Events\MessagePosted;
use App\Models\Conversation;
use App\Models\Game;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\GameTestCase;

class MessageTest extends GameTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function write(Game $game, string $from, array $to, string $body)
    {
        return $this->actingAs($this->seat($game, $from)->user)->post("/games/{$game->id}/messages", [
            'seats' => array_map(fn ($power) => $this->seat($game, $power)->id, $to), 'body' => $body,
        ]);
    }

    private function chats(Game $game, string $power): array
    {
        return $this->actingAs($this->seat($game, $power)->user)->get("/games/{$game->id}")->inertiaProps('chats');
    }

    public function test_direct_group_and_public_messages_reach_the_right_people(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], 'just us')->assertSessionHasNoErrors();
        $this->write($game, 'FR', ['DE'], 'agreed');
        $this->write($game, 'DE', ['FR', 'IT'], 'three of us');
        $this->write($game, 'GB', ['US', 'SU', 'JP', 'IT', 'DE', 'FR'], 'hello all');
        // The same people always share one conversation, whoever writes first. The public one existed already.
        $this->assertSame(3, Conversation::count());

        $bodies = fn (string $power) => array_column(array_column($this->chats($game, $power), 'last'), 'body');
        $this->assertSame(['hello all', 'three of us', 'agreed'], $bodies('DE'));
        $this->assertSame(['hello all', 'three of us'], $bodies('IT'));
        $this->assertSame(['hello all'], $bodies('JP'));
        $this->assertCount(6, $this->chats($game, 'JP')[0]['powers']);
    }

    public function test_the_host_can_limit_messages_until_the_game_is_over(): void
    {
        $everyone = ['US', 'SU', 'JP', 'IT', 'GB', 'FR'];
        $open = $this->startedGame(['press' => 'public']);
        $this->write($open, 'DE', ['FR'], 'psst')->assertSessionHasErrors();
        $this->write($open, 'DE', $everyone, 'hello all')->assertSessionHasNoErrors();
        $this->post("/games/{$open->id}/intercepts", ['seat' => $this->seat($open, 'FR')->id])->assertSessionHasErrors();
        $this->assertSame(0, $this->seat($open, 'DE')->intercept_phase);

        $silent = $this->startedGame(['press' => 'none']);
        $this->write($silent, 'DE', ['FR'], 'psst')->assertSessionHasErrors();
        $this->write($silent, 'DE', $everyone, 'hello all')->assertSessionHasErrors();
        $silent->update(['status' => GameStatus::Drawn, 'sharers' => ['DE', 'FR']]);
        $this->write($silent, 'DE', ['FR'], 'well played')->assertSessionHasNoErrors();
        $this->assertSame(2, Message::count());
    }

    public function test_outsiders_see_and_touch_nothing(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], 'secret plan');
        $id = Message::firstOrFail()->conversation->token;
        $spectator = User::factory()->create();
        foreach ([$this->seat($game, 'IT')->user, $spectator] as $user) {
            $this->actingAs($user)->get("/games/{$game->id}")->assertDontSee('secret plan');
            $this->get("/games/{$game->id}/messages/$id")->assertNotFound();
            $this->post("/conversations/$id/messages", ['body' => 'hi'])->assertNotFound();
            $this->put("/conversations/$id/read", ['up_to' => 1])->assertNotFound();
            $this->put("/conversations/$id/mute", ['muted' => true])->assertNotFound();
        }
        $this->get("/games/{$game->id}")->assertInertia(fn (Page $page) => $page->where('chats', null)->where('canWrite', false));
        $this->get("/games/{$game->id}/messages")->assertNotFound();
        $this->post("/games/{$game->id}/messages", ['seats' => [$this->seat($game, 'IT')->id], 'body' => 'hi'])->assertSessionHasErrors('game');

        // Another game's seat or conversation does not work through this game either.
        $other = $this->startedGame();
        $this->actingAs($this->seat($game, 'DE')->user);
        $this->post("/games/{$game->id}/messages", ['seats' => [$this->seat($game, 'IT')->id, $this->seat($other, 'IT')->id], 'body' => 'hi'])->assertSessionHasErrors('game');
        $this->get("/games/{$other->id}/messages/$id")->assertNotFound();
        $this->assertSame(1, Message::count());
    }

    public function test_unread_counts_and_mute(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], 'one');
        $this->write($game, 'DE', ['FR'], 'two');
        [$first, $second] = Message::orderBy('id')->pluck('number');
        $id = Message::first()->conversation->token;
        $unread = fn (string $power) => collect($this->chats($game, $power))->firstWhere('id', $id)['unread'];
        $lobby = fn () => $this->actingAs($this->seat($game, 'FR')->user)->get('/')->inertiaProps('mine.rows')[0]['unread'];
        $this->assertSame([0, 2, 2], [$unread('DE'), $unread('FR'), $lobby()]);

        // Opening the page does not count as reading. A hidden tab reloads too.
        $this->get("/games/{$game->id}/messages/$id")->assertOk();
        $this->assertSame(2, $unread('FR'));
        $this->put("/conversations/$id/read", ['up_to' => $first]);
        $this->assertSame(1, $unread('FR'));
        // An id from the future cannot hide messages that are still to come.
        $this->put("/conversations/$id/read", ['up_to' => $second + 100]);
        $this->write($game, 'DE', ['FR'], 'three');
        $this->assertSame([1, 1], [$unread('FR'), $lobby()]);

        $this->put("/conversations/$id/mute", ['muted' => true]);
        $this->assertSame([1, 0], [$unread('FR'), $lobby()]);
    }

    public function test_a_replacement_does_not_see_older_private_messages(): void
    {
        $game = $this->startedGame();
        $seat = $game->seats()->where('user_id', '!=', $game->host_id)->first();
        [$friend, $third] = $game->seats()->whereKeyNot($seat->id)->pluck('power')->all();
        $this->write($game, $seat->power, [$friend], 'old secret');
        $this->write($game, $friend, $game->seats()->where('power', '!=', $friend)->pluck('power')->all(), 'old public');
        $id = Message::firstOrFail()->conversation->token;

        $seat->update(['flagged_at' => now()]);
        $this->lobbies->takeSeat($new = User::factory()->create(), $seat);

        $chats = $this->chats($game, $seat->power);
        $this->assertSame(['old public'], array_column(array_column($chats, 'last'), 'body'));
        $this->assertSame(0, $chats[0]['unread']);
        $this->get("/games/{$game->id}/messages/$id")->assertNotFound();

        // The conversation carries on, and only what comes next is shown to the new player.
        $this->write($game, $friend, [$seat->power], 'welcome');
        $this->actingAs($new)->get("/games/{$game->id}/messages/$id")->assertDontSee('old secret')->assertSee('welcome');
        $this->actingAs($this->seat($game, $friend)->user)->get("/games/{$game->id}/messages/$id")->assertSee('old secret');
        $this->assertCount(1, $this->chats($game, $third));
    }

    public function test_an_eliminated_power_reads_but_does_not_write(): void
    {
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], ['BER' => 'DE', 'PAR' => 'FR', 'MIL' => 'IT']);
        $this->write($game, 'JP', ['DE'], 'boo')->assertSessionHasErrors('game');
        $this->write($game, 'IT', ['JP'], 'you still see this')->assertSessionHasNoErrors();
        $this->assertCount(2, $this->chats($game, 'JP'));
        $game->update(['status' => 'drawn']);
        $this->write($game, 'JP', ['DE'], 'good game')->assertSessionHasNoErrors();
    }

    public function test_bad_messages_are_refused(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], '   ')->assertSessionHasErrors('body');
        $this->write($game, 'DE', ['FR'], str_repeat('x', 2001))->assertSessionHasErrors('body');
        $this->write($game, 'DE', [], 'hi')->assertSessionHasErrors('seats');
        $this->write($game, 'DE', ['DE'], 'hi')->assertSessionHasErrors('game');
        $lobby = $this->lobby();
        $this->actingAs(User::find($lobby->host_id))->post("/games/{$lobby->id}/messages", ['seats' => [1], 'body' => 'hi'])->assertSessionHasErrors('game');
        foreach (range(1, 20) as $i) {
            $last = $this->write($game, 'GB', ['FR'], "spam $i");
        }
        $this->write($game, 'GB', ['FR'], 'too much')->assertStatus(429);
    }

    public function test_older_messages_load_on_request(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], 'first');
        $message = Message::first();
        Message::insert(array_map(fn ($i) => ['conversation_id' => $message->conversation_id, 'seat_id' => $message->seat_id,
            'user_id' => $message->user_id, 'number' => $i + 1, 'body' => "m$i", 'created_at' => now()], range(1, 100)));
        $url = "/games/{$game->id}/messages/{$message->conversation->token}";
        $thread = $this->get($url)->inertiaProps('thread');
        $this->assertSame([100, true, 'm1', 'm100'], [count($thread['messages']), $thread['earlier'], $thread['messages'][0]['body'], $thread['messages'][99]['body']]);
        $thread = $this->get("$url?show=200")->inertiaProps('thread');
        $this->assertSame([101, false, 'first'], [count($thread['messages']), $thread['earlier'], $thread['messages'][0]['body']]);
    }

    private function intercept(Game $game, string $by, string $target)
    {
        return $this->actingAs($this->seat($game, $by)->user)->post("/games/{$game->id}/intercepts", ['seat' => $this->seat($game, $target)->id]);
    }

    private function intercepts(Game $game, string $power): array
    {
        return $this->actingAs($this->seat($game, $power)->user)->get("/games/{$game->id}/messages")->inertiaProps('intercepts');
    }

    public function test_two_intercepts_show_two_different_private_messages_of_the_chosen_power(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], 'first secret');
        $this->write($game, 'IT', ['DE', 'FR'], 'second secret');
        // None of these may turn up: public, the spy is in it, the target is not, or older than intercepts.
        $this->write($game, 'DE', ['US', 'SU', 'JP', 'IT', 'GB', 'FR'], 'public');
        $this->write($game, 'DE', ['GB'], 'known');
        $this->write($game, 'FR', ['IT'], 'not theirs');
        $this->write($game, 'DE', ['JP'], 'old');
        Message::where('body', 'old')->update(['interceptable' => false]);

        $this->assertSame(['left' => 2, 'tried' => false, 'found' => []], $this->intercepts($game, 'GB'));
        $this->intercept($game, 'GB', 'DE')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->intercepts($game, 'GB')['left']);
        $this->intercept($game, 'GB', 'DE')->assertSessionHasErrors(['game' => 'You have already tried to intercept in this phase. Try again in the next one.']);
        $this->expire($game);
        $this->intercept($game, 'GB', 'DE')->assertSessionHasNoErrors();
        ['left' => $left, 'found' => $found] = $this->intercepts($game, 'GB');
        $this->assertSame(0, $left);
        $this->assertEqualsCanonicalizing(['first secret', 'second secret'], array_column($found, 'body'));
        $group = collect($found)->firstWhere('body', 'second secret');
        $this->assertSame('IT', $group['from']);
        $this->assertEqualsCanonicalizing(['DE', 'FR'], $group['to']);

        $this->intercept($game, 'GB', 'FR')->assertSessionHasErrors(['game' => 'You have used all your intercepts.']);
        // Nobody else sees that it happened, and everyone has intercepts of their own.
        $this->assertSame(['left' => 2, 'tried' => false, 'found' => []], $this->intercepts($game, 'DE'));
    }

    public function test_an_intercept_that_finds_nothing_is_not_used(): void
    {
        $game = $this->startedGame();
        $nothing = ['game' => 'You found nothing. You keep your intercept, and can try again in the next phase.'];
        $this->intercept($game, 'GB', 'DE')->assertSessionHasErrors($nothing);
        $this->write($game, 'DE', ['FR'], 'the only one');
        // The attempt is spent, so nobody can ask about one power after another to see who is writing.
        $this->intercept($game, 'GB', 'DE')->assertSessionHasErrors('game');
        $this->assertTrue($this->intercepts($game, 'GB')['tried']);
        $this->expire($game);
        $this->intercept($game, 'GB', 'DE')->assertSessionHasNoErrors();
        $this->expire($game);
        $this->intercept($game, 'GB', 'FR')->assertSessionHasErrors($nothing);
        $this->assertSame(1, $this->intercepts($game, 'GB')['left']);
    }

    public function test_small_talk_does_not_bury_a_secret_and_old_messages_are_out_of_reach(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], 'ancient');
        $phase = $this->phase($game);
        $phase->update(['state' => ['year' => 1937] + $phase->state]);
        $this->expire($game);
        $this->phase($game)->update(['state' => ['year' => 1939] + $phase->state]);
        $this->write($game, 'DE', ['IT'], 'the secret');
        for ($i = 0; $i < 15; $i++) {
            $this->write($game, 'DE', ['FR'], "chatter $i");
        }
        $found = 0;
        for ($i = 0; $i < 40; $i++) {
            if ($i % 15 === 0) {
                $this->travel(1)->minutes(); // past the limit on requests
            }
            $this->seat($game, 'GB')->update(['intercept_phase' => 0]);
            $this->seat($game, 'GB')->intercepts()->delete();
            $this->intercept($game, 'GB', 'DE')->assertSessionHasNoErrors();
            $body = $this->intercepts($game, 'GB')['found'][0]['body'];
            $this->assertNotSame('ancient', $body);
            $found += (int) ($body === 'the secret');
        }
        $this->assertGreaterThan(6, $found); // about 20 of 40, and only 2 or 3 if every message counted alike
    }

    public function test_addresses_and_numbers_say_nothing_about_other_conversations(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], 'one');
        $this->write($game, 'IT', ['JP'], 'elsewhere');
        $this->write($game, 'DE', ['FR'], 'two');
        $token = Message::first()->conversation->token;
        $this->assertSame([1, 2], array_column($this->get("/games/{$game->id}/messages/$token")->inertiaProps('thread.messages'), 'id'));
        $this->assertMatchesRegularExpression('/^\w{12}$/', $token);
    }

    public function test_the_numbers_start_again_for_whoever_takes_over(): void
    {
        $game = $this->startedGame();
        foreach (['one', 'two', 'three'] as $body) {
            $this->write($game, 'DE', ['FR'], $body);
        }
        $seat = $this->seat($game, 'FR');
        $seat->update(['flagged_at' => now()]);
        $this->lobbies->takeSeat($new = User::factory()->create(), $seat);
        $this->write($game, 'DE', ['FR'], 'welcome');
        $token = Message::first()->conversation->token;
        $this->actingAs($new);
        $this->assertSame([['id' => 1, 'body' => 'welcome']], array_map(fn ($m) => ['id' => $m['id'], 'body' => $m['body']], $this->get("/games/{$game->id}/messages/$token")->inertiaProps('thread.messages')));
        $this->assertSame(1, collect($this->chats($game, 'FR'))->sum('unread'));
        $this->put("/conversations/$token/read", ['up_to' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, collect($this->chats($game, 'FR'))->sum('unread'));
        $this->put("/conversations/$token/read", ['up_to' => '100000000000000000000'])->assertSessionHasErrors('up_to');
    }

    public function test_only_powers_in_the_game_intercept_and_only_each_other(): void
    {
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], ['BER' => 'DE', 'PAR' => 'FR', 'MIL' => 'IT']);
        $this->write($game, 'DE', ['FR'], 'secret');
        $this->intercept($game, 'JP', 'DE')->assertSessionHasErrors('game');
        $this->assertNull($this->intercepts($game, 'JP')['left']);
        $this->intercept($game, 'IT', 'IT')->assertSessionHasErrors('game');
        $other = $this->startedGame();
        $this->actingAs($this->seat($other, 'IT')->user);
        $this->post("/games/{$other->id}/intercepts", ['seat' => $this->seat($game, 'DE')->id])->assertSessionHasErrors('game');
        $this->post("/games/{$game->id}/intercepts", ['seat' => $this->seat($game, 'DE')->id])->assertSessionHasErrors('game');
        $game->update(['status' => 'drawn']);
        $this->intercept($game, 'IT', 'DE')->assertSessionHasErrors('game');
        $this->assertNull($this->intercepts($game, 'IT')['left']); // not 0, which reads as "all used"
        $this->assertDatabaseCount('intercepts', 0);
    }

    public function test_a_replacement_gets_the_intercepts_that_are_left_but_not_what_was_found(): void
    {
        $game = $this->startedGame();
        $seat = $game->seats()->where('user_id', '!=', $game->host_id)->first();
        [$a, $b] = $game->seats()->whereKeyNot($seat->id)->pluck('power')->all();
        $this->write($game, $a, [$b], 'secret');
        $this->intercept($game, $seat->power, $a)->assertSessionHasNoErrors();
        $seat->update(['flagged_at' => now()]);
        $this->lobbies->takeSeat(User::factory()->create(), $seat);
        $this->assertSame(['left' => 1, 'tried' => true, 'found' => []], $this->intercepts($game, $seat->power));
        $this->intercept($game, $seat->power, $a)->assertSessionHasErrors('game');
    }

    public function test_only_the_people_in_it_hear_about_a_message(): void
    {
        $game = $this->startedGame();
        Event::fake([MessagePosted::class]);
        $this->write($game, 'DE', ['FR'], 'psst');
        $expected = [$this->seat($game, 'DE')->user_id, $this->seat($game, 'FR')->user_id];
        Event::assertDispatched(MessagePosted::class, function (MessagePosted $e) use ($expected) {
            $this->assertEqualsCanonicalizing(array_map(fn ($id) => "private-users.$id", $expected), array_map('strval', $e->broadcastOn()));
            $this->assertSame([], $e->broadcastWith());

            return true;
        });

        config(['broadcasting.default' => 'reverb']);
        require base_path('routes/channels.php');
        $listen = fn (int $id) => $this->post('/broadcasting/auth', ['channel_name' => "private-users.$id", 'socket_id' => '1.1']);
        $this->actingAs($this->seat($game, 'DE')->user);
        $listen($expected[0])->assertOk();
        $listen($expected[1])->assertForbidden();
    }
}
