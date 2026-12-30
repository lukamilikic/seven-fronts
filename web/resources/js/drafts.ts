// Keeping the player's orders safe: a draft saves itself, survives a closed tab, and is never replaced behind the player's back.
import { computed, nextTick, onScopeDispose, ref, watch, type Ref } from 'vue';
import { describe, isComplete, provinces, type Order, type State } from './board.ts';

export interface Mine { power: string; decides: boolean; orders: Order[] | null; ready: boolean; version: string }
export interface Turn { id: number; open: boolean; waiting: number; state: State }
/** `saved` gets what the server has now, or null if the page has moved on. */
export interface Answer { saved: (now: Mine | null) => void; refused: (why: string) => void; offline: (busy?: boolean) => void; done: () => void }
/** What the page brings along. `send` puts the orders on the server, quietly for a draft that saves itself. */
export interface Desk {
    turn: () => Turn | null;
    mine: () => Mine | null;
    practice: boolean;
    orders: Ref<Order[]>;
    /** Starts again from what the server has. */
    redraft: () => void;
    send: (phase: number, body: { orders: Order[]; ready: boolean; over: string }, quiet: boolean, answer: Answer) => void;
    /** Orders were saved because the player asked for it. */
    saved: (sealed: boolean) => void;
}

const PAUSE = 900;
/** After a failure that was not about the orders. */
const AGAIN = 15_000;

/** The server gives the same orders back with their parts in another sequence. */
const plain = (orders: Order[]) => JSON.stringify(orders.map((o) => Object.entries(o).filter(([, v]) => v != null && v !== false).sort(([a], [b]) => a.localeCompare(b))).sort());

