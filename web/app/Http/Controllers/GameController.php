<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Models\Conversation;
use App\Models\Game;
use App\Models\Phase;
use App\Models\Seat;
use App\Models\SeatRequest;
use App\Services\GameService;
use App\Services\Messenger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Turns requests into GameService calls, and games into pages. The rules live in the service. */
class GameController extends Controller
{
    public function __construct(private GameService $games, private Messenger $messenger) {}

    public function index(Request $request): Response
    {
        $unread = $this->messenger->unreadByGame($request->user());
        $mine = fn (Builder $q) => $q->where('user_id', $request->user()->id);
        // Only who has sealed is loaded here, never what they ordered.
        $list = fn (Builder $q) => $q->with(['seats', 'latestPhase.submissions:id,phase_id,seat_id,ready'])->latest('id')->limit(50)->get()
            ->map(fn (Game $game) => $this->row($game, $request->user()->id) + ['unread' => $unread[$game->id] ?? 0]);

        return Inertia::render('Lobby', [
            'tutorialPassed' => $request->user()->tutorial_passed,
            'mine' => $list(Game::whereHas('seats', $mine)),
            'open' => $list(Game::where('is_public', true)->where('status', GameStatus::Lobby)->whereDoesntHave('seats', $mine)),
            'vacant' => $list(Game::where('is_public', true)->where('status', GameStatus::Active)
                ->whereDoesntHave('seats', $mine)->whereHas('seats', fn (Builder $q) => $q->whereNotNull('flagged_at'))),
        ]);
    }

