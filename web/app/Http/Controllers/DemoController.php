<?php

namespace App\Http\Controllers;

use App\Services\Demo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Open to everyone, signed in or not. */
class DemoController extends Controller
{
    public function __construct(private Demo $demo) {}

    public function show(Request $request): Response
    {
        $state = $this->state($request);

        return Inertia::render('Demo', [
            'power' => Demo::POWER,
            'state' => $state,
            'turn' => $this->turn($state),
            'ended' => $this->demo->ended($state),
            'played' => $request->session()->get('played'), // the board and the orders that led here, shown once
        ]);
    }

    public function play(Request $request): RedirectResponse
    {
        $data = $request->validate(['orders' => ['present', 'array'], 'turn' => ['required', 'string']]);
        $state = $this->state($request);
        // The Back button or a second tab can send orders for a board that is gone.
        if ($data['turn'] !== $this->turn($state) || $this->demo->ended($state)) {
            return redirect('/demo/year');
        }
        $output = $this->demo->play($state, $data['orders']);
        $request->session()->put('demo', $output['state']);

        return redirect('/demo/year')->with('played', ['state' => $state, 'results' => $output['results'], 'after' => $output['after']]);
    }

    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget('demo');

        return redirect('/demo/year');
    }

    private function state(Request $request): array
    {
        return $request->session()->get('demo') ?? $this->demo->start();
    }

    private function turn(array $state): string
    {
        return "{$state['season']} {$state['year']} {$state['phase']}";
    }
}
