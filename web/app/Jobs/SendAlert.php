<?php

namespace App\Jobs;

use App\Enums\GameStatus;
use App\Models\Message;
use App\Models\Phase;
use App\Models\Seat;
use App\Notifications\Alert;
use App\Services\Deciding;
use App\Services\Resolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use NotificationChannels\WebPush\WebPushChannel;
use RuntimeException;

/**
 * One alert for one seat. Everything is decided when it is delivered, not when it is queued:
 * who sits there, what they want to hear, and whether it is still worth saying.
 */
class SendAlert implements ShouldQueue
{
    use Queueable;

    /** A mail server that is down for a moment should not cost anyone their reminder. Each try asks anew whether it is still worth saying. */
    public int $tries = 5;

    /** @var list<int> seconds before each new try */
    public array $backoff = [60, 300, 900, 3600];

    /** Reminder => hours before the deadline, latest first. */
    public const REMINDERS = ['missing' => 1, 'hours_left' => 2, 'day_left' => 24];

    /** What a player can switch off. */
    public const CHOICES = ['started', 'day_left', 'hours_left', 'missing', 'resolved', 'message'];

    /** @param string $kind 'message', 'turn', 'moved', 'grace', 'ended' or a reminder. $about is the message's or the phase's id. */
    public function __construct(public string $kind, public int $seatId, public int $about)
    {
        // The worker empties the default queue first, so alerts never hold up a turn.
        $this->onQueue('alerts')->afterCommit();
    }

    public function handle(Deciding $deciding, Resolver $resolver): void
    {
        $seat = Seat::with('user', 'game')->find($this->seatId);
        $user = $seat?->user;
        if (! $user) {
            return; // the game was cancelled, or the computer has the seat by now
        }
        $alert = match ($this->kind) {
            'message' => $this->message($seat, $resolver->map()['powers']),
            'turn' => $this->turn($seat, $deciding),
            'moved' => $this->moved($seat, $deciding, 'The site was down for a while.'),
            'grace' => $this->moved($seat, $deciding, 'Time ran out and you had saved nothing, so the game waits one more day for you. It does so only once.'),
            'ended' => $this->ended($seat, $resolver->map()),
            default => $this->reminder($seat),
        };
        if (! $alert) {
            return;
        }
        if ($until = $user->quietUntil()) {
            self::dispatch($this->kind, $this->seatId, $this->about)->delay($until);

            return;
        }

        // Email covers having no device, an expired one, and a push service that is down.
        $down = false;
        $reports = collect(rescue(fn () => app(WebPushChannel::class)->send($user, $alert), function () use (&$down) {
            $down = true;

            return [];
        }));
        if ($reports->contains(fn ($report) => $report->isSuccess())) {
            return;
        }
        if ($user->email_alerts && $alert->mayEmail) {
            $user->notifyNow($alert, ['mail']);

            return;
        }
        // A device that is gone stays gone. Anything else is worth another try, because nothing else reaches this player.
        throw_if($down || $reports->contains(fn ($report) => ! $report->isSubscriptionExpired()), new RuntimeException('No push service took the alert.'));
    }

    private function message(Seat $seat, array $powers): ?Alert
    {
        $message = Message::with('seat', 'conversation')->findOrFail($this->about);
        $member = $seat->memberships()->where('conversation_id', $message->conversation_id)->firstOrFail();
        if (! $seat->user->wants('message') || $member->muted || $member->read_to >= $message->id) {
            return null;
        }
        $to = $message->conversation->is_public ? ' to everyone' : ($message->conversation->members()->count() > 2 ? ' to your group' : '');

        return new Alert(
            title: $powers[$message->seat->power]['name']."$to, {$seat->game->name}",
            body: (string) str($message->body ?: 'A plan, to look at on your map')->limit(160),
            url: route('games.messages', [$seat->game_id, $message->conversation], false),
            tag: "conversation-{$message->conversation_id}",
            // One email per conversation until it is read, not one per message.
            mayEmail: ! $message->conversation->messages()->where('id', '>', $member->read_to)->where('id', '<', $message->id)->exists(),
        );
    }

