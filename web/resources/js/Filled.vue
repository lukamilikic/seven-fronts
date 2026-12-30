<script setup lang="ts">
import { computed } from 'vue';
import { powers, the, The, type Report } from './board.ts';
import Emblem from './Emblem.vue';

/** The retreats and builds between two turns of an idea. Nobody ordered them, so the player should know what was assumed. */
const props = defineProps<{ reports: Report[] }>();
const say = ({ order: { power, at, to, unit }, outcome }: Report) => {
    if (outcome === 'retreated') return `${The(power)} retreats from ${the(at)} to ${the(to!)}`;
    if (outcome === 'built') return `${The(power)} builds ${unit === 'army' ? 'an army' : 'a fleet'} in ${the(at)}`;
    return outcome === 'disbanded' ? `${The(power)} disbands its unit in ${the(at)}` : '';
};
const lines = computed(() => props.reports.map((r) => ({ power: r.order.power, text: say(r) })).filter((l) => l.text && powers[l.power]));
</script>

<template>
    <section>
        <h2>Filled in for you</h2>
        <ul v-if="lines.length"><li v-for="l in lines" :key="l.text"><Emblem :power="l.power" />{{ l.text }}</li></ul>
        <p v-else>No retreats and no builds.</p>
    </section>
</template>

<style scoped>
section { padding: 0 var(--gutter) 0.8rem; }
h2 { margin: 0 0 0.3rem; font-size: 1.05rem; }
p { margin: 0; }
ul { margin: 0; padding: 0; list-style: none; }
li { padding: 0.15rem 0; }
</style>