    /** One line of the lobby. */
    private function row(Game $game, int $userId): array
    {
        $phase = $game->latestPhase;
        $open = $phase && ! $phase->resolved_at ? $phase : null;
        $seat = $game->seats->firstWhere('user_id', $userId);
        $sealed = $open?->submissions->where('ready', true)->pluck('seat_id');
        $deciders = $open && $seat ? $this->games->deciders($open->state) : collect();

        return [
            'id' => $game->id,
            'name' => $game->name,
            'status' => $game->status,
            'players' => $game->seats->count(),
            'orderHours' => $game->order_hours,
            'turn' => $open?->label(),
            'deadline' => $open?->deadline_at->toIso8601String(),
            'hours' => $open && $open->state['phase'] !== 'orders' ? $game->adjust_hours : $game->order_hours,
            'centers' => $phase?->state['centers'],
            'mine' => $open && $seat ? [
                'power' => $seat->power,
                'decides' => $deciders->contains($seat->power),
                'sealed' => $sealed->contains($seat->id),
                'waiting' => $game->seats->whereIn('power', $deciders)->whereNotIn('id', $sealed)->count(),
            ] : null,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('games.show', $this->games->create($request->user(), $request->all()));
    }

    /** Opening an invite link lets this browser session see the game and join it. */
    public function invite(Request $request, string $code): RedirectResponse
    {
        $game = Game::where('invite_code', $code)->firstOrFail();
        $request->session()->put("invited.{$game->id}", true);

        return redirect()->route('games.show', $game);
    }

    public function show(Request $request, Game $game, ?int $number = null): Response
    {
        return $this->page($request, $game, $number);
    }

    /** The same page as the game, with messages beside the map in place of orders. */
    public function messages(Request $request, Game $game, ?Conversation $conversation = null): Response
    {
        $seat = $game->seats()->where('user_id', $request->user()->id)->firstOrFail();
        abort_if($game->status === GameStatus::Lobby, 404);
        abort_if($conversation && ! $this->messenger->list($seat)->contains('id', $conversation->id), 404);

        return $this->page($request, $game, null, [
            'chatting' => true,
            'thread' => $conversation ? $this->messenger->messages($seat, $conversation, max(100, $request->integer('show'))) : null,
        ]);
    }

    private function page(Request $request, Game $game, ?int $number, array $chat = ['chatting' => false, 'thread' => null]): Response
    {
        abort_unless($game->visibleTo($request->user()), 404);
        $game->load(['seats' => fn ($q) => $q->orderBy('id'), 'seats.user', 'seats.requests.user']);
        $phases = $game->phases()->orderBy('number')->get();
        $phase = $number === null ? $phases->last() : $phases->firstWhere('number', $number);
        abort_if($number !== null && ! $phase, 404);
        $user = $request->user();
        $seat = $game->seats->firstWhere('user_id', $user->id);
        $isHost = $game->host_id === $user->id;

        return Inertia::render('Game', [
            'game' => [
                'id' => $game->id,
                'name' => $game->name,
                'status' => $game->status,
                'orderHours' => $game->order_hours,
                'adjustHours' => $game->adjust_hours,
                'winner' => $game->winner,
                'isHost' => $isHost,
                'inviteUrl' => $seat ? route('games.invite', $game->invite_code) : null,
            ],
            'seats' => $game->seats->map(fn (Seat $s) => [
                'id' => $s->id,
                'power' => $s->power,
                'player' => $s->user->name,
                'mine' => $s->id === $seat?->id,
                'open' => $s->flagged_at !== null,
                'alive' => $phases->last()?->fields((string) $s->power) ?? true,
                'asked' => $s->requests->contains('user_id', $user->id),
                'requests' => $isHost ? $s->requests->map(fn (SeatRequest $r) => ['id' => $r->id, 'player' => $r->user->name]) : [],
            ]),
            'phase' => $phase ? [
                'id' => $phase->id,
                'number' => $phase->number,
                'label' => $phase->label(),
                'state' => $phase->state,
                'results' => $phase->results,
                'deadline' => $phase->deadline_at->toIso8601String(),
                'open' => $phase->resolved_at === null,
            ] : null,
            'history' => $phases->map(fn (Phase $p) => ['number' => $p->number, 'label' => $p->label()]),
            'mine' => $seat && $phase && $phase->resolved_at === null ? $this->mine($phase, $seat) : null,
            'chats' => $seat && $phase ? $this->messenger->list($seat) : null,
            'canWrite' => $seat && $phase && $this->messenger->canWrite($seat),
            ...$chat,
        ]);
    }

    /** The only place that reads orders and votes for display, and only this player's own. */
    private function mine(Phase $phase, Seat $seat): array
    {
        $saved = $phase->submissions()->where('seat_id', $seat->id)->first();

        return [
            'power' => $seat->power,
            'decides' => $this->games->deciders($phase->state)->contains($seat->power),
            'orders' => $saved?->orders,
            'ready' => (bool) $saved?->ready,
            'canVote' => $this->games->canVote($phase, $seat),
            'voted' => $phase->drawVotes()->where('seat_id', $seat->id)->exists(),
            'drawProposed' => $phase->drawVotes()->exists(),
        ];
    }

    public function join(Request $request, Game $game): RedirectResponse
    {
        abort_unless($game->visibleTo($request->user()), 404);
        // Seeing a private game means having opened its invite link, or already being in it.
        $this->games->join($request->user(), $game, $game->invite_code);

        return back();
    }

    public function saveOrders(Request $request, Phase $phase): RedirectResponse
    {
        $data = $request->validate(['orders' => ['present', 'array'], 'ready' => ['required', 'boolean']]);
        $this->games->saveOrders($request->user(), $phase, $data['orders'], $data['ready']);

        return back();
    }

    public function voteDraw(Request $request, Phase $phase): RedirectResponse
    {
        $this->games->voteDraw($request->user(), $phase, $request->validate(['agree' => ['required', 'boolean']])['agree']);

        return back();
    }

    public function requestSeat(Request $request, Seat $seat): RedirectResponse
    {
        abort_unless($seat->game->visibleTo($request->user()), 404);
        $this->games->requestSeat($request->user(), $seat);

        return back();
    }

    public function approveRequest(Request $request, SeatRequest $seatRequest): RedirectResponse
    {
        $this->games->approveRequest($request->user(), $seatRequest);

        return back();
    }
}
