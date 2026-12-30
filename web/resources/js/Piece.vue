<script setup lang="ts">
import type { Kind } from './board.ts';
/** One wooden piece, drawn around 0,0 inside any svg. The letters say whose it is without relying on color. */
defineProps<{ power: string; type: Kind }>();
const tank = 'M-16.5 0.6Q-16.5-3.2-12.8-3.2H-9L-7.4-8.2Q-6.9-9.8-5.2-9.8H4.6Q6.2-9.8 6.6-8.6H17V-5H7.4L8-3.2H12.8Q16.5-3.2 16.5 0.6V4Q16.5 9.4 11 9.4H-11Q-16.5 9.4-16.5 4Z';
const ship = 'M-5-5.5V-12H3V-5.5H16L10 8.5H-10L-16-5.5Z';
</script>

<template>
    <g class="piece" :style="{ '--owner': `var(--${power})` }">
        <path class="side" transform="translate(0 3)" :d="type === 'army' ? tank : ship" /><path class="top" :d="type === 'army' ? tank : ship" />
        <text :y="type === 'army' ? 6.4 : 5">{{ power }}</text>
    </g>
</template>

<style scoped>
.side { fill: color-mix(in oklab, var(--owner), #0b1c24 45%); }
.top { fill: var(--owner); stroke: #fff; stroke-width: 1.5; stroke-linejoin: round; }
text { font: 700 10px var(--text); fill: #fff; text-anchor: middle; }
</style>
