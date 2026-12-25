<?php

namespace App\Http\Controllers;

use App\Services\Trust;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Open to everyone, signed in or not. */
class TrustController extends Controller
{
    public function __construct(private Trust $trust) {}

    public function show(Request $request): Response
    {
        $game = $this->game($request);

        return Inertia::render('Trust', [
            'rumor' => $game['rumor'],
            'rounds' => $game['rounds'],
            'board' => $this->trust->choices($game) ? $this->trust->board($game) : null,
            'liar' => $game['rounds'] ? $game['liar'] : null, // not before the visitor has chosen
        ]);
    }

    public function choose(Request $request): RedirectResponse
    {
        $data = $request->validate(['choice' => ['required', 'string']]);
        $game = $this->game($request);
        // A double click or a second tab can answer a round that is over.
        if (in_array($data['choice'], $this->trust->choices($game), true)) {
            $request->session()->put('trust', $this->trust->play($game, $data['choice']));
        }

        return redirect('/demo');
    }

    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget('trust');

        return redirect('/demo');
    }

    private function game(Request $request): array
    {
        return $request->session()->remember('trust', fn () => $this->trust->start());
    }
}
