<?php

namespace Tests\Feature;

use App\Jobs\SendAlert;
use App\Models\Game;
use App\Models\Message;
use App\Models\Seat;
use App\Models\User;
use App\Notifications\Alert;
use App\Services\Messenger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;
use RuntimeException;
use Tests\GameTestCase;

class AlertTest extends GameTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-25 12:00:00');
    }

    /** Runs the alert now and returns what was emailed, if anything. */
    private function deliver(string $kind, Seat $seat, int $about): ?Alert
    {
        Notification::fake();
        app()->call([new SendAlert($kind, $seat->id, $about), 'handle']);
        $sent = Notification::sent($seat->refresh()->user, Alert::class, fn ($alert, $channels) => $channels === ['mail']);

        return $sent->first();
    }

    private function message(Game $game, string $from, string $to, string $body): Message
    {
        return app(Messenger::class)->write($this->seat($game, $from)->user, $game, [$this->seat($game, $to)->id], $body);
    }

    private function addDevice(User $user, string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc')
    {
        $key = openssl_pkey_get_details(openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]))['ec'];
        $encode = fn (string $raw) => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $point = "\x04".str_pad($key['x'], 32, "\0", STR_PAD_LEFT).str_pad($key['y'], 32, "\0", STR_PAD_LEFT);

        return $this->actingAs($user)->post('/devices', ['endpoint' => $endpoint, 'keys' => ['p256dh' => $encode($point), 'auth' => $encode(random_bytes(16))]]);
    }

    public function test_a_phase_queues_its_alerts_at_the_right_times(): void
    {
        $game = $this->startedGame(); // 48 hours for orders
        $phase = $this->phase($game);
        Queue::assertPushedOn('alerts', SendAlert::class);
        $times = function (string $kind) use (&$phase) {
            return Queue::pushed(SendAlert::class, fn ($job) => $job->kind === $kind && $job->about === $phase->id)
                ->map(fn ($job) => $job->delay ? (int) now()->diffInHours($job->delay) : 0)->all();
        };
        $this->assertSame(array_fill(0, 7, 0), $times('turn'));
        $this->assertSame(array_fill(0, 7, 24), $times('day_left'));
        $this->assertSame(array_fill(0, 7, 46), $times('hours_left'));
        $this->assertSame(array_fill(0, 7, 47), $times('missing'));

        // Twelve hours for builds: only those who build are reminded, and never "24 hours left".
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], ['HAM' => 'DE', 'BER' => 'DE', 'PAR' => 'FR']);
        $this->expire($game);
        $phase = $this->phase($game);
        $this->assertSame('builds', $phase->state['phase']);
        $this->assertSame([[], 1, 1, 7], [$times('day_left'), count($times('hours_left')), count($times('missing')), count($times('turn'))]);
    }

    public function test_reminders_go_only_to_those_who_still_need_them(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        [$de, $fr, $it] = [$this->seat($game, 'DE'), $this->seat($game, 'FR'), $this->seat($game, 'IT')];
        $this->holdAll($game, ['DE']);
        $this->holdAll($game, ['FR'], ready: false);

        $this->travelTo($phase->deadline_at->copy()->subHours(24)->addSeconds(40));
        $this->assertNull($this->deliver('day_left', $de, $phase->id));
        $this->assertStringContainsString('not sealed', $this->deliver('day_left', $fr, $phase->id)->body);
        $alert = $this->deliver('day_left', $it, $phase->id);
        $this->assertSame('24 hours left, Test', $alert->title);
        $this->assertStringContainsString('not saved anything', $alert->body);
        $this->assertStringContainsString('Sun 27 Dec, 12:00 UTC', $alert->body);

        $this->travelTo($phase->deadline_at->copy()->subHours(2)->addSeconds(5));
        $this->assertSame('2 hours left, Test', $this->deliver('hours_left', $it, $phase->id)->title);
        $this->travelTo($phase->deadline_at->copy()->subHour()->addSeconds(5));
        $this->assertNull($this->deliver('missing', $fr, $phase->id));
        $this->assertSame('1 hour left, Test', $this->deliver('missing', $it, $phase->id)->title);

        $this->expire($game);
        $this->assertNull($this->deliver('missing', $it, $phase->id));
    }

    public function test_reminders_held_by_quiet_hours_collapse_into_the_most_urgent(): void
    {
        $game = $this->startedGame();
        $phase = $this->phase($game);
        $seat = $this->seat($game, 'IT');
        $this->travelTo($phase->deadline_at->copy()->subMinutes(25));
        $sent = fn () => array_filter(array_map(fn ($kind) => $this->deliver($kind, $seat, $phase->id)?->title, ['day_left', 'hours_left', 'missing']));
        $this->assertSame([2 => '25 minutes left, Test'], $sent());
        // Someone who switched that one off still gets the next.
        $seat->user->update(['muted_alerts' => ['missing']]);
        $this->assertSame([1 => '25 minutes left, Test'], $sent());
    }

    public function test_quiet_hours_hold_an_alert_until_they_end(): void
    {
        $game = $this->startedGame();
        $seat = $this->seat($game, 'IT');
        $seat->user->update(['quiet_from' => '22:00', 'quiet_to' => '08:00', 'timezone' => 'Asia/Tokyo']); // 13:00 to 23:00 UTC
        $until = fn (string $at) => $this->travelTo($at) ?? $seat->user->quietUntil()?->utc()->format('D H:i');
        $this->assertSame([null, 'Fri 23:00', 'Fri 23:00', 'Fri 23:00', null], array_map($until,
            ['2026-12-25 12:59', '2026-12-25 13:00', '2026-12-25 16:00', '2026-12-25 22:59', '2026-12-25 23:00']));
        $seat->user->update(['quiet_from' => '09:00', 'quiet_to' => '17:00', 'timezone' => 'UTC']);
        $this->assertSame([null, 'Fri 17:00', null], array_map($until, ['2026-12-25 08:59', '2026-12-25 09:00', '2026-12-25 17:00']));

        $this->travelTo('2026-12-25 13:00');
        Queue::fake();
        $phase = $this->phase($game);
        $this->assertNull($this->deliver('turn', $seat, $phase->id));
        Queue::assertPushed(SendAlert::class, fn ($job) => $job->kind === 'turn' && $job->delay->equalTo('2026-12-25 17:00'));
        $this->travelTo('2026-12-25 17:00');
        $this->assertNotNull($this->deliver('turn', $seat, $phase->id));
    }

    public function test_the_turn_alert_says_only_what_the_player_asked_for(): void
    {
        $game = $this->position('orders', ['DE army BER', 'FR army PAR'], ['HAM' => 'DE', 'BER' => 'DE', 'PAR' => 'FR']);
        $this->assertStringStartsWith('Autumn 1940, orders: yours are due', $this->deliver('turn', $this->seat($game, 'DE'), $this->phase($game)->id)->body);
        $this->expire($game);
        $phase = $this->phase($game);
        $body = fn (string $power) => $this->deliver('turn', $this->seat($game, $power), $phase->id)?->body;
        $this->assertStringContainsString('orders: resolved', $body('DE'));
        $this->assertStringContainsString('builds: yours are due', $body('DE'));
        $this->assertStringNotContainsString('yours are due', $body('FR'));
        $this->seat($game, 'FR')->user->update(['muted_alerts' => ['resolved']]);
        $this->assertNull($body('FR'));

        $this->games->voteDraw($this->seat($game, 'DE')->user, $phase, true);
        $this->games->voteDraw($this->seat($game, 'FR')->user, $phase, true);
        Queue::assertPushed(SendAlert::class, fn ($job) => $job->kind === 'ended' && $job->seatId === $this->seat($game, 'JP')->id);
        $this->assertSame('Test is over', $this->deliver('ended', $this->seat($game, 'JP'), $phase->id)->title);
        $this->assertNull($body('DE'));
    }

    public function test_message_alerts_respect_reading_muting_and_replacement(): void
    {
        $game = $this->startedGame();
        $seat = $this->seat($game, 'FR');
        $first = $this->message($game, 'DE', 'FR', 'meet me in Paris');
        Queue::assertPushed(SendAlert::class, 1 + Queue::pushed(SendAlert::class, fn ($job) => $job->kind !== 'message')->count());
        $second = $this->message($game, 'DE', 'FR', 'hello?');

        $alert = $this->deliver('message', $seat, $first->id);
        $this->assertSame(['Germany, Test', 'meet me in Paris', "/games/{$game->id}/messages/{$first->conversation->token}"], [$alert->title, $alert->body, $alert->url]);
        // One email until the conversation is read.
        $this->assertNull($this->deliver('message', $seat, $second->id));
        app(Messenger::class)->markRead($seat, $first->conversation, $first->number);
        $this->assertNull($this->deliver('message', $seat, $first->id));
        $this->assertNotNull($this->deliver('message', $seat, $second->id));

        $member = $seat->memberships()->where('conversation_id', $first->conversation_id)->first();
        $member->update(['muted' => true]);
        $this->assertNull($this->deliver('message', $seat, $second->id));
        $member->update(['muted' => false]);
        $seat->update(['user_id' => User::factory()->create()->id]);
        app(Messenger::class)->handOver($seat);
        $this->assertNull($this->deliver('message', $seat, $second->id));
    }

    public function test_push_first_and_email_when_it_fails(): void
    {
        config(['webpush.vapid' => VAPID::createVapidKeys() + ['subject' => 'https://example.com']]);
        config(['webpush.vapid.public_key' => config('webpush.vapid.publicKey'), 'webpush.vapid.private_key' => config('webpush.vapid.privateKey')]);
        $game = $this->startedGame();
        $seat = $this->seat($game, 'DE');
        $this->addDevice($seat->user)->assertSessionHasNoErrors();
        $id = $this->phase($game)->id;

        $status = 201;
        Http::fake(function () use (&$status) {
            return Http::response('', $status);
        });
        $this->assertNull($this->deliver('turn', $seat, $id));
        Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/fcm/send/abc'
            && ! str_contains($request->body(), 'orders') && $request->hasHeader('TTL'));

        $status = 503;
        $this->assertNotNull($this->deliver('turn', $seat, $id));
        $this->assertSame(1, $seat->user->pushSubscriptions()->count());
        // A push service that says the device is gone gets it removed.
        $status = 410;
        $this->assertNotNull($this->deliver('turn', $seat, $id));
        $this->assertSame(0, $seat->user->pushSubscriptions()->count());

        $seat->user->update(['email_alerts' => false]);
        $this->assertNull($this->deliver('turn', $seat, $id));

        // Without email, only another try can still reach the player.
        $this->addDevice($seat->user)->assertSessionHasNoErrors();
        $status = 503;
        $this->assertThrows(fn () => $this->deliver('turn', $seat, $id), RuntimeException::class);
        $status = 410; // but not on a device that is gone
        $this->assertNull($this->deliver('turn', $seat, $id));
    }

    public function test_the_email_is_plain_text(): void
    {
        $mail = (new Alert('Hi', '[click](https://evil.example) <b>x</b>', '/games/1', 'game-1'))->toMail();
        $this->assertNull($mail->view['html']);
        $text = view($mail->view['text'], $mail->viewData)->render();
        $this->assertStringContainsString('[click](https://evil.example) <b>x</b>', $text);
        $this->assertStringContainsString(url('/games/1'), $text);
    }

    public function test_settings_and_devices(): void
    {
        $user = User::factory()->create();
        $good = ['alerts' => ['message', 'missing'], 'email_alerts' => false, 'quiet_from' => '23:00', 'quiet_to' => '07:30', 'timezone' => 'Asia/Calcutta'];
        $this->actingAs($user)->put('/settings', $good)->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame([true, true, false, false], [$user->wants('message'), $user->wants('missing'), $user->wants('started'), $user->email_alerts]);
        $this->assertEqualsCanonicalizing(['message', 'missing'], $this->get('/settings')->inertiaProps('alerts'));
        $this->put('/settings', ['quiet_to' => null] + $good)->assertSessionHasErrors('quiet_to');
        $this->put('/settings', ['quiet_to' => '23:00'] + $good)->assertSessionHasErrors('quiet_to');
        $this->assertSame('Asia/Kolkata', $user->timezone); // the name that every server knows
        $this->put('/settings', ['timezone' => 'Mars/Base'] + $good)->assertSessionHasNoErrors();
        $this->assertSame('UTC', $user->refresh()->timezone);
        $this->put('/settings', ['quiet_from' => null, 'quiet_to' => null] + $good)->assertSessionHasNoErrors();

        foreach (['http://fcm.googleapis.com/x', 'https://localhost/x', 'https://fcm.googleapis.com@evil.example/x', 'https://fcm.googleapis.com.evil.example/x', 'https://evilpush.apple.com/x'] as $bad) {
            $this->addDevice($user, $bad)->assertSessionHasErrors('endpoint');
        }
        foreach (['https://updates.push.services.mozilla.com/wpush/v2/x', 'https://wns2-am3p.notify.windows.com/w/?token=x', 'https://web.push.apple.com/x'] as $ok) {
            $this->addDevice($user, $ok)->assertSessionHasNoErrors();
        }
        // The same browser, now used by someone else, stops alerting the first person.
        $this->addDevice($other = User::factory()->create(), $ok);
        $this->assertSame([2, 1], [$user->pushSubscriptions()->count(), $other->pushSubscriptions()->count()]);
        $this->post('/logout', ['endpoint' => $ok]);
        $this->assertSame(0, $other->pushSubscriptions()->count());
    }
}
