<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { powers as names } from '../board.ts';
import Emblem from '../Emblem.vue';
import RatingLine from '../RatingLine.vue';
import TopBar from '../TopBar.vue';

type Result = 'won' | 'led' | 'drew' | 'survived' | 'eliminated';
defineProps<{ player: string; since: string; rating: { now: number; games: number; place: number } | null; steps: { at: string; rating: number; amount: number }[]; powers: { power: string; games: number; best: number; shared: number; centers: number }[]; kinds: { press: 'all' | 'public' | 'none'; games: number; gained: number }[]; record: Record<Result, number>; missed: number; left: number; games: { id: number | null; name: string; power: string; result: Result; centers: number; year: number; missed: number; change: number | null }[] }>();
const signed = (n: number) => (n > 0 ? `+${n}` : `${n}`.replace('-', '−'));
const kindNames = { all: 'Private messages', public: 'Public messages only', none: 'No messages' };
const words: Record<Result, string> = { won: 'Won', led: 'Led at the last year', drew: 'Shared a draw', survived: 'Survived', eliminated: 'Eliminated' };
</script>

<template>
    <Head :title="player" />
    <TopBar />
    <main>
        <h1>{{ player }}</h1>
        <section class="pad">
            <p class="note">Playing since {{ since }}. Practice games are not counted.</p>
            <p class="rating"><template v-if="rating"><b>{{ rating.now }}</b> rating after {{ rating.games }} rated {{ rating.games === 1 ? 'game' : 'games' }}, <Link href="/players">number {{ rating.place }}</Link></template><template v-else>No rating yet. It comes with the first finished public game among at least four people. <Link href="/players">See the list</Link></template></p>
            <RatingLine v-if="steps.length > 1" :steps />
            <dl><div v-for="(text, result) in words" :key="result"><dt>{{ text }}</dt><dd>{{ record[result] }}</dd></div></dl>
            <p>Missed {{ missed }} {{ missed === 1 ? 'turn' : 'turns' }} in finished games, and gave up {{ left }} {{ left === 1 ? 'seat' : 'seats' }}.</p>
            <table v-if="games.length">
                <thead><tr><th>Game</th><th>Power</th><th>Result</th><th class="n">Centers</th><th class="n">Rating</th></tr></thead>
                <tbody><tr v-for="(g, i) in games" :key="i"><td><Link v-if="g.id" :href="`/games/${g.id}`">{{ g.name }}</Link><template v-else>{{ g.name }}</template>, {{ g.year }}</td><td><Emblem :power="g.power" />{{ names[g.power].name }}</td><td>{{ words[g.result] }}</td><td class="n">{{ g.centers }}</td><td class="n">{{ g.change === null ? 'none' : signed(g.change) }}</td></tr></tbody>
            </table>
            <h2 v-if="powers.length">By power</h2>
            <table v-if="powers.length">
                <thead><tr><th>Power</th><th class="n">Games</th><th class="n">Came first</th><th class="n">Draws</th><th class="n">Average centers</th></tr></thead>
                <tbody><tr v-for="p in powers" :key="p.power"><td><Emblem :power="p.power" />{{ names[p.power].name }}</td><td class="n">{{ p.games }}</td><td class="n">{{ p.best }}</td><td class="n">{{ p.shared }}</td><td class="n">{{ p.centers }}</td></tr></tbody>
            </table>
            <h2 v-if="kinds.length">Rating by kind of game</h2>
            <table v-if="kinds.length">
                <thead><tr><th>Messages</th><th class="n">Rated games</th><th class="n">Rating gained</th></tr></thead>
                <tbody><tr v-for="k in kinds" :key="k.press"><td><Link :href="`/players?press=${k.press}`">{{ kindNames[k.press] }}</Link></td><td class="n">{{ k.games }}</td><td class="n">{{ signed(k.gained) }}</td></tr></tbody>
            </table>
            <p v-if="!games.length">No finished games yet.</p>
        </section>
    </main>
</template>

<style scoped>
main { width: min(100% - 2.8rem, 46rem); margin: 1.75rem auto 3rem; }
h1 { margin-bottom: 1.2rem; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; overflow-wrap: anywhere; }
.pad { padding: 1.9rem 1.6rem 1.6rem; overflow-x: auto; }
dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(5.4rem, 1fr)); align-items: start; gap: 0.8rem 1rem; margin: 0 0 1.1rem; }
dl div { display: flex; flex-direction: column-reverse; }
dt { color: var(--soft); }
dd { margin: 0; font: 600 2rem/1.1 var(--display); }
table { width: 100%; border-collapse: collapse; }
th { text-align: left; font-weight: 500; color: var(--soft); }
td { padding: 0.45rem 0.6rem 0.45rem 0; border-top: 1px solid var(--rule); }
.n { text-align: right; padding-left: 0.6rem; padding-right: 0; font-variant-numeric: tabular-nums; }
h2 { margin: 1.6rem 0 0.5rem; }
.rating b { margin-right: 0.35rem; font: 600 2.6rem/1.1 var(--display); }
@media (max-width: 40rem) {
    table { font-size: 0.88rem; }
    td, th { padding-right: 0.35rem; }
    .n { padding: 0.5rem 0 0.5rem 0.35rem; }
}
</style>
