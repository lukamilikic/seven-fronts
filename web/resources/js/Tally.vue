<script setup lang="ts">
import { computed } from 'vue';
import { powers } from './board.ts';
import Emblem from './Emblem.vue';

/** Centers per power, while a whole game is played back. */
const props = defineProps<{ centers: Record<string, string> }>();
const rows = computed(() => Object.entries(powers).map(([id, { name }]) => ({ id, name, n: Object.values(props.centers).filter((p) => p === id).length })));
</script>

<template>
    <ul>
        <li v-for="r in rows" :key="r.id" :class="{ out: !r.n }"><Emblem :power="r.id" /><span>{{ r.name }}</span><i><b :style="{ width: `${Math.min(100, (100 * r.n) / 18)}%`, background: `var(--${r.id})` }" /></i><strong>{{ r.n }}</strong></li>
    </ul>
</template>

<style scoped>
ul { list-style: none; margin: 0 0 1rem; padding: 0 var(--gutter); }
li { display: grid; grid-template-columns: auto 7.5rem 1fr 1.6rem; align-items: center; gap: 0.5rem; padding: 0.3rem 0; transition: opacity 0.4s; }
li :deep(.emblem) { margin: 0; }
i { height: 0.7rem; background: #e6ebe4; }
b { display: block; height: 100%; transition: width 0.5s; }
strong { text-align: right; font-variant-numeric: tabular-nums; }
.out { opacity: 0.45; }
@media (prefers-reduced-motion: reduce) { b, li { transition: none; } }
</style>
