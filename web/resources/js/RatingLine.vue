<script setup lang="ts">
import { computed } from 'vue';

/** A rating over time, one step for each rated game. */
const props = defineProps<{ steps: { at: string; rating: number; amount: number }[] }>();
const [W, H] = [600, 120];
const all = computed(() => [props.steps[0].rating - props.steps[0].amount, ...props.steps.map((s) => s.rating)]);
const low = computed(() => Math.min(980, ...all.value));
const high = computed(() => Math.max(1020, ...all.value));
const y = (rating: number) => H - ((rating - low.value) / (high.value - low.value)) * H;
const x = (i: number) => (i / (all.value.length - 1)) * W;
const line = computed(() => all.value.map((r, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(r).toFixed(1)}`).join(''));
const day = new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
</script>

<template>
    <figure>
        <svg :viewBox="`-6 -8 ${W + 12} ${H + 16}`" role="img" :aria-label="`Rating from ${all[0]} to ${all.at(-1)}, between ${Math.min(...all)} and ${Math.max(...all)}`">
            <path :d="`M0 ${y(1000)}H${W}`" class="start" /><path :d="line" class="line" />
            <circle v-for="(s, i) in steps" :key="i" :cx="x(i + 1)" :cy="y(s.rating)" :r="i === steps.length - 1 ? 5 : 3"><title>{{ s.rating }}, {{ day.format(new Date(s.at)) }}</title></circle>
        </svg>
        <figcaption class="note">{{ steps.length }} steps since {{ day.format(new Date(steps[0].at)) }}, between {{ Math.min(...all) }} and {{ Math.max(...all) }}. The dashed line is 1000, where everyone starts.</figcaption>
    </figure>
</template>

<style scoped>
figure { margin: 0 0 1.3rem; }
svg { display: block; width: 100%; height: auto; }
.start { fill: none; stroke: var(--soft); stroke-width: 1.2; stroke-dasharray: 5 5; }
.line { fill: none; stroke: var(--ink); stroke-width: 2.4; stroke-linejoin: round; }
circle { fill: var(--ink); stroke: var(--paper); stroke-width: 1.5; }
figcaption { margin-top: 0.4rem; }
</style>
