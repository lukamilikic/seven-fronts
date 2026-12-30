// Keeps a page true to the server: over the socket while it works, and by asking again when it does not.
import { router } from '@inertiajs/vue3';
import type Pusher from 'pusher-js';
import { onMounted, onUnmounted } from 'vue';
import { echo } from './echo.ts';

const STALE = 30_000;
const SLOW = 60_000;

/** `overdue` says that something should have changed by now, whatever the socket claims. `watched` names what the player is waiting for on this page, to be asked for now and then even if the socket seems fine. */
export function useLive(overdue: () => boolean, watched: () => string[] = () => []) {
    let fresh = Date.now();
    let lost = false;
    let clock: ReturnType<typeof setInterval>;
    const reload = () => { fresh = Date.now(); router.reload(); };
    const socket = () => (echo().connector as unknown as { pusher: Pusher }).pusher.connection;
    const changed = ({ current }: { current: string }) => {
        if (current === 'connected' && lost) reload(); // whatever was sent in between is gone
        lost = current !== 'connected';
    };
    const seen = () => { if (document.visibilityState === 'visible' && Date.now() - fresh > STALE) reload(); };
    const stopListening = router.on('success', () => { fresh = Date.now(); });
    onMounted(() => {
        socket().bind('state_change', changed);
        document.addEventListener('visibilitychange', seen);
        window.addEventListener('online', reload);
        clock = setInterval(() => {
            const late = overdue();
            if (document.visibilityState === 'visible' && (late || socket().state !== 'connected') && Date.now() - fresh > (late ? STALE / 2 : SLOW)) reload();
            else if (document.visibilityState === 'visible' && watched().length && Date.now() - fresh > SLOW) router.reload({ only: watched(), showProgress: false });
        }, 5000);
    });
    onUnmounted(() => {
        stopListening();
        socket().unbind('state_change', changed);
        document.removeEventListener('visibilitychange', seen);
        window.removeEventListener('online', reload);
        clearInterval(clock);
    });
}
