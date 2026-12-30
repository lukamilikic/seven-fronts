<script setup lang="ts">
import { computed, ref } from 'vue';
import { describe, failed, outcomeText, powers, provinces, type Report, type State } from './board.ts';
import Emblem from './Emblem.vue';
import { reason, touches, type After } from './explain.ts';

// `brief` leaves out units that only held, except those that were `told` to. They still count as a reason for what happened to others.
const props = defineProps<{ results: Report[]; mine?: string | null; brief?: boolean; told?: string[]; before: Pick<State, 'units' | 'centers'>; after?: After | null }>();
/** The province of the order the reader points at, so the map can show its arrow. */
const pointed = defineModel<string | null>('pointed');
const groups = computed(() => Object.keys(powers).map((power) => {
    const reports = props.results.filter((r) => r.order.power === power && (!props.brief || r.order.action !== 'hold' || r.dislodged || props.told?.includes(r.order.at)));
    return { power, reports, near: power === props.mine || !!props.mine && reports.some((r) => touches(r, props.mine!, props.before)) };
}).filter((g) => g.reports.length).sort((a, b) => Number(b.power === props.mine) - Number(a.power === props.mine) || Number(b.near) - Number(a.near)));
const all = ref(false);
const why = (r: Report) => reason(r, props.results, props.before.units);
</script>

<template>
    <section>
        <header>
            <h2>All orders</h2>
            <button v-if="groups.length > 2" type="button" class="link" @click="all = !all">{{ all ? 'Close the others' : 'Open all' }}</button>
        </header>
        <p v-if="!groups.length">No orders were needed.</p>
        <details v-for="g in groups" :key="`${g.power} ${all}`" :open="all || g.near || groups.length < 3">
            <summary><Emblem :power="g.power" />{{ powers[g.power].name }}</summary>
            <ul>
                <li v-for="(r, i) in g.reports" :key="i" :class="{ bad: failed(r) || r.dislodged, on: pointed === r.order.at }" @pointermove="$event.pointerType === 'mouse' && (pointed = r.order.at)" @pointerleave="pointed = null">
                    <button type="button" :aria-pressed="pointed === r.order.at" @focus="pointed = r.order.at" @blur="pointed = null">
                        <span>{{ provinces[r.order.at]?.name ?? r.order.at }}: {{ describe(r.order) }}</span><b>{{ outcomeText(r, after) }}</b>
                        <small v-if="why(r)">{{ why(r) }}</small>
                    </button>
                </li>
            </ul>
        </details>
    </section>
</template>

<style scoped>
header { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 0.4rem; }
summary { padding: 0.4rem 0; font-weight: 600; cursor: pointer; }
li { margin: 0 -0.6rem; border-radius: 3px; }
li.on { background: var(--marked); }
li button { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 1rem; width: 100%; min-height: 0; padding: 0.3rem 0.6rem 0.3rem 1.8rem; border: 0; font-weight: 400; text-align: left; }
li button:hover:not(:disabled) { background: none; }
b { font-weight: 500; text-align: right; }
.bad b { color: var(--wax); }
small { grid-column: 1 / -1; font-size: 0.9rem; color: var(--soft); }
</style>
