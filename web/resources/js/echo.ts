import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global { interface Window { Pusher: typeof Pusher } }
window.Pusher = Pusher;

const env = import.meta.env;
const connect = () => new Echo({
    broadcaster: 'reverb',
    key: env.VITE_REVERB_APP_KEY,
    wsHost: env.VITE_REVERB_HOST,
    wsPort: Number(env.VITE_REVERB_PORT),
    wssPort: Number(env.VITE_REVERB_PORT),
    forceTLS: env.VITE_REVERB_SCHEME === 'https',
    enabledTransports: ['ws', 'wss'],
});

let open: ReturnType<typeof connect> | undefined;
/** Connects the first time a page asks for it. */
export const echo = () => (open ??= connect());
