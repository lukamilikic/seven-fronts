import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global { interface Window { Pusher: typeof Pusher } }
window.Pusher = Pusher;

const env = import.meta.env;
// On a server the socket has the same address as the site. While developing it is on another port.
const secure = (env.VITE_REVERB_SCHEME ?? location.protocol.slice(0, -1)) === 'https';
const port = Number(env.VITE_REVERB_PORT || location.port || (secure ? 443 : 80));
const connect = () => new Echo({
    broadcaster: 'reverb',
    key: document.querySelector<HTMLMetaElement>('meta[name="live-key"]')!.content,
    wsHost: env.VITE_REVERB_HOST || location.hostname,
    wsPort: port,
    wssPort: port,
    forceTLS: secure,
    enabledTransports: ['ws', 'wss'],
});

let open: ReturnType<typeof connect> | undefined;
/** Connects the first time a page asks for it. */
export const echo = () => (open ??= connect());
