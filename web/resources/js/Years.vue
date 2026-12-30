<script setup lang="ts">
import { computed } from 'vue';
import { powers } from './board.ts';
import Emblem from './Emblem.vue';

/** Centers per power, at the start and after every year. */
const props = defineProps<{ years: { year: number | null; centers: Record<string, number> }[] }>();
const ids = Object.keys(powers);
const TOTAL = 34;
const bars = computed(() => props.years.map((y) => {
    let from = 0;
    return { ...y, parts: ids.filter((p) => y.centers[p]).map((power) => { const part = { power, n: y.centers[power], from }; from += part.n; return part; }) };
}));
const change = (i: number, power: string) => (i ? (props.years[i].centers[power] ?? 0) - (props.years[i - 1].centers[power] ?? 0) : 0);
</script>

<template>
    <figure>
        <div class="bars" aria-hidden="true">
            <div v-for="(b, i) in bars" :key="i" class="bar">
                <div class="stack"><span v-for="p in b.parts" :key="p.power" :title="`${powers[p.power].name}: ${p.n}`" :style="{ height: `${(100 * p.n) / TOTAL}%`, background: `var(--${p.power})` }">{{ p.n > 1 ? p.n : '' }}</span></div>
                <small>{{ years.length < 10 ? (b.year ?? 'Start') : b.year ? `’${b.year % 100}` : '' }}</small>
            </div>
        </div>
        <div class="scroller">
            <table>
                <caption class="hidden">Supply centers per power, year by year</caption>
                <thead><tr><th scope="col">After</th><th v-for="p in ids" :key="p" scope="col" :title="powers[p].name"><Emblem :power="p" /><span>{{ p }}</span></th></tr></thead>
                <tbody>
                    <tr v-for="(y, i) in years" :key="i"><th scope="row">{{ y.year ?? 'Start' }}</th><td v-for="p in ids" :key="p" :class="{ up: change(i, p) > 0, down: change(i, p) < 0 }">{{ y.centers[p] ?? 0 }}</td></tr>
                </tbody>
            </table>
        </div>
    </figure>
</template>

<style scoped>
figure { margin: 0; }
.bars { display: flex; gap: 4px; height: 9.5rem; margin-bottom: 0.8rem; }
.bar { flex: 1 1 0; max-width: 3.2rem; display: flex; flex-direction: column; min-width: 0; }
.stack { flex: 1; min-height: 0; display: flex; flex-direction: column-reverse; gap: 1px; background: #e6ebe4; }
.stack span { display: grid; place-items: center; overflow: hidden; font-size: 0.78rem; font-weight: 600; line-height: 1; color: #fff; }
.bar small { padding-top: 0.2rem; font-size: 0.78rem; text-align: center; color: var(--soft); }
.scroller { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; font-size: 0.94rem; }
th, td { padding: 0.3rem 0.2rem; text-align: center; border-top: 1px solid var(--rule); }
thead th { border: 0; font-weight: 600; font-size: 0.8rem; }
thead :deep(.emblem) { display: block; margin: 0 auto 0.1rem; }
tbody th { text-align: left; font-weight: 500; color: var(--soft); }
.up { font-weight: 700; }
.up::after { content: '▴'; font-size: 0.7em; vertical-align: 0.15em; }
.down { color: var(--wax); }
.down::after { content: '▾'; font-size: 0.7em; vertical-align: 0.15em; }
.hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
</style>
