<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use App\Models\Game;
use App\Models\Seat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackController extends Controller
{
    public function index(Request $request): Response
    {
        if (! $request->user()->isOwner()) {
            return Inertia::render('Feedback', ['rows' => null, 'more' => false]);
        }
        $show = min(2000, max(50, $request->integer('show')));
        $feedback = Feedback::with('user', 'game.seats.user')->latest('id')->limit($show + 1)->get();

        return Inertia::render('Feedback', [
            'rows' => $feedback->take($show)->map(fn (Feedback $f) => [
                'id' => $f->id, 'player' => $f->user?->name, 'body' => $f->body, 'at' => $f->created_at->toIso8601String(),
                'game' => $f->game ? ['id' => $f->game_id, 'name' => $f->game->name, 'sharing' => $this->sharing($f->game)] : null,
            ]),
            'more' => $feedback->count() > $show,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'game_id' => ['sometimes', 'integer']]);
        // Only someone who sits in a game can report it.
        abort_if(isset($data['game_id']) && ! Seat::where('game_id', $data['game_id'])->where('user_id', $request->user()->id ?? 0)->exists(), 404);
        Feedback::create($data + ['user_id' => $request->user()?->id]);

        return back();
    }

    /** Players who last signed in from the same address. A household looks the same as one person with two accounts. */
    private function sharing(Game $game): array
    {
        return $game->seats->filter(fn (Seat $s) => $s->user?->address_hash !== null)->groupBy(fn (Seat $s) => $s->user->address_hash)
            ->filter(fn ($seats) => $seats->count() > 1)->map(fn ($seats) => $seats->pluck('user.name'))->values()->all();
    }
}
