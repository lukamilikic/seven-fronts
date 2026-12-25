<?php

namespace Tests\Feature;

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

    public function test_outsiders_see_and_touch_nothing(): void
    {
        $game = $this->startedGame();
        $this->write($game, 'DE', ['FR'], 'secret plan');
        $id = Message::firstOrFail()->conversation_id;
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
        [$first, $second] = Message::orderBy('id')->pluck('id');
        $id = Message::first()->conversation_id;
        $unread = fn (string $power) => collect($this->chats($game, $power))->firstWhere('id', $id)['unread'];
        $lobby = fn () => $this->actingAs($this->seat($game, 'FR')->user)->get('/')->inertiaProps('mine')[0]['unread'];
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
        $id = Message::firstOrFail()->conversation_id;

        $seat->update(['flagged_at' => now()]);
        $request = $this->games->requestSeat($new = User::factory()->create(), $seat);
        $this->games->approveRequest(User::find($game->host_id), $request);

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
            'user_id' => $message->user_id, 'body' => "m$i", 'created_at' => now()], range(1, 100)));
        $url = "/games/{$game->id}/messages/{$message->conversation_id}";
        $thread = $this->get($url)->inertiaProps('thread');
        $this->assertSame([100, true, 'm1', 'm100'], [count($thread['messages']), $thread['earlier'], $thread['messages'][0]['body'], $thread['messages'][99]['body']]);
        $thread = $this->get("$url?show=200")->inertiaProps('thread');
        $this->assertSame([101, false, 'first'], [count($thread['messages']), $thread['earlier'], $thread['messages'][0]['body']]);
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
