<script setup lang="ts">
import type { Kind } from './board.ts';
/** One wooden piece, drawn around 0,0 inside any svg. The letters say whose it is without relying on color. */
defineProps<{ power: string; type: Kind }>();
</script>

<template>
    <g class="piece" :style="{ '--owner': `var(--${power})` }">
        <template v-if="type === 'army'"><rect class="side" x="-13" y="-6.5" width="26" height="18" rx="2" /><rect class="top" x="-13" y="-9.5" width="26" height="18" rx="2" /></template>
        <template v-else><path class="side" d="M-16-2.5H16L10 11.5H-10Z" /><path class="top" d="M-5-5.5V-12H3V-5.5H16L10 8.5H-10L-16-5.5Z" /></template>
        <text :y="type === 'army' ? 3 : 5">{{ power }}</text>
    </g>
</template>

<style scoped>
.side { fill: color-mix(in oklab, var(--owner), #0b1c24 45%); }
.top { fill: var(--owner); stroke: #fff; stroke-width: 1.5; stroke-linejoin: round; }
text { font: 700 9.5px var(--text); fill: #fff; text-anchor: middle; }
</style>
