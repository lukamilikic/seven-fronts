<?php

namespace App\Http\Controllers;

use App\Jobs\SendAlert;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    /** Our server posts to the address a browser gives us, so only the browsers' own push services are accepted. */
    private const PUSH_SERVICES = '~^https://(fcm\.googleapis\.com|([a-z0-9-]+\.)+push\.services\.mozilla\.com|([a-z0-9-]+\.)+notify\.windows\.com|([a-z0-9-]+\.)+push\.apple\.com)/~';

    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Settings', [
            'alerts' => array_values(array_diff(SendAlert::CHOICES, $user->muted_alerts)),
            'emailAlerts' => $user->email_alerts,
            'quietFrom' => $user->quiet_from,
            'quietTo' => $user->quiet_to,
            'email' => $user->email,
            'pushKey' => config('webpush.vapid.public_key'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'alerts' => ['present', 'array'],
            'alerts.*' => [Rule::in(SendAlert::CHOICES)],
            'email_alerts' => ['required', 'boolean'],
            'quiet_from' => ['nullable', 'required_with:quiet_to', 'date_format:H:i'],
            'quiet_to' => ['nullable', 'required_with:quiet_from', 'date_format:H:i', 'different:quiet_from'],
            'timezone' => ['required', 'string'], // sent by the browser, not chosen
        ], ['quiet_to.different' => 'Quiet hours need to end at a different time than they start.']);
        $data['muted_alerts'] = array_values(array_diff(SendAlert::CHOICES, $data['alerts']));
        $data['timezone'] = User::zone($data['timezone']);
        unset($data['alerts']);
        $request->user()->update($data);

        return back()->with('status', 'Settings saved.');
    }

    public function addDevice(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1024', 'regex:'.self::PUSH_SERVICES],
            'keys.p256dh' => ['required', 'string', 'regex:/^[\w-]{87}=?$/'],
            'keys.auth' => ['required', 'string', 'regex:/^[\w-]{22}(==)?$/'],
        ], ['endpoint.regex' => "This browser's push service is not supported."]);
        $request->user()->updatePushSubscription($data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth']);

        return back();
    }

    public function removeDevice(Request $request): RedirectResponse
    {
        $request->user()->deletePushSubscription($request->validate(['endpoint' => ['required', 'string']])['endpoint']);

        return back();
    }
}
