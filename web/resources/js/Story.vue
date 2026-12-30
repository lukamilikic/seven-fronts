<script setup lang="ts">
import { computed } from 'vue';
import type { Report, State } from './board.ts';
import { summary, type After } from './explain.ts';

const props = defineProps<{ power: string; before: State; results: Report[]; after: After | null }>();
const pointed = defineModel<string | null>('pointed');
const lines = computed(() => summary(props.power, props.before, props.results, props.after));
/** A power without orders in this phase had no say in how it went. */
const idle = computed(() => !props.results.some((r) => r.order.power === props.power));
/** Building is a choice, so building nothing is one too. */
const waived = computed(() => props.before.phase === 'builds' && was.value > props.before.units.filter((u) => u.power === props.power).length);
const count = (centers: Record<string, string>) => Object.values(centers).filter((p) => p === props.power).length;
const [was, is] = [computed(() => count(props.before.centers)), computed(() => count(props.after?.centers ?? props.before.centers))];
</script>

<template>
    <div class="story" role="status">
        <p v-if="was !== is" class="count" :class="is > was ? 'good' : 'bad'">Your centers: {{ was }} <span aria-label="to">→</span> <b>{{ is }}</b></p>
        <ul v-if="lines.length">
            <li v-for="(l, i) in lines" :key="i" :class="l.tone" @pointermove="$event.pointerType === 'mouse' && (pointed = l.at)" @pointerleave="pointed = null">{{ l.text }}</li>
        </ul>
        <p v-else>{{ waived ? 'You built nothing.' : idle ? 'You had nothing to decide, and nobody touched you.' : 'Everything went as you ordered, and nobody touched you.' }}</p>
    </div>
</template>

<style scoped>
.story { padding: 0 var(--gutter) 0.4rem; }
.count { margin: 0 0 0.5rem; font: 600 1.15rem/1.3 var(--display); }
.count.good { color: #1d6b3a; }
.count.bad { color: var(--wax); }
li { position: relative; padding: 0.22rem 0 0.22rem 1.3rem; }
li::before { position: absolute; left: 0; font-weight: 700; content: '•'; color: var(--soft); }
li.good::before { content: '+'; color: #1d6b3a; }
li.bad::before { content: '−'; color: var(--wax); }
</style>
