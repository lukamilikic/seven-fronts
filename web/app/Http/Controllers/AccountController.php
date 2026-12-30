<?php

namespace App\Http\Controllers;

use App\Notifications\AddressChanged;
use App\Services\Lobby;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** What a signed-in player can do with the account itself. All of it asks for the password again. */
class AccountController extends Controller
{
    private const TEXTS = AuthController::TEXTS + ['current_password.current_password' => 'This is not your password.', 'email.unique' => 'This address has an account already.'];

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'password' => ['required', 'string', Password::min(8)]], self::TEXTS);
        $user = $request->user();
        $user->changePassword($data['password'], $request->session()->getId());
        Auth::login($user, remember: true);

        return back()->with('status', 'Password changed. Other devices are signed out.');
    }

    public function email(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'email' => ['required', 'email', 'max:255', 'unique:users']], self::TEXTS);
        $user = $request->user();
        $old = $user->email;
        $user->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
        // Whoever reads the old address hears of it, in case it was not the owner who changed it.
        rescue(fn () => Notification::route('mail', $old)->notify(new AddressChanged($user->name)));
        rescue(fn () => $user->sendEmailVerificationNotification());

        return back()->with('status', 'Address changed. Confirm it with the link we sent there.');
    }

    /** Turns the account into a nameless one, so that games other people played in stay whole. */
    public function destroy(Request $request, Lobby $lobby): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']], self::TEXTS);
        $user = $request->user();
        DB::transaction(function () use ($user, $lobby) {
            $lobby->leaveAll($user);
            $user->seats()->update(['notes' => null]);
            $user->pushSubscriptions()->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceFill([
                'name' => "Former player #$user->id", // nobody can sign up with a # in the name
                'email' => "former-$user->id@invalid", 'email_verified_at' => null, 'email_alerts' => false,
                'password' => Str::random(60), 'remember_token' => null, 'address_hash' => null, 'rating' => 1000, 'rated_games' => 0,
                'deleted_at' => now(), 'timezone' => 'UTC', 'quiet_from' => null, 'quiet_to' => null,
            ])->save();
        });
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('status', 'Your account is deleted.');
    }
}
