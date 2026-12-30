<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Game;
use App\Services\Messenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MessageController extends Controller
{
    private const BODY = ['required', 'string', 'max:2000'];

    /** A plan speaks for itself, so it needs no words. */
    private const WITH_PLAN = ['plan' => ['sometimes', 'nullable', 'array', 'max:12'], 'body' => ['required_without:plan', 'nullable', 'string', 'max:2000']];

    public function __construct(private Messenger $messenger) {}

    public function write(Request $request, Game $game): RedirectResponse
    {
        abort_unless($game->visibleTo($request->user()), 404);
        $data = $request->validate(['seats' => ['required', 'array', 'max:6'], 'seats.*' => ['integer']] + self::WITH_PLAN);
        $message = $this->messenger->write($request->user(), $game, $data['seats'], $data['body'] ?? '', $data['plan'] ?? null);

        return redirect()->route('games.messages', [$game, $message->conversation]);
    }

    public function reply(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->seat($request, $conversation);
        $this->messenger->reply($request->user(), $conversation, $request->validate(['body' => self::BODY])['body']);

        return back();
    }

    public function intercept(Request $request, Game $game): RedirectResponse
    {
        abort_unless($game->visibleTo($request->user()), 404);
        $found = $this->messenger->intercept($request->user(), $game, $request->validate(['seat' => ['required', 'integer']])['seat']);
        if (! $found) {
            // Not refused: the attempt itself is spent, and that has to be saved.
            throw ValidationException::withMessages(['game' => 'You found nothing. You keep your intercept, and can try again in the next phase.']);
        }

        return back();
    }

    public function read(Request $request, Conversation $conversation): RedirectResponse
    {
        $upTo = $request->validate(['up_to' => ['required', 'integer', 'min:0', 'max:1000000']])['up_to'];
        $this->messenger->markRead($this->seat($request, $conversation), $conversation, $upTo);

        return back();
    }

    public function mute(Request $request, Conversation $conversation): RedirectResponse
    {
        $muted = $request->validate(['muted' => ['required', 'boolean']])['muted'];
        $this->seat($request, $conversation)->memberships()->where('conversation_id', $conversation->id)->update(['muted' => $muted]);

        return back();
    }

    /** To anyone outside it, a conversation does not exist. */
    private function seat(Request $request, Conversation $conversation)
    {
        return $conversation->members()->whereRelation('seat', 'user_id', $request->user()->id)->firstOrFail()->seat;
    }
}