export function useDrafts({ turn, mine, practice, orders, redraft, send, saved }: Desk) {
    /** What the server has. */
    const savedAs = ref('');
    /** The version on the server that this window has seen and builds on. */
    const base = ref('');
    /** What the player started from in this window. */
    let untouched = '';
    /** The orders behind `base`, or nothing while two drafts are waiting for the player's word. */
    let agreed = '';
    /** The request never arrived, so the page has to say so itself. */
    const lost = ref('');
    const written = () => JSON.stringify(orders.value);
    /** The player is waiting for an answer, or a draft is on its way by itself. */
    const busy = ref(false);
    const saving = ref(false);
    const savedAt = ref('');
    /** What can be saved right now. A unit whose order is not finished yet keeps the one that was saved last, if any. */
    const finished = () => {
        const before = new Map((JSON.parse(savedAs.value || '[]') as Order[]).map((o) => [o.at, o]));
        return JSON.stringify(orders.value.flatMap((o) => (isComplete(o) ? [o] : (before.get(o.at) ?? []))));
    };
    /** Nothing saved before, and nothing done here: looking at a turn is not the same as giving orders. */
    const pristine = () => savedAs.value === '' && written() === untouched;
    const dirty = computed(() => written() !== savedAs.value);

    // Unsaved orders are kept in this tab: an installed app may open a link, such as the rules, in place of the game.
    const key = () => `orders-${turn()?.id}-${mine()?.power}`;
    function reset() {
        redraft();
        untouched = written();
        savedAs.value = mine()?.orders ? untouched : '';
        base.value = mine()?.version ?? '';
        agreed = savedAs.value;
        const kept = mine()?.decides && !mine()!.ready ? sessionStorage.getItem(key()) : null;
        if (!kept) return;
        const draft = JSON.parse(kept) as { orders: Order[]; over: string };
        if (plain(draft.orders) === plain(mine()!.orders ?? [])) return;
        orders.value = draft.orders;
        if (draft.over === base.value) return;
        base.value = draft.over; // something else was saved since, so there are two drafts
        agreed = '';
    }
    // Only a new phase replaces the draft: a live update must not undo what the player is writing, or drop the unit they have picked.
    watch(() => `${turn()?.id} ${mine()?.power} ${mine()?.decides}`, reset, { immediate: true });
    /**
     * Orders saved in another window or on another device. A page left alone follows them, and so does one where they were sealed.
     * Otherwise the player has two drafts, and has to say which one counts.
     */
    watch([() => turn()?.id, () => mine()?.version, busy, saving], ([id], [before]) => {
        if (busy.value || saving.value || id !== before || !mine()?.decides || mine()!.version === base.value) return;
        // Nothing to choose between: this window's own save is coming back, or both windows say the same.
        const same = (text: string) => text !== '' && !!mine()!.orders && plain(mine()!.orders!) === plain(JSON.parse(text));
        if (same(written())) savedAs.value = agreed = written();
        if (same(agreed) && !(mine()!.ready && dirty.value)) base.value = mine()!.version;
        else if (mine()!.ready || written() === untouched) theirs();
    });
    const clash = computed(() => !busy.value && !saving.value && !!mine()?.decides && !mine()!.ready && mine()!.version !== base.value);
    function theirs() { sessionStorage.removeItem(key()); lost.value = ''; reset(); }
    function ours() { base.value = mine()!.version; agreed = JSON.stringify(mine()!.orders ?? []); save(false); }
    watch([orders, dirty, base], () => {
        if (!mine()?.decides) return;
        if (dirty.value && !pristine()) sessionStorage.setItem(key(), JSON.stringify({ orders: orders.value, over: base.value }));
        else sessionStorage.removeItem(key());
    });

    /** No complaint is no proof: a refusal can get lost when two requests cross. So the server's own copy has to be the same. */
    function arrived(sent: string, ready: boolean, now: Mine | null) {
        if (!now || (now.ready === ready && plain(now.orders ?? []) === plain(JSON.parse(sent)))) return true;
        lost.value = `${ready ? 'Not sealed' : 'Not saved'}. Try again.`;
        return false;
    }

    let timer: ReturnType<typeof setTimeout>;
    let gone = false;
    onScopeDispose(() => { gone = true; }, true);
    /** Pressed while a draft was still on its way. */
    let sealNext = false;
    /** The server said no to exactly these, so only a change is worth another try. */
    let refusedAs = '';
    /** Nothing in it that the server lacks, or that the player has decided. */
    const empty = (sent: string) => {
        if (sent === savedAs.value) return true;
        const untold = new Set((JSON.parse(untouched || '[]') as Order[]).map((o) => JSON.stringify(o)));
        return savedAs.value === '' && (JSON.parse(sent) as Order[]).every((o) => untold.has(JSON.stringify(o)));
    };
    /** A draft saves itself, so that nobody misses a turn for want of a button. One unfinished order does not hold up the others. */
    function autosave() {
        clearTimeout(timer);
        if (practice || !turn()?.open || !mine()?.decides || mine()!.ready || busy.value || saving.value || clash.value || !dirty.value || pristine()) return;
        const sent = finished();
        if (sent === refusedAs || empty(sent)) return;
        saving.value = true;
        let again = false;
        send(turn()!.id, { orders: JSON.parse(sent), ready: false, over: base.value }, true, {
            saved: (now) => { if (!arrived(sent, false, now)) return; lost.value = ''; savedAs.value = untouched = agreed = sent; refusedAs = ''; savedAt.value = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); },
            refused: (why) => { refusedAs = sent; lost.value = why; },
            offline: (busy) => { again = true; lost.value = busy ? 'Not saved. The server is busy, trying again soon.' : 'Not saved. Check your connection.'; },
            done: () => {
                saving.value = false;
                if (again && !gone) timer = setTimeout(autosave, AGAIN);
                // Only after the page has the version that this save became.
                void nextTick(() => { if (sealNext) { sealNext = false; save(true); } else if (!lost.value) later(); });
            },
        });
    }
    const later = () => { clearTimeout(timer); timer = setTimeout(autosave, PAUSE); };
    watch(orders, later);

    /** Everyone else has sealed, so this seal opens the turn and cannot be broken any more. */
    const lastToSeal = computed(() => !practice && !!mine()?.decides && !mine()!.ready && turn()!.waiting === 1);
    /** Asked once before a turn is opened with nothing but holding units. */
    const asked = ref(false);
    let askedAt = 0;
    watch([orders, () => turn()?.id], () => { asked.value = false; });
    function save(ready: boolean) {
        if (clash.value || !orders.value.every(isComplete)) return;
        clearTimeout(timer);
        if (saving.value) { sealNext ||= ready; return; }
        if (ready && lastToSeal.value && !asked.value && turn()!.state.phase === 'orders' && orders.value.every((o) => o.action === 'hold')) { asked.value = true; askedAt = Date.now(); return; }
        if (ready && asked.value && Date.now() - askedAt < 700) return; // the second half of a double tap is no answer
        const sent = written();
        busy.value = true;
        lost.value = '';
        send(turn()!.id, { orders: JSON.parse(sent), ready, over: base.value }, false, {
            saved: (now) => { if (!arrived(sent, ready, now)) return; savedAs.value = untouched = agreed = sent; saved(ready); },
            refused: () => {}, // the page shows the reason
            offline: (busy) => { lost.value = `${ready ? 'Not sealed' : 'Not saved'}. ${busy ? 'The server is busy. Try again in a moment.' : 'Check your connection and try again.'}`; },
            done: () => { busy.value = false; },
        });
    }

    /** Where the player's work stands, always in sight. */
    const kept = computed(() => {
        if (practice || !mine()?.decides || mine()!.ready) return '';
        if (saving.value) return 'Saving…';
        if (clash.value) return 'Two drafts';
        if (pristine()) return turn()!.state.phase === 'builds' ? '' : 'Nothing saved yet. Give an order, or seal.';
        const open = orders.value.filter((o) => !isComplete(o));
        // The reason is on the page already, right above.
        if (open.length && lost.value) return '';
        if (open.length && savedAs.value && finished() === savedAs.value) {
            if (open.length > 1) return `Saved, except ${open.length} units. What they had before still counts.`;
            const before = (JSON.parse(savedAs.value) as Order[]).find((o) => o.at === open[0].at);
            return `Saved. Until you finish it, ${provinces[open[0].at].name} counts as: ${before ? describe(before) : turn()!.state.phase === 'retreats' ? 'disband' : 'hold'}.`;
        }
        return dirty.value ? 'Not saved yet' : savedAt.value ? `Draft saved, ${savedAt.value}` : 'Draft saved';
    });

    return { lost, busy, dirty, clash, theirs, ours, autosave, save, lastToSeal, asked, kept };
}
