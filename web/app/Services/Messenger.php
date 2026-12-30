<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Events\MessagePosted;
use App\Jobs\SendAlert;
use App\Models\Conversation;
use App\Models\Game;
use App\Models\Intercept;
use App\Models\Member;
use App\Models\Message;
use App\Models\Phase;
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

    private const INTERCEPTS = 2;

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

    /**
     * Writes to one or more other seats. Their conversation starts with its first message.
     * `$plan` holds orders for any units on the board, as an idea and nothing more (12.10).
     */
    public function write(User $user, Game $game, array $seatIds, string $body, ?array $plan = null): Message
    {
        return $this->locked($game->id, function (Game $game) use ($user, $seatIds, $body, $plan) {
            $seat = $this->seatOf($user, $game);
            $this->require($game->status !== GameStatus::Lobby, 'Messages open when the game starts.');
            $plan = $plan ? $this->plan($game, $plan) : null;
            $others = $game->seats()->whereKey($seatIds)->whereKeyNot($seat->id)->get();
            $this->require($others->isNotEmpty() && $others->count() === count(array_unique($seatIds)), 'Choose who to write to.');
            $this->require($others->contains(fn (Seat $s) => ! $s->isComputer()), 'Computer players do not read messages.');

            return $this->post($seat, $this->between($game, $others->pluck('id')->push($seat->id)), $body, $plan);
        });
    }

    /** @return array{phase: int, orders: list<array>} */
    private function plan(Game $game, array $orders): array
    {
        $phase = $game->openPhase;
        $this->require($phase && $phase->state['phase'] === 'orders', 'Plans can be sent only while orders are being written.');
        $units = array_column($phase->state['units'], null, 'at');
        $map = app(Resolver::class)->map()['provinces'];
        $orders = array_values(array_filter(app(GameService::class)->checkOrders($orders, 'orders', true), fn (array $o) => isset($units[$o['at']])
            && collect(['from', 'to'])->every(fn (string $key) => ! isset($o[$key]) || isset($map[$o[$key]]))));
        $this->require($orders, 'This plan is empty.');

        return ['phase' => $phase->number, 'orders' => array_map(fn (array $o) => ['power' => $units[$o['at']]['power']] + $o, $orders)];
    }

    public function reply(User $user, Conversation $conversation, string $body): Message
    {
        return $this->locked($conversation->game_id, function (Game $game) use ($user, $conversation, $body) {
            $seat = $this->seatOf($user, $game);
            $this->require($conversation->members()->where('seat_id', $seat->id)->exists(), 'You are not in this conversation.');

            return $this->post($seat, $conversation, $body);
        });
    }

    private function post(Seat $seat, Conversation $conversation, string $body, ?array $plan = null): Message
    {
        $this->require($this->canWrite($seat), 'Your power is out of the game. You can still read.');
        $this->require($seat->game->allowsMessages($conversation->is_public), $seat->game->press === 'none' ? 'This game is played without messages.' : 'In this game you can only write to everyone.');
        $message = $conversation->messages()->create([
            'seat_id' => $seat->id, 'user_id' => $seat->user_id, 'body' => $body, 'plan' => $plan,
            'number' => $conversation->messages()->max('number') + 1, 'phase' => $seat->game->phases()->max('number'),
        ]);
        $members = $conversation->members()->with('seat')->get();
        $members->firstWhere('seat_id', $seat->id)->update(['read_to' => $message->id]);
        foreach ($members->where('seat_id', '!=', $seat->id)->whereNotNull('seat.user_id') as $member) {
            SendAlert::dispatch('message', $member->seat_id, $message->id)->delay(self::ALERT_AFTER_SECONDS);
        }
        MessagePosted::dispatch($members->pluck('seat.user_id')->filter()->values()->all());

        return $message;
    }

    /** An eliminated player reads but does not write (10.5). Once the game is over, everyone may talk. */
    public function canWrite(Seat $seat): bool
    {
        return $seat->game->status !== GameStatus::Active || $seat->game->openPhase->fields($seat->power);
    }

    public function markRead(Seat $seat, Conversation $conversation, int $upTo): void
    {
        $seen = $conversation->messages()->where('number', '<=', $upTo + $this->hiddenBefore($seat, $conversation))->max('id');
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
        $told = fn (Message $m) => ['power' => $m->seat->power, 'body' => (string) str($m->body ?: 'A plan')->limit(80), 'at' => $m->created_at->toIso8601String()];
        // What the others said to each other, once the game is over and the host wanted it so.
        $opened = $seat->game->opensMessages() ? $seat->game->conversations()->whereDoesntHave('members', fn (Builder $q) => $q->where('seat_id', $seat->id))
            ->has('messages')->with('members.seat')->withMax('messages', 'id')->get() : collect();
        $newest = Message::with('seat')->findMany($opened->pluck('messages_max_id'))->keyBy('id');
        $opened = $opened->map(fn (Conversation $c) => [
            'id' => $c->token, 'isPublic' => false, 'opened' => true, 'powers' => $c->members->pluck('seat.power')->values(), 'unread' => 0, 'muted' => false,
            'last' => $told($newest->get($c->messages_max_id)),
        ]);

        return $members->sortBy([['conversation.is_public', 'desc'], ['messages_max_id', 'desc']])->values()->map(fn (Member $m) => [
            'id' => $m->conversation->token,
            'isPublic' => $m->conversation->is_public,
            'opened' => false,
            'powers' => $m->conversation->members->where('seat_id', '!=', $seat->id)->pluck('seat.power')->values(),
            'unread' => $m->unread,
            'muted' => $m->muted,
            'last' => ($message = $last->get($m->messages_max_id)) ? $told($message) : null,
        ])->concat($opened);
    }

    /** Whether this player may read what was written before they sat down. */
    private function seesAll(Seat $seat, Conversation $conversation): bool
    {
        return $conversation->is_public || $seat->game->opensMessages();
    }

    /** How many messages came before the first one this player may see. Their numbers start after it, so that a replacement does not learn how much was said. */
    private function hiddenBefore(Seat $seat, Conversation $conversation): int
    {
        return $this->seesAll($seat, $conversation) ? 0 : (int) $conversation->messages()->where('id', '<=', $seat->messages_after)->max('number');
    }

    /** The newest messages this seat may see, oldest first. */
    public function messages(Seat $seat, Conversation $conversation, int $count): array
    {
        $messages = $conversation->messages()->with('seat', 'user')
            ->when(! $this->seesAll($seat, $conversation), fn (Builder $q) => $q->where('id', '>', $seat->messages_after))
            ->latest('id')->limit($count + 1)->get();
        $hidden = $this->hiddenBefore($seat, $conversation);
        $spies = $seat->game->opensMessages() ? Intercept::with('seat')->whereIn('message_id', $messages->pluck('id'))->get()->groupBy('message_id') : collect();

        return [
            'id' => $conversation->token,
            'earlier' => $messages->count() > $count,
            'messages' => $messages->take($count)->reverse()->values()->map(fn (Message $m) => [
                'id' => $m->number - $hidden, 'power' => $m->seat->power, 'player' => $seat->game->hidesNames() ? null : $m->user->name, 'mine' => $m->user_id === $seat->user_id,
                'phase' => $m->phase, 'body' => $m->body, 'plan' => $m->plan, 'at' => $m->created_at->toIso8601String(),
                'spies' => $spies->get($m->id)?->pluck('seat.power')->values() ?? [],
            ]),
        ];
    }

    /**
     * Shows one random private message of another power, from a conversation this seat is not in (1.3).
     *
     * Each conversation counts once per phase, so nobody can bury a secret under small talk. One attempt per phase,
     * found or not, so asking about everybody in turn does not tell who is writing to whom.
     */
    public function intercept(User $user, Game $game, int $targetId): bool
    {
        return $this->locked($game->id, function (Game $game) use ($user, $targetId) {
            $seat = $this->seatOf($user, $game);
            $this->require($game->status === GameStatus::Active && $this->canWrite($seat), 'Only a power that is still in the game can intercept messages.');
            $this->require($game->press === 'all', 'There are no private messages in this game.');
            $this->require($this->interceptsLeft($seat), 'You have used all your intercepts.');
            $this->require($targetId !== $seat->id && $game->seats()->whereKey($targetId)->exists(), 'Choose another power.');
            $phase = $game->openPhase;
            $this->require($seat->intercept_phase < $phase->number, 'You have already tried to intercept in this phase. Try again in the next one.');
            $seat->update(['intercept_phase' => $phase->number]);

            $recent = $game->phases()->get(['number', 'state'])->filter(fn (Phase $p) => $p->state['year'] >= $phase->state['year'] - 1)->min('number');
            $places = Message::where('interceptable', true)->where('phase', '>=', $recent)
                ->whereNotIn('id', $seat->intercepts()->select('message_id'))
                ->whereHas('conversation', fn (Builder $q) => $q->where('is_public', false)
                    ->whereRelation('members', 'seat_id', $targetId)
                    ->whereDoesntHave('members', fn (Builder $q) => $q->where('seat_id', $seat->id)))
                ->get(['id', 'conversation_id', 'phase'])->groupBy(fn (Message $m) => "{$m->conversation_id} {$m->phase}");
            if ($places->isEmpty()) {
                return false;
            }
            $seat->intercepts()->create(['user_id' => $user->id, 'message_id' => $places->random()->random()->id]);

            return true;
        });
    }

    private function interceptsLeft(Seat $seat): int
    {
        return self::INTERCEPTS - $seat->intercepts()->count();
    }

    /** What this seat can still intercept (null once it is out or the game is over), and what its player has found. A replacement does not see the last player's finds (12.6). */
    public function intercepts(Seat $seat): array
    {
        return [
            'left' => $seat->game->status === GameStatus::Active && $seat->game->press === 'all' && $this->canWrite($seat) ? $this->interceptsLeft($seat) : null,
            'tried' => $seat->game->openPhase && $seat->intercept_phase >= $seat->game->openPhase->number,
            'found' => $seat->intercepts()->where('user_id', $seat->user_id)->with('message.seat', 'message.conversation.members.seat')->oldest('id')->get()
                ->map(fn (Intercept $i, int $n) => [
                    'id' => $n, 'from' => $i->message->seat->power,
                    'to' => $i->message->conversation->members->where('seat_id', '!=', $i->message->seat_id)->pluck('seat.power')->values(),
                    'body' => $i->message->body, 'plan' => $i->message->plan, 'at' => $i->message->created_at->toIso8601String(),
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
