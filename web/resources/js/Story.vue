<script setup lang="ts">
import { computed } from 'vue';
import type { Report, State } from './board.ts';
import { elsewhere, summary, type After } from './explain.ts';

const props = defineProps<{ power: string; before: State; results: Report[]; after: After | null }>();
const pointed = defineModel<string | null>('pointed');
const lines = computed(() => summary(props.power, props.before, props.results, props.after));
/** Enough to know where the world is moving. The full list is right below. */
const MOST = 4;
const others = computed(() => elsewhere(props.power, props.before, props.results, props.after));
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
            <li v-for="(l, i) in lines" :key="i" :class="l.tone" @pointermove="$event.pointerType === 'mouse' && (pointed = l.at)" @pointerleave="pointed = null"><button type="button" @focus="pointed = l.at" @blur="pointed = null">{{ l.text }}</button></li>
        </ul>
        <p v-else>{{ waived ? 'You built nothing.' : idle ? 'You had nothing to decide, and nobody touched you.' : 'Everything went as you ordered, and nobody touched you.' }}</p>
        <template v-if="others.length">
            <h2>Elsewhere</h2>
            <ul>
                <li v-for="(l, i) in others.slice(0, MOST)" :key="i" @pointermove="$event.pointerType === 'mouse' && (pointed = l.at)" @pointerleave="pointed = null"><button type="button" @focus="pointed = l.at" @blur="pointed = null">{{ l.text }}</button></li>
                <li v-if="others.length > MOST" class="note">And {{ others.length - MOST }} more, in the orders below.</li>
            </ul>
        </template>
    </div>
</template>

<style scoped>
.story { padding: 0 var(--gutter) 0.4rem; }
.count { margin: 0 0 0.5rem; font: 600 1.15rem/1.3 var(--display); }
.count.good { color: #1d6b3a; }
.count.bad { color: var(--wax); }
h2 { margin: 0.7rem 0 0.2rem; font-size: 1.15rem; }
li button { min-height: 0; padding: 0; border: 0; border-radius: 0; font-weight: inherit; text-align: left; }
li button:hover:not(:disabled) { background: none; }
li { position: relative; padding: 0.22rem 0 0.22rem 1.3rem; }
li::before { position: absolute; left: 0; font-weight: 700; content: '•'; color: var(--soft); }
li.good::before { content: '+'; color: #1d6b3a; }
li.bad::before { content: '−'; color: var(--wax); }
</style>
