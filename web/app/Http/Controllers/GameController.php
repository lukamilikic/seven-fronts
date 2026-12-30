<?php

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Models\Conversation;
use App\Models\Game;
use App\Models\Phase;
use App\Models\Seat;
use App\Services\ComputerPlayer;
use App\Services\Deadlines;
use App\Services\Deciding;
use App\Services\Endings;
use App\Services\GameService;
use App\Services\Lobby;
use App\Services\Messenger;
use App\Services\Resolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Turns requests into calls of the services, and games into pages. The rules live in the services. */
class GameController extends Controller
{
    public function __construct(private GameService $games, private Lobby $lobby, private Deadlines $deadlines, private Deciding $deciding, private Messenger $messenger, private Endings $endings) {}

    public function index(Request $request): Response
    {
        $unread = $this->messenger->unreadByGame($request->user());
        $mine = fn (Builder $q) => $q->where('user_id', $request->user()->id);
        // Only who has sealed is loaded here, never what they ordered. */
        $list = function (string $name, Builder $q) use ($request, $unread) {
            $show = min(500, max(20, $request->integer($name)));
            /** @var \Illuminate\Database\Eloquent\Collection<int, Game> $games */
            $games = $q->with(['seats', 'latestPhase.submissions:id,phase_id,seat_id,ready'])
                ->orderByRaw("status in ('lobby', 'active') desc")->latest('id')->limit($show + 1)->get();

            return [
                'rows' => $games->take($show)->map(fn (Game $game) => $this->row($game, $request->user()->id) + ['unread' => $unread[$game->id] ?? 0]),
                'more' => $games->count() > $show,
            ];
        };

        return Inertia::render('Lobby', [
            'tutorialPassed' => $request->user()->tutorial_passed,
            'verified' => $request->user()->hasVerifiedEmail(),
            'mine' => fn () => $list('mine', Game::whereHas('seats', $mine)),
            'open' => fn () => $list('open', Game::where('is_public', true)->where('status', GameStatus::Lobby)->whereDoesntHave('seats', $mine)),
            'vacant' => fn () => $list('vacant', Game::where('is_public', true)->where('status', GameStatus::Active)
                ->whereDoesntHave('seats', $mine)->whereHas('seats', fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNotNull('flagged_at')->orWhereNull('user_id'))
                ->whereExists(fn ($q) => $q->from('phases')->whereColumn('phases.game_id', 'seats.game_id')->whereNull('resolved_at') // still on the board
                    ->whereRaw("phases.state::jsonb->'units' @> jsonb_build_array(jsonb_build_object('power', seats.power))")))),
        ]);
    }

    /** One line of the lobby. */
    private function row(Game $game, int $userId): array
    {
        $phase = $game->latestPhase;
        $open = $phase && ! $phase->resolved_at ? $phase : null;
        $seat = $game->seats->firstWhere('user_id', $userId);
        $sealed = $open?->submissions->where('ready', true)->pluck('seat_id');
        $deciders = $open && $seat ? $this->deciding->deciders($open->state) : collect();

        return [
            'id' => $game->id,
            'name' => $game->name,
            'status' => $game->status,
            'players' => $game->seats->count(),
            'computers' => $game->seats->whereNull('user_id')->count(),
            'orderHours' => $game->order_hours,
            'adjustHours' => $game->adjust_hours,
            'terms' => $game->only('press', 'anonymous', 'computers', 'reliable', 'grace', 'reveal', 'weekends_off', 'time_zone') + ['last_year' => $game->knownLastYear()],
            'turn' => $open?->label(),
            'deadline' => $open?->deadline_at->toIso8601String(),
            'hours' => $open && $open->state['phase'] !== 'orders' ? $game->adjust_hours : $game->order_hours,
            'centers' => $phase?->state['centers'],
            'mine' => $open && $seat ? [
                'power' => $seat->power,
                'decides' => $deciders->contains($seat->power),
                'sealed' => $sealed->contains($seat->id),
                'waiting' => $this->deciding->awaited($game, $open->state)->whereNotIn('id', $sealed)->count(),
            ] : null,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect()->route('games.show', $this->lobby->create($request->user(), $request->all()));
    }

    /** Opening an invite link lets this browser session see the game and join it. */
    public function invite(Request $request, string $code): RedirectResponse
    {
        $game = Game::where('invite_code', $code)->firstOrFail();
        $request->session()->put("invited.{$game->id}", true);

        return redirect()->route('games.show', $game);
    }

    /** The current turn, or first the ones that were resolved while this player was away. */
    public function show(Request $request, Game $game, ?int $number = null): Response|RedirectResponse
    {
        abort_unless($game->visibleTo($request->user()), 404);
        if ($number === null && ! $request->hasHeader('X-Inertia-Partial-Data')) {
            $seat = $game->seats()->where('user_id', $request->user()->id)->first();
            if ($next = $seat ? $this->unseen($seat)->first() : null) {
                return redirect()->route('games.show', [$game, $next]);
            }
        }

        return $this->page($request, $game, $number);
    }

    /** Resolved turns this player has not watched yet. */
    private function unseen(Seat $seat): Collection
    {
        return $seat->game->phases()->whereNotNull('results')->where('number', '>', $seat->seen_phase)->orderBy('number')->pluck('number');
    }

    public function seen(Request $request, Game $game): RedirectResponse
    {
        $upTo = $request->validate(['up_to' => ['required', 'integer', 'min:0', 'max:1000000']])['up_to'];
        $seat = $game->seats()->where('user_id', $request->user()->id)->firstOrFail();
        $last = $game->phases()->whereNotNull('results')->where('number', '<=', $upTo)->max('number') ?? 0;
        $seat->update(['seen_phase' => max($seat->seen_phase, $last)]);

        return redirect()->route('games.show', $game);
    }

    /** For the player's own eyes. A replacement starts with an empty page. */
    public function notes(Request $request, Game $game): RedirectResponse
    {
        $sent = $request->validate(['notes' => ['present', 'nullable', 'string', 'max:10000'], 'over' => ['present', 'nullable', 'string', 'max:10000']]);
        $seat = $game->seats()->where('user_id', $request->user()->id)->firstOrFail();
        // Only over the notes that the writer had in front of them. Otherwise two devices would wipe out each other's.
        $taken = $game->seats()->whereKey($seat->id)->whereRaw("coalesce(notes, '') = ?", [(string) $sent['over']])->update(['notes' => $sent['notes']]);
        if (! $taken && (string) $seat->notes !== (string) $sent['notes']) {
            throw ValidationException::withMessages(['over' => 'Your notes were changed on another device.']);
        }

        return back();
    }

    /** The same page as the game, with messages beside the map in place of orders. */
    public function messages(Request $request, Game $game, ?Conversation $conversation = null): Response
    {
        $seat = $game->seats()->where('user_id', $request->user()->id)->firstOrFail();
        abort_if($game->status === GameStatus::Lobby, 404);
        abort_if($conversation && ! $this->messenger->list($seat)->contains('id', $conversation->token), 404);

        return $this->page($request, $game, null, [
            'chatting' => true,
            'thread' => $conversation ? $this->messenger->messages($seat, $conversation, min(5000, max(100, $request->integer('show')))) : null,
        ]);
    }

    private function page(Request $request, Game $game, ?int $number, array $chat = ['chatting' => false, 'thread' => null]): Response
    {
        abort_unless($game->visibleTo($request->user()), 404);
        $game->load(['seats' => fn ($q) => $q->orderBy('id'), 'seats.user']);
        $phase = $game->phases()->when($number, fn ($q) => $q->where('number', $number))->latest('number')->first();
        abort_if($number !== null && ! $phase, 404);
        $next = $phase?->resolved_at ? $game->phases()->where('number', $phase->number + 1)->first() : null;
        $latest = $next || $number ? $game->phases()->latest('number')->first() : $phase;
        $user = $request->user();
        $seat = $game->seats->firstWhere('user_id', $user->id);

        return Inertia::render('Game', [
            'game' => [
                'id' => $game->id,
                'name' => $game->name,
                'status' => $game->status,
                'orderHours' => $game->order_hours,
                'adjustHours' => $game->adjust_hours,
                'winner' => $game->winner,
                'sharers' => $game->sharers,
                'anonymous' => $game->anonymous,
                'reliable' => $game->reliable,
                'grace' => $game->grace,
                'reveal' => $game->reveal,
                'weekendsOff' => $game->weekends_off,
                'timeZone' => $game->time_zone,
                'rated' => $game->is_public,
                'press' => $game->status === GameStatus::Active || $game->status === GameStatus::Lobby ? $game->press : 'all',
                'lastYear' => $game->knownLastYear(),
                'computers' => $game->computers,
                'practice' => $game->status !== GameStatus::Lobby && $game->seats->whereNotNull('user_id')->count() === 1,
                'isHost' => $game->host_id === $user->id,
                'rematch' => $seat && $game->rematch_id ? Game::withCount('seats')->find($game->rematch_id)?->only('id', 'status', 'seats_count') : null,
                'inviteUrl' => $seat ? route('games.invite', $game->invite_code) : null,
            ],
            'seats' => $game->seats->map(fn (Seat $s) => [
                'id' => $s->id,
                'power' => $s->power,
                'player' => $game->hidesNames() && $s->user_id && $s->id !== $seat?->id ? null : $s->playerName(),
                'computer' => $s->isComputer(),
                'mine' => $s->id === $seat?->id,
                'open' => $s->flagged_at !== null,
                'rating' => $s->user && (! $game->hidesNames() || $s->id === $seat?->id) && $s->user->rated_games ? $s->user->rating : null,
                'ratingChange' => $s->rating_change,
                'alive' => $latest?->fields((string) $s->power) ?? true,
            ]),
            'outlook' => $seat && $latest ? $this->endings->outlook($game, $seat, $latest) : null,
            'phase' => $phase ? [
                'id' => $phase->id,
                'number' => $phase->number,
                'label' => $phase->label(),
                'state' => $phase->state,
                'results' => $phase->results,
                'after' => $phase->results !== null && $next ? Arr::only($next->state, ['units', 'dislodged', 'centers']) : null,
                'waiting' => $phase->resolved_at ? 0 : $this->deciding->awaited($game, $phase->state)
                    ->whereNotIn('id', $phase->submissions()->where('ready', true)->pluck('seat_id'))->count(),
                'deadline' => $phase->deadline_at->toIso8601String(),
                'extraDays' => $phase->extra_days,
                'lostMinutes' => $phase->lost_minutes,
                'waitedFor' => $phase->waited_for ?? [],
                'open' => $phase->resolved_at === null,
            ] : null,
            'history' => fn () => $game->phases()->orderBy('number')->selectRaw("number, json_build_object('season', state->'season', 'year', state->'year', 'phase', state->'phase') as state")
                ->get()->map(fn (Phase $p) => ['number' => $p->number, 'label' => $p->label()]),
            'years' => fn () => $this->years($game),
            'newcomer' => $seat && $user->seats()->count() <= 3,
            'unseen' => $seat && $phase ? $this->unseen($seat) : [],
            'mine' => $seat && $phase && $phase->resolved_at === null ? $this->mine($phase, $seat) : null,
            'chats' => $seat && $phase ? $this->messenger->list($seat) : null,
            'notes' => $seat && $phase ? (string) $seat->notes : null,
            'canWrite' => $seat && $phase && $this->messenger->canWrite($seat),
            'intercepts' => $seat && $phase ? $this->messenger->intercepts($seat) : null,
            ...$chat,
        ]);
    }

    /** How many centers each power held at the start, and after every year since. */
    private function years(Game $game): Collection
    {
        $starts = $game->phases()->whereRaw("state->>'season' = 'spring' and state->>'phase' = 'orders'")->orderBy('number')->get();
        $last = $game->phases()->latest('number')->first();
        // Ownership changes before the builds, so the year counts as soon as they begin.
        if (in_array($last?->state['phase'], ['finished', 'builds'], true)) {
            $starts->push($last);
        }

        return $starts->map(fn (Phase $p, int $i) => [
            'year' => $i ? $p->state['year'] - (int) ($p->state['phase'] === 'orders') : null,
            'centers' => (object) array_count_values($p->state['centers']),
        ]);
    }

    /** Tries orders for any unit on the board as it stands. Nothing is saved, and it knows nobody's real orders. */
    public function try(Request $request, Game $game, Resolver $resolver, ComputerPlayer $computer): JsonResponse
    {
        abort_unless($game->visibleTo($request->user()), 404);
        $phase = $game->openPhase;
        abort_unless($phase && $phase->state['phase'] === 'orders', 404);
        $data = $request->validate(['orders' => ['present', 'array'], 'from' => ['nullable', 'string', 'max:40000']]);
        $orders = $this->games->checkOrders($data['orders'], 'orders', false);
        $state = $phase->state;
        if ($data['from'] ?? null) {
            // A later turn of the same idea. The board was sealed here, so nobody can send one of their own making.
            $state = rescue(fn () => Crypt::decrypt($data['from']), report: false);
            abort_unless(is_array($state), 422);
        }
        $owners = array_column($state['units'], 'power', 'at');
        $orders = array_filter(array_map(fn (array $o) => ['power' => $owners[$o['at']] ?? null] + $o, $orders), fn (array $o) => $o['power']);
        $output = $resolver->resolve($state, array_values($orders));
        $next = $output['state'];
        $filled = [];
        while (in_array($next['phase'], ['retreats', 'builds'], true)) {
            // Filled in by the computer, because ideas are about orders.
            $orders = collect($resolver->map()['powers'])->keys()->flatMap(fn (string $power) => $computer->orders($next, $power));
            $step = $resolver->resolve($next, $orders->all());
            $next = $step['state'];
            $filled = [...$filled, ...$step['results']];
        }

        return response()->json([
            'results' => $output['results'],
            'after' => Arr::only($output['state'], ['units', 'dislodged', 'centers']),
            'next' => $next['phase'] === 'orders' ? ['state' => $next, 'from' => Crypt::encrypt($next), 'filled' => $filled] : null,
        ]);
    }

    public function practice(Request $request): RedirectResponse
    {
        return redirect()->route('games.show', $this->lobby->practice($request->user()));
    }

    public function fill(Request $request, Game $game): RedirectResponse
    {
        $this->lobby->fill($request->user(), $game);

        return back();
    }

    public function leave(Request $request, Game $game): RedirectResponse
    {
        $this->lobby->leave($request->user(), $game);

        return redirect('/')->with('status', 'You have left the game.');
    }

    public function resign(Request $request, Game $game): RedirectResponse
    {
        $this->games->resign($request->user(), $game);

        return back();
    }

    public function rematch(Request $request, Game $game): RedirectResponse
    {
        return redirect()->route('games.show', $this->lobby->rematch($request->user(), $game));
    }

    /** The only place that reads orders and votes for display, and only this player's own. */
    private function mine(Phase $phase, Seat $seat): array
    {
        $saved = $phase->submissions()->where('seat_id', $seat->id)->first();

        return [
            'power' => $seat->power,
            'decides' => $this->deciding->deciders($phase->state)->contains($seat->power),
            'orders' => $saved?->orders,
            'ready' => (bool) $saved?->ready,
            'version' => $saved?->version() ?? '',
            'canVote' => $this->deciding->canVote($phase, $seat),
            'voted' => $phase->drawVotes()->where('seat_id', $seat->id)->exists(),
            'drawProposed' => $phase->drawVotes()->exists(),
            'time' => ['mine' => $phase->timeVotes()->where('seat_id', $seat->id)->exists(), 'more' => $phase->extra_days < Deadlines::MOST_EXTRA_DAYS] + $this->deadlines->timeVotes($phase->game, $phase),
        ];
    }

    public function join(Request $request, Game $game): RedirectResponse
    {
        abort_unless($game->visibleTo($request->user()), 404);
        // Seeing a private game means having opened its invite link, or already being in it.
        $this->lobby->join($request->user(), $game, $game->invite_code);

        return back();
    }

    public function saveOrders(Request $request, Phase $phase): RedirectResponse
    {
        $data = $request->validate(['orders' => ['present', 'array'], 'ready' => ['required', 'boolean'], 'over' => ['sometimes', 'nullable', 'string']]);
        // Laravel turns an empty text into null, and here it says that the page saw no orders.
        $this->games->saveOrders($request->user(), $phase, $data['orders'], $data['ready'], $request->has('over') ? (string) $data['over'] : null);

        return back();
    }

    public function voteDraw(Request $request, Phase $phase): RedirectResponse
    {
        $this->games->voteDraw($request->user(), $phase, $request->validate(['agree' => ['required', 'boolean']])['agree']);

        return back();
    }

    public function voteTime(Request $request, Phase $phase): RedirectResponse
    {
        $this->deadlines->voteTime($request->user(), $phase, $request->validate(['agree' => ['required', 'boolean']])['agree']);

        return back();
    }

    public function takeSeat(Request $request, Seat $seat): RedirectResponse
    {
        abort_unless($seat->game->visibleTo($request->user()), 404);
        $this->lobby->takeSeat($request->user(), $seat);

        return back();
    }
}
