<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public const TEXTS = ['password.min' => 'Use at least 8 characters.', 'email.email' => 'This does not look like an email address.'];

    public function show(Request $request): Response
    {
        // Read by name: as arguments they arrive by position, and the token comes before the mode.
        return Inertia::render('Auth', ['mode' => $request->route('mode'), 'token' => $request->route('token'), 'email' => (string) $request->query('email')]);
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:30', 'regex:/^[\pL\pN][\pL\pN _.-]*$/u', function ($attribute, $value, $fail) {
                if (User::whereRaw('lower(name) = lower(?)', [$value])->exists()) {
                    $fail('That username is taken.');
                }
            }],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', PasswordRule::min(8)],
            'timezone' => ['nullable', 'string'],
        ], [
            'name.regex' => 'Use letters, numbers, spaces, dots, dashes and underscores, and start with a letter or number.',
            'email.unique' => 'This address has an account already. Sign in, or reset your password.',
        ] + self::TEXTS);
        $data['timezone'] = User::zone($data['timezone'] ?? null);
        Auth::login($user = User::create($data));
        $this->remember($request);
        $request->session()->regenerate();
        // A mail server that is down must not cost anyone the account. The lobby offers to send it again.
        rescue(fn () => $user->sendEmailVerificationNotification());

        return redirect('/tutorial'); // which leads on to an invite link, if one brought them here
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string'], 'password' => ['required', 'string']]);
        $data['email'] = Str::lower($data['email']);
        if (! Auth::attempt($data, remember: true)) {
            throw ValidationException::withMessages(['email' => 'That email and password do not match an account.']);
        }
        $this->remember($request);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    /** Lets the owner see that two players of a reported game share an address, without keeping the address. */
    private function remember(Request $request): void
    {
        $request->user()->forceFill(['address_hash' => hash_hmac('sha256', (string) $request->ip(), config('app.key'))])->save();
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect('/')->with('status', 'Your email address is confirmed.');
    }

    public function sendVerification(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return back()->with('status', 'A new link is on its way to your inbox. It may land in your spam folder.');
    }

    public function logout(Request $request): RedirectResponse
    {
        // This device must not keep showing the alerts of someone who signed out.
        $request->user()->deletePushSubscription((string) $request->input('endpoint'));
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink(['email' => Str::lower($data['email'])]);

        // The same answer either way, so nobody can test which addresses have accounts.
        return back()->with('status', 'If that address has an account, a reset link is on its way. It may land in your spam folder.');
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', PasswordRule::min(8)],
        ], self::TEXTS);
        $data['email'] = Str::lower($data['email']);
        $result = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });
        if ($result !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => 'This reset link is no longer valid. Ask for a new one.']);
        }

        return redirect('/login')->with('status', 'Password changed. Sign in with the new one.');
    }
}
