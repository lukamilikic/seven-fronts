// Writing orders on the map: used by the game, the demo and the tutorial.
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { actionsFor, builds, choose, isComplete, optionsFor, plays, provinces, targets, the, The, type Order, type State } from './board.ts';

export interface Turn { state: State; power: string; saved: Order[] | null; open: boolean }

/** `turn` is null while this player has nothing to decide. */
export function useDrafting(turn: () => Turn | null) {
    const orders = ref<Order[]>([]);
    const selected = ref<string | null>(null);
    /** Why the last pick on the map did nothing. */
    const notice = ref('');

    const leaving = () => { const now = turn(); return now?.state.phase === 'retreats' ? (now.state.dislodged ?? []).filter((d) => d.options.length && plays(now.power, d)) : []; };

    /** Starts from the saved orders. Units without one hold, or still have to pick a retreat. */
    function reset() {
        selected.value = null;
        notice.value = '';
        const now = turn();
        if (!now) { orders.value = []; return; }
        const { state, power } = now;
        const saved = new Map((now.saved ?? []).map((o) => [o.at, o.action === 'support' ? { ...o, to: o.to ?? null } : o]));
        if (state.phase === 'builds') { orders.value = [...saved.values()]; return; }
        const units = state.phase === 'retreats' ? leaving() : state.units;
        orders.value = units.filter((u) => plays(power, u)).map((u) => saved.get(u.at) ?? { at: u.at, action: state.phase === 'retreats' ? 'retreat' : 'hold' });
        held.value = [];
        if (now.open && state.phase === 'retreats') selected.value = orders.value.find((o) => !isComplete(o))?.at ?? null;
    }

    const phase = computed(() => { const now = turn(); return now?.open ? now.state.phase : null; });
    const plan = computed(() => (phase.value === 'builds' ? builds(turn()!.state, turn()!.power) : null));
    const draft = computed(() => orders.value.find((o) => o.at === selected.value));
    const options = computed(() => {
        const units = phase.value === 'orders' ? turn()!.state.units : [];
        const unit = units.find((u) => u.at === selected.value);
        return unit ? optionsFor(unit, units) : null;
    });
    const actions = computed(() => {
        const unit = turn()?.state.units.find((u) => u.at === selected.value);
        return unit && options.value && draft.value ? actionsFor(unit, options.value).map((a) => ({ ...a, on: draft.value!.action === a.id })) : [];
    });
    const highlighted = computed(() => {
        if (plan.value) return plan.value.owed > 0 ? plan.value.sites : turn()!.state.units.filter((u) => u.power === turn()!.power).map((u) => u.at);
        if (phase.value === 'retreats') return leaving().find((u) => u.at === selected.value)?.options ?? [];
        return draft.value && options.value ? targets(draft.value, options.value) : [];
    });

    /** Units the player has told to hold, which is an order like any other. */
    const held = ref<string[]>([]);
    watch(orders, (now, before) => {
        const changed = now.filter((o) => !before.includes(o));
        const told = changed.length === 1 && before.length === now.length ? changed[0].at : ''; // more at once means a whole new draft
        held.value = now.filter((o) => o.action === 'hold' && (o.at === told || held.value.includes(o.at))).map((o) => o.at);
    }, { flush: 'sync' });
    const replace = (next: Order) => { orders.value = orders.value.map((o) => (o.at === next.at ? next : o)); };
    function act(action: string) {
        if (!draft.value) return;
        notice.value = '';
        replace({ at: draft.value.at, action: action as Order['action'] });
        if (action === 'hold') selected.value = null;
    }
    function pick(id: string) {
        if (!phase.value) return;
        notice.value = '';
        const lit = highlighted.value.includes(id);
        if (plan.value) {
            if (lit) pickBuild(id);
            else notice.value = plan.value.owed > 0 ? `You cannot build in ${the(id)}.` : `You have no unit in ${the(id)}.`;
        } else if (draft.value && lit && id !== selected.value) {
            const next: Order = phase.value === 'retreats' ? { at: draft.value.at, action: 'retreat', to: id } : choose(draft.value, id, options.value!, orders.value);
            replace(next);
            if (isComplete(next)) selected.value = phase.value === 'retreats' ? (orders.value.find((o) => !isComplete(o))?.at ?? null) : null;
        } else if (id === selected.value) {
            selected.value = null;
        } else if (orders.value.some((o) => o.at === id)) {
            selected.value = id;
        } else if (draft.value) {
            // A slip of the finger should not cost the player their selection.
            notice.value = draft.value.action === 'support' ? `${The(draft.value.at)} cannot help there.` : draft.value.action === 'convoy' ? `${The(draft.value.at)} cannot carry an army there.` : `${The(draft.value.at)} cannot reach ${the(id)}.`;
        }
    }
    /** Units that still hold because nobody has told them anything else. */
    const idle = computed(() => (phase.value === 'orders' && turn()!.power !== '*' ? orders.value.filter((o) => (o.action === 'hold' ? !held.value.includes(o.at) : !isComplete(o))).map((o) => o.at) : []));
    let latest = '';
    watch(selected, (at) => { latest = at ?? latest; });
    /** The one after the last unit that was picked, round and round. */
    function next() {
        const list = orders.value.map((o) => o.at);
        const from = list.indexOf(selected.value ?? latest) + 1;
        selected.value = [...list.slice(from), ...list.slice(0, from)].find((at) => idle.value.includes(at)) ?? selected.value;
    }
    /** Each pick goes one further: nothing, an army, a fleet, nothing. */
    function pickBuild(id: string) {
        const { owed, most } = plan.value!;
        const now = orders.value.find((o) => o.at === id);
        const rest = orders.value.filter((o) => o.at !== id);
        const full = rest.length >= (owed > 0 ? most : -owed);
        if (!now && full) { notice.value = owed > 0 ? `You can build only ${most}. Pick one again to take it back.` : `You need to disband only ${-owed}. Pick one again to keep it.`; return; }
        if (owed < 0) orders.value = now ? rest : [...rest, { at: id, action: 'disband' }];
        else if (!now) orders.value = [...rest, { at: id, action: 'build', unit: 'army' }];
        else orders.value = now.unit === 'army' && provinces[id].type === 'coast' ? [...rest, { at: id, action: 'build', unit: 'fleet' }] : rest;
    }

    const hint = computed(() => {
        if (!phase.value) return '';
        if (plan.value) return plan.value.owed > 0 ? 'Pick a lit province to build there. Pick it again to change the unit.' : 'Pick the units to disband.';
        if (phase.value === 'retreats') return draft.value ? `Pick where the unit from ${the(draft.value.at)} goes.` : 'Pick a unit that was driven out.';
        if (!draft.value) return turn()!.power === '*' ? 'Pick any unit on the map, yours or not, and give it an order.' : 'Pick one of your units.';
        if (draft.value.action === 'support') return draft.value.from && !isComplete(draft.value) ? `Where is the unit in ${the(draft.value.from)} going? Pick it again if it stays put.` : 'Pick the unit to help. Your support adds 1 to its strength, and this unit stays where it is.';
        if (draft.value.action === 'convoy') return draft.value.from && !isComplete(draft.value) ? 'Now pick where the army lands.' : 'Pick the army to carry.';
        return `${The(draft.value.at)}: pick where to move, or another order.`;
    });
    watch(selected, () => { notice.value = ''; });

    /** After a key, the keyboard goes on in the row of that unit. Escape comes back out of a menu. */
    const focusRow = (part: string) => void nextTick(() => document.querySelector<HTMLElement>(`form[data-seal] .unit.on ${part}`)?.focus({ preventScroll: true }));
    /** When a letter last went to a menu, which may be the start of a word. */
    let typed = 0;
    const unfolded = (menu: Element) => CSS.supports('selector(:open)') && menu.matches(':open');
    /** H, M, S and C choose what the picked unit does, and N goes to the next one without an order. A text field, and a menu that still waits for a choice, keep their letters. */
    const escape = (e: KeyboardEvent) => {
        if (phase.value !== 'orders') return;
        const menu = (e.target as Element).closest?.('.unit select');
        const row = (e.target as Element).closest?.<HTMLElement>('.unit[data-at]');
        /** Out of a menu, back to its unit, which stays picked. */
        const leave = () => { selected.value = row!.dataset.at!; row!.querySelector<HTMLElement>('.who')?.focus(); };
        if (e.key === 'Escape') { if (menu && row) leave(); else selected.value = null; return; }
        if (e.ctrlKey || e.metaKey || e.altKey || (!menu && (e.target as Element).closest?.('input, select, textarea'))) return;
        if (menu) {
            if (unfolded(menu)) return;
            if (e.key === 'Enter') { e.preventDefault(); if (row) leave(); return; }
            if (menu.matches('.todo') || Date.now() - typed < 1000) { if (e.key.length === 1) typed = Date.now(); return; }
        }
        if (e.key.toLowerCase() === 'n') { if (menu) e.preventDefault(); if (idle.value.length) { next(); focusRow('.who'); } return; }
        if (row && !selected.value) selected.value = row.dataset.at!;
        const action = { h: 'hold', m: 'move', s: 'support', c: 'convoy' }[e.key.toLowerCase()];
        if (!actions.value.some((a) => a.id === action && !a.off)) return;
        e.preventDefault(); // the menu that gets the focus would take the letter as its own
        act(action!);
        if (action !== 'hold') focusRow('.todo');
    };
    onMounted(() => document.addEventListener('keydown', escape));
    onUnmounted(() => document.removeEventListener('keydown', escape));

    return { orders, selected, highlighted, hint: computed(() => notice.value || hint.value), warned: computed(() => !!notice.value), pick, idle, next, actions, act, reset, held };
}
