<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Events\MessagePosted;
use App\Jobs\SendAlert;
use App\Models\Conversation;
use App\Models\Game;
use App\Models\Member;
use App\Models\Message;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Conversations belong to seats, so they carry on when a replacement sits down (rule 12.6). */
class Messenger
{
    use ChangesGames;

    /** Long enough for someone who is already looking at the conversation to be spared the alert. */
    private const ALERT_AFTER_SECONDS = 10;

    /** The conversation between exactly these seats. */
    public function between(Game $game, Collection $seatIds): Conversation
    {
        $seatIds = $seatIds->sort()->values();
        $conversation = $game->conversations()->firstOrCreate(
            ['key' => $seatIds->implode('-')],
            ['is_public' => $seatIds->count() === $game->seats()->count()],
        );
        if ($conversation->wasRecentlyCreated) {
            $conversation->members()->createMany($seatIds->map(fn (int $id) => ['seat_id' => $id]));
        }

        return $conversation;
    }

    /** Writes to one or more other seats. Their conversation starts with its first message. */
    public function write(User $user, Game $game, array $seatIds, string $body): Message
    {
        return $this->locked($game->id, function (Game $game) use ($user, $seatIds, $body) {
            $seat = $this->seatOf($user, $game);
            $this->require($game->status !== GameStatus::Lobby, 'Messages open when the game starts.');
            $others = $game->seats()->whereKey($seatIds)->whereKeyNot($seat->id)->pluck('id');
            $this->require($others->isNotEmpty() && $others->count() === count(array_unique($seatIds)), 'Choose who to write to.');

            return $this->post($seat, $this->between($game, $others->push($seat->id)), $body);
        });
    }

    public function reply(User $user, Conversation $conversation, string $body): Message
    {
        return $this->locked($conversation->game_id, function (Game $game) use ($user, $conversation, $body) {
            $seat = $this->seatOf($user, $game);
            $this->require($conversation->members()->where('seat_id', $seat->id)->exists(), 'You are not in this conversation.');

            return $this->post($seat, $conversation, $body);
        });
    }

    private function post(Seat $seat, Conversation $conversation, string $body): Message
    {
        $this->require($this->canWrite($seat), 'Your power is out of the game. You can still read.');
        $message = $conversation->messages()->create(['seat_id' => $seat->id, 'user_id' => $seat->user_id, 'body' => $body]);
        $members = $conversation->members()->with('seat')->get();
        $members->firstWhere('seat_id', $seat->id)->update(['read_to' => $message->id]);
        foreach ($members->where('seat_id', '!=', $seat->id) as $member) {
            SendAlert::dispatch('message', $member->seat_id, $message->id)->delay(self::ALERT_AFTER_SECONDS);
        }
        MessagePosted::dispatch($members->pluck('seat.user_id')->all());

        return $message;
    }

    /** An eliminated player reads but does not write (10.5). Once the game is over, everyone may talk. */
    public function canWrite(Seat $seat): bool
    {
        return $seat->game->status !== GameStatus::Active || $seat->game->openPhase->fields($seat->power);
    }

    public function markRead(Seat $seat, Conversation $conversation, int $upTo): void
    {
        $seen = $conversation->messages()->where('id', '<=', $upTo)->max('id');
        $seat->memberships()->where('conversation_id', $conversation->id)->where('read_to', '<', $seen ?? 0)->update(['read_to' => $seen]);
    }

    /** Every conversation this seat may see, the public channel first and then the newest. */
    public function list(Seat $seat): Collection
    {
        $members = $seat->memberships()->with('conversation.members.seat')->withMax('messages', 'id')
            ->withCount(['messages as unread' => fn (Builder $q) => $q->whereColumn('messages.id', '>', 'members.read_to')])->get()
            // A replacement is not even told whom the last player was writing to.
            ->filter(fn (Member $m) => $m->conversation->is_public || $m->messages_max_id > $seat->messages_after);
        $last = Message::with('seat')->findMany($members->pluck('messages_max_id')->filter())->keyBy('id');

        return $members->sortBy([['conversation.is_public', 'desc'], ['messages_max_id', 'desc']])->values()->map(fn (Member $m) => [
            'id' => $m->conversation_id,
            'isPublic' => $m->conversation->is_public,
            'powers' => $m->conversation->members->where('seat_id', '!=', $seat->id)->pluck('seat.power')->values(),
            'unread' => $m->unread,
            'muted' => $m->muted,
            'last' => ($message = $last->get($m->messages_max_id)) ? [
                'power' => $message->seat->power, 'body' => str($message->body)->limit(80), 'at' => $message->created_at->toIso8601String(),
            ] : null,
        ]);
    }

    /** The newest messages this seat may see, oldest first. */
    public function messages(Seat $seat, Conversation $conversation, int $count): array
    {
        $messages = $conversation->messages()->with('seat', 'user')
            ->when(! $conversation->is_public, fn (Builder $q) => $q->where('id', '>', $seat->messages_after))
            ->latest('id')->limit($count + 1)->get();

        return [
            'id' => $conversation->id,
            'earlier' => $messages->count() > $count,
            'messages' => $messages->take($count)->reverse()->values()->map(fn (Message $m) => [
                'id' => $m->id, 'power' => $m->seat->power, 'player' => $m->user->name, 'mine' => $m->user_id === $seat->user_id,
                'body' => $m->body, 'at' => $m->created_at->toIso8601String(),
            ]),
        ];
    }

    /** Unread messages per game id, without muted conversations. */
    public function unreadByGame(User $user): Collection
    {
        return Message::join('members', fn ($join) => $join->on('members.conversation_id', 'messages.conversation_id')->on('messages.id', '>', 'members.read_to'))
            ->join('seats', 'seats.id', 'members.seat_id')
            ->where('seats.user_id', $user->id)->where('members.muted', false)
            ->groupBy('seats.game_id')->selectRaw('seats.game_id, count(*) as unread')->pluck('unread', 'game_id');
    }

    /** A new player starts with everything read and nothing muted, and sees no older private message. */
    public function handOver(Seat $seat): void
    {
        $last = Message::max('id') ?? 0;
        $seat->update(['messages_after' => $last]);
        $seat->memberships()->update(['read_to' => $last, 'muted' => false]);
    }
}