    /** One alert covers both the phase that was resolved and the one that opened with it. */
    private function turn(Seat $seat, Deciding $deciding): ?Alert
    {
        $phase = Phase::findOrFail($this->about);
        if ($phase->resolved_at) {
            return null;
        }
        $before = $seat->game->phases()->where('number', $phase->number - 1)->first();
        $lines = array_filter([
            $before && $seat->user->wants('resolved') ? "{$before->label()}: resolved. See what happened." : null,
            $seat->user->wants('started') && $deciding->deciders($phase->state)->contains($seat->power)
                ? "{$phase->label()}: yours are due ".$this->due($phase, $seat).'.' : null,
        ]);

        return $lines ? $this->aboutGame($seat, $seat->game->name, implode(' ', $lines)) : null;
    }

    /** There is more time than the player thinks (12.13, 12.14). */
    private function moved(Seat $seat, Deciding $deciding, string $why): ?Alert
    {
        $phase = Phase::findOrFail($this->about);
        $waits = ! $phase->resolved_at && $deciding->deciders($phase->state)->contains($seat->power)
            && ! $phase->submissions()->where('seat_id', $seat->id)->where('ready', true)->exists();

        return $waits && $seat->user->wants('started')
            ? $this->aboutGame($seat, "More time, {$seat->game->name}", "$why {$phase->label()}: yours are now due {$this->due($phase, $seat)}.") : null;
    }

    private function ended(Seat $seat, array $map): ?Alert
    {
        $powers = $map['powers'];
        $body = match ($seat->game->status) {
            GameStatus::Won => $powers[$seat->game->winner]['name'].($seat->game->latestPhase->centers($seat->game->winner) >= $map['centersToWin'] ? ' won the game.' : ' came out ahead after the last year.'),
            GameStatus::Drawn => 'The game ended in a draw between '.Arr::join(array_map(fn (string $p) => $powers[$p]['name'], $seat->game->sharers), ', ', ' and ').'.',
            default => 'Nobody is left to play it.',
        };

        return $seat->user->wants('resolved') ? $this->aboutGame($seat, "{$seat->game->name} is over", $body) : null;
    }

    private function reminder(Seat $seat): ?Alert
    {
        $phase = Phase::findOrFail($this->about);
        $saved = $phase->submissions()->where('seat_id', $seat->id)->first();
        $minutes = (int) ceil(now()->diffInMinutes($phase->deadline_at));
        if ($phase->resolved_at || $minutes <= 0 || $saved?->ready) {
            return null;
        }
        // An empty list of builds is a choice. An empty list of anything else is not.
        $nothing = ! $saved || ($saved->orders === [] && $phase->state['phase'] !== 'builds');
        // After quiet hours several reminders can come due together. Only the most urgent one is sent.
        $fits = collect(self::REMINDERS)->filter(fn (int $hours, string $kind) => $minutes <= $hours * 60
            && $seat->user->wants($kind) && ($kind !== 'missing' || $nothing))->keys()->first();
        if ($fits !== $this->kind) {
            return null;
        }
        $left = $minutes >= 90 ? round($minutes / 60).' hours' : ($minutes > 55 ? '1 hour' : "$minutes minutes");
        $state = $nothing ? 'You have not saved anything yet.' : 'You have a draft, but it is not sealed.';

        return $this->aboutGame($seat, "$left left, {$seat->game->name}", "{$phase->label()}: due {$this->due($phase, $seat)}. $state", $minutes * 60);
    }

    private function due(Phase $phase, Seat $seat): string
    {
        return $phase->deadline_at->copy()->timezone($seat->user->timezone)->format('D j M, H:i T');
    }

    private function aboutGame(Seat $seat, string $title, string $body, int $ttl = 86400): Alert
    {
        return new Alert($title, $body, route('games.show', $seat->game_id, false), "game-{$seat->game_id}", ttl: $ttl);
    }
}
