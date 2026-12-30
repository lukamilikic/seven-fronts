<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { powers } from '../board.ts';
import Emblem from '../Emblem.vue';
import TopBar from '../TopBar.vue';

type Result = 'won' | 'led' | 'drew' | 'survived' | 'eliminated';
defineProps<{ player: string; since: string; record: Record<Result, number>; missed: number; left: number; games: { id: number | null; name: string; power: string; result: Result; centers: number; year: number; missed: number }[] }>();
const words: Record<Result, string> = { won: 'Won', led: 'Led at the last year', drew: 'Shared a draw', survived: 'Survived', eliminated: 'Eliminated' };
</script>

<template>
    <Head :title="player" />
    <TopBar />
    <main>
        <h1>{{ player }}</h1>
        <section class="pad">
            <p class="note">Playing since {{ since }}. Practice games are not counted.</p>
            <dl><div v-for="(text, result) in words" :key="result"><dt>{{ text }}</dt><dd>{{ record[result] }}</dd></div></dl>
            <p>Missed {{ missed }} {{ missed === 1 ? 'turn' : 'turns' }} in finished games, and gave up {{ left }} {{ left === 1 ? 'seat' : 'seats' }}.</p>
            <table v-if="games.length">
                <thead><tr><th>Game</th><th>Power</th><th>Result</th><th class="n">Centers</th></tr></thead>
                <tbody><tr v-for="(g, i) in games" :key="i"><td><Link v-if="g.id" :href="`/games/${g.id}`">{{ g.name }}</Link><template v-else>{{ g.name }}</template>, {{ g.year }}</td><td><Emblem :power="g.power" />{{ powers[g.power].name }}</td><td>{{ words[g.result] }}</td><td class="n">{{ g.centers }}</td></tr></tbody>
            </table>
            <p v-else>No finished games yet.</p>
        </section>
    </main>
</template>

<style scoped>
main { width: min(100% - 2.8rem, 46rem); margin: 1.75rem auto 3rem; }
h1 { margin-bottom: 1.2rem; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; overflow-wrap: anywhere; }
.pad { padding: 1.9rem 1.6rem 1.6rem; overflow-x: auto; }
dl { display: flex; flex-wrap: wrap; gap: 0.8rem 2.4rem; margin: 0 0 1.1rem; }
dl div { display: flex; flex-direction: column-reverse; }
dt { color: var(--soft); }
dd { margin: 0; font: 600 2rem/1.1 var(--display); }
table { width: 100%; border-collapse: collapse; }
th { text-align: left; font-weight: 500; color: var(--soft); }
td { padding: 0.45rem 0.6rem 0.45rem 0; border-top: 1px solid var(--rule); }
.n { text-align: right; padding-right: 0; }
</style>
