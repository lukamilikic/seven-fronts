// Trying things out: orders for any unit on the board, turn after turn, with nothing saved and nobody told.
import { useHttp } from '@inertiajs/vue3';
import { computed, nextTick, ref, useTemplateRef, watch, type Ref } from 'vue';
import { describe, isComplete, provinces, type Order, type Report, type State } from './board.ts';
import { useDrafting } from './drafting.ts';
import type { After } from './explain.ts';

interface Tried { results: Report[]; after: After; next: { state: State; from: string; filled: Report[] } | null }
/** One turn of an idea, as it was tried. */
interface Step { ahead: Tried['next']; orders: Order[]; held: string[]; tried: Tried | null }

export const named = ({ season, year }: State) => `${season[0].toUpperCase()}${season.slice(1)} ${year}`;

/** `orders` are the player's real drafts. The page that uses this has the refs "labTitle" and "labLink". */
export function useIdeas(gameId: number, phase: () => { id: number; state: State; open: boolean } | null, own: () => boolean, orders: Ref<Order[]>, pad: Readonly<Ref<HTMLElement | null>>) {
    const trying = ref(false);
    const tried = ref<Tried | null>(null);
    /** A later turn, once the player follows an idea further. */
    const ahead = ref<Tried['next']>(null);
    const board = computed(() => ahead.value?.state ?? phase()!.state);
    const lab = useDrafting(() => (phase()?.open && phase()!.state.phase === 'orders' ? { state: board.value, power: '*', saved: null, open: trying.value && !tried.value } : null));
    const attempt = useHttp<{ orders: Order[]; from: string | null }, Tried>({ orders: [], from: null });
    const labError = ref('');
    let begun = false;
    const past = ref<Step[]>([]);
    /** Turns the player stepped back from. They still fit for as long as the turn before them comes out the same. */
    const later = ref<Step[]>([]);
    /** Units that hold because the idea says so, such as a neighbor who should stay put. The others hold because nobody mentioned them. */
    const held = computed(() => lab.orders.value.filter((o) => o.action === 'hold' && (lab.held.value.includes(o.at) || lab.selected.value === o.at)).map((o) => o.at));
    function hold(at: string, on: boolean) {
        lab.held.value = [...lab.held.value.filter((id) => id !== at), ...(on ? [at] : [])];
        if (!on) lab.selected.value = null;
    }
    const mentioned = (orders: Order[], holding: string[]) => orders.filter((o) => o.action !== 'hold' || holding.includes(o.at));
    const present = (): Step => ({ ahead: ahead.value, orders: lab.orders.value, held: held.value, tried: tried.value });
    function put(step: Step) {
        ahead.value = step.ahead;
        tried.value = step.tried;
        lab.reset();
        lab.orders.value = step.orders;
        lab.held.value = step.held;
    }
    /** The orders of the turn that is really open. Only those can be used, or sent to someone. */
    const firstIdea = computed(() => past.value[0]?.orders ?? lab.orders.value);
    const plan = computed(() => mentioned(firstIdea.value, past.value[0]?.held ?? held.value).filter(isComplete));
    const usable = computed(() => own() && plan.value.some((o) => orders.value.some((mine) => mine.at === o.at)));

    /** Whose plan it is, when it came with a message. */
    const author = ref('');
    /** What came with it, such as a condition. */
    const remark = ref('');
    const labTitle = useTemplateRef<HTMLElement>('labTitle');
    const labLink = useTemplateRef<HTMLElement>('labLink');
    /** The button that was pressed is gone, so the keyboard goes on from the title, or from the way in. */
    const land = async () => { await nextTick(); (trying.value ? labTitle : labLink).value?.focus({ preventScroll: true }); pad.value?.scrollTo(0, trying.value ? 0 : pad.value.scrollTop); };
    /** Ideas stay until the phase is over. They start from what the player has in mind already. */
    function openLab(on: boolean) {
        trying.value = on;
        labError.value = '';
        if (on && !begun) restart();
        void land();
    }
    function restart(from: Order[] = orders.value) {
        begun = true;
        author.value = remark.value = '';
        ahead.value = tried.value = null;
        past.value = [];
        later.value = [];
        lab.reset();
        lab.orders.value = lab.orders.value.map((o) => from.find((mine) => mine.at === o.at) ?? o);
    }
    /** Lays out a plan that came with a message. */
    function study(sent: Order[], by: string, words: string) {
        restart(sent.map(({ at, action, from, to, convoy }) => ({ at, action, from, to: action === 'support' ? (to ?? null) : to, convoy })));
        lab.held.value = sent.filter((o) => o.action === 'hold').map((o) => o.at);
        author.value = by;
        remark.value = words;
        openLab(true);
    }
    function goAhead() {
        past.value.push(present());
        const known = later.value.pop();
        const next = tried.value!.next;
        if (known && JSON.stringify(known.ahead?.state) === JSON.stringify(next?.state)) put(known);
        else {
            later.value = [];
            ahead.value = next;
            tried.value = null;
            lab.reset();
        }
        void land();
    }
    function goBack() {
        later.value.push(present());
        put(past.value.pop()!);
        void land();
    }
    function change() { tried.value = null; void land(); }
    /** Only the first turn can become real orders, and only the player's own units. */
    function adopt() {
        const before = orders.value;
        orders.value = before.map((o) => firstIdea.value.find((idea) => idea.at === o.at) ?? o);
        const lines = orders.value.map((o, i) => ({ now: describe(o), was: describe(before[i]), at: o.at })).filter((l) => l.now !== l.was).map((l) => `${provinces[l.at].name}: ${l.now}, before: ${l.was}`);
        swap.value = { lines, before, after: JSON.stringify(orders.value) };
        openLab(false);
    }
    const swap = ref<{ lines: string[]; before: Order[]; after: string } | null>(null);
    /** What the idea changed in the real orders, until the player writes on. */
    const adopted = computed(() => (swap.value && JSON.stringify(orders.value) === swap.value.after ? swap.value.lines : null));
    function undo() { orders.value = swap.value!.before; swap.value = null; }
    async function experiment() {
        lab.held.value = held.value;
        attempt.orders = mentioned(lab.orders.value, held.value);
        attempt.from = ahead.value?.from ?? null;
        labError.value = '';
        try { tried.value = await attempt.post(`/games/${gameId}/try`); } catch { labError.value = 'That did not work. Try again in a moment.'; }
        lab.selected.value = null;
        if (tried.value) void land();
    }
    /** The next step, for the map without the pad. */
    const labStep = computed(() => {
        if (tried.value) return { text: 'This is how it would go', label: tried.value.next ? `On to ${named(tried.value.next.state)}` : '', off: false, stay: true };
        const given = mentioned(lab.orders.value, held.value);
        return { text: `${given.length} ${given.length === 1 ? 'order' : 'orders'}`, label: 'See what would happen', off: attempt.processing || !given.length || !given.every(isComplete), stay: true };
    });
    /** Where to look first: at the units a plan is about. */
    const labFocus = computed(() => (author.value && !ahead.value ? [...new Set(plan.value.flatMap((o) => [o.at, o.to ?? o.at]))] : null));
    const labFrame = computed(() => (tried.value ? [...new Set(tried.value.results.filter((r) => r.order.action !== 'hold').flatMap((r) => [r.order.at, r.order.to ?? r.order.at]))].filter((id) => provinces[id]) : []));
    watch(() => phase()?.id, () => { begun = false; ahead.value = tried.value = null; past.value = []; later.value = []; trying.value = false; });

    return { held, hold, author, remark, trying, tried, ahead, board, lab, attempt, labError, past, plan, usable, openLab, restart, study, goAhead, goBack, change, adopt, adopted, undo, experiment, labStep, labFrame, labFocus };
}
