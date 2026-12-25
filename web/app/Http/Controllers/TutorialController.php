<?php

namespace App\Http\Controllers;

use App\Services\Tutorial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** New players land here after registering. Steps open one by one; the session remembers how far this player got. */
class TutorialController extends Controller
{
    public function __construct(private Tutorial $tutorial) {}

    public function show(Request $request, ?int $step = null): Response|RedirectResponse
    {
        $step ??= $this->reached($request);
        abort_unless($step >= 1 && $step <= Tutorial::count(), 404);
        if (! $this->mayPlay($request, $step)) {
            return redirect('/tutorial');
        }

        return Inertia::render('Tutorial', [
            'power' => Tutorial::POWER,
            'step' => $this->tutorial->step($step),
            'attempt' => $request->session()->get('attempt'),
        ]);
    }

    public function play(Request $request, int $step): RedirectResponse
    {
        abort_unless($step >= 1 && $step <= Tutorial::count(), 404);
        abort_unless($this->mayPlay($request, $step), 403);
        $attempt = $this->tutorial->play($step, $request->validate(['orders' => ['present', 'array']])['orders']);

        if ($attempt['passed'] && $step === Tutorial::count()) {
            $request->user()->forceFill(['tutorial_passed' => true])->save();
            $request->session()->forget('tutorial');
        } elseif ($attempt['passed']) {
            $request->session()->put('tutorial', max($this->reached($request), $step + 1));
        }

        return redirect("/tutorial/$step")->with('attempt', $attempt);
    }

    /** On to the invite link that brought the player here, or else to the lobby. */
    public function leave(Request $request): RedirectResponse
    {
        $next = (string) $request->session()->pull('url.intended', '/');

        return redirect(str_contains($next, '/tutorial') ? '/' : $next);
    }

    private function reached(Request $request): int
    {
        return $request->session()->get('tutorial', 1);
    }

    private function mayPlay(Request $request, int $step): bool
    {
        return $request->user()->tutorial_passed || $step <= $this->reached($request);
    }
}
