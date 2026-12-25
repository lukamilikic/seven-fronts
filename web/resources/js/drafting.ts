// Writing orders on the map: used by the game and by the tutorial.
import { computed, ref } from 'vue';
import { choose, isComplete, optionsFor, provinces, targets, type Order, type State } from './board.ts';

export interface Turn { state: State; power: string; saved: Order[] | null; open: boolean }

/** `turn` is null while this player has nothing to decide. */
export function useDrafting(turn: () => Turn | null) {
    const orders = ref<Order[]>([]);
    const selected = ref<string | null>(null);

    /** Starts from the saved orders. Units without one hold, or still have to pick a retreat. */
    function reset() {
        selected.value = null;
        const now = turn();
        if (!now) { orders.value = []; return; }
        const { state, power } = now;
        const saved = new Map((now.saved ?? []).map((o) => [o.at, o.action === 'support' ? { ...o, to: o.to ?? null } : o]));
        if (state.phase === 'builds') { orders.value = [...saved.values()]; return; }
        const units = state.phase === 'retreats' ? (state.dislodged ?? []).filter((d) => d.options.length) : state.units;
        orders.value = units.filter((u) => u.power === power).map((u) => saved.get(u.at) ?? { at: u.at, action: state.phase === 'retreats' ? 'retreat' : 'hold' });
    }

    const editing = computed(() => { const now = turn(); return !!now?.open && now.state.phase === 'orders'; });
    const draft = computed(() => orders.value.find((o) => o.at === selected.value));
    const options = computed(() => {
        const units = editing.value ? turn()!.state.units : [];
        const unit = units.find((u) => u.at === selected.value);
        return unit ? optionsFor(unit, units) : null;
    });
    const highlighted = computed(() => (draft.value && options.value ? targets(draft.value, options.value) : []));
    function pick(id: string) {
        if (!editing.value) return;
        if (draft.value && options.value && highlighted.value.includes(id) && id !== selected.value) {
            const next = choose(draft.value, id, options.value, orders.value);
            orders.value = orders.value.map((o) => (o.at === next.at ? next : o));
            if (isComplete(next)) selected.value = null;
        } else {
            selected.value = id !== selected.value && orders.value.some((o) => o.at === id) ? id : null;
        }
    }
    const hint = computed(() => {
        if (!editing.value) return '';
        if (!draft.value) return 'Pick one of your units on the map or in the list.';
        if (draft.value.action === 'support') return draft.value.from && !isComplete(draft.value) ? `Where is the unit in ${provinces[draft.value.from].name} going? Pick it again if it stays put.` : 'Pick the unit to help. Your support adds 1 to its strength, and this unit stays where it is.';
        if (draft.value.action === 'convoy') return draft.value.from && !isComplete(draft.value) ? 'Now pick where the army lands.' : 'Pick the army to carry.';
        return 'Pick where to move, or change the order in the list.';
    });

    return { orders, selected, highlighted, hint, pick, reset };
}
