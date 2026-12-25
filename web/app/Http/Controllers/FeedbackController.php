<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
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
        $show = max(50, $request->integer('show'));
        $feedback = Feedback::with('user')->latest('id')->limit($show + 1)->get();

        return Inertia::render('Feedback', [
            'rows' => $feedback->take($show)->map(fn (Feedback $f) => [
                'id' => $f->id, 'player' => $f->user?->name, 'body' => $f->body, 'at' => $f->created_at->toIso8601String(),
            ]),
            'more' => $feedback->count() > $show,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Feedback::create($request->validate(['body' => ['required', 'string', 'max:2000']]) + ['user_id' => $request->user()?->id]);

        return back();
    }
}
