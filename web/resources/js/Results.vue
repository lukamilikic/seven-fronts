<script setup lang="ts">
import { computed } from 'vue';
import { describe, failed, outcomeText, powers, provinces, type Report } from './board.ts';

const props = defineProps<{ results: Report[]; mine?: string | null }>();
const byPower = computed(() => Object.keys(powers).map((power) => ({ power, reports: props.results.filter((r) => r.order.power === power) })).filter((g) => g.reports.length));
</script>

<template>
    <section>
        <h2>What happened</h2>
        <p v-if="!byPower.length">No orders were needed.</p>
        <details v-for="g in byPower" :key="g.power" :open="g.power === mine || byPower.length < 3">
            <summary><i class="swatch" :style="{ background: `var(--${g.power})` }" />{{ powers[g.power].name }}</summary>
            <ul>
                <li v-for="(r, i) in g.reports" :key="i" :class="{ bad: failed(r) || r.dislodged }"><span>{{ provinces[r.order.at]?.name ?? r.order.at }}: {{ describe(r.order) }}</span><b>{{ outcomeText(r) }}</b></li>
            </ul>
        </details>
    </section>
</template>

<style scoped>
h2 { margin-bottom: 0.6rem; }
summary { padding: 0.4rem 0; font-weight: 600; cursor: pointer; }
li { display: flex; justify-content: space-between; gap: 1rem; padding: 0.25rem 0 0.25rem 1.2rem; }
b { font-weight: 500; text-align: right; }
.bad b { color: var(--wax); }
</style>
