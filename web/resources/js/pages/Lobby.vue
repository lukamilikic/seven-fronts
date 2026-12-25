<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { nextTick, onMounted, onUnmounted, ref, useTemplateRef } from 'vue';
import { powers, startingCenters } from '../board.ts';
import Dial from '../Dial.vue';
import { left } from '../time.ts';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';

interface Row {
    id: number; name: string; status: string; players: number; orderHours: number; turn: string | null; deadline: string | null; hours: number; unread: number;
    centers: Record<string, string> | null; mine: { power: string; decides: boolean; sealed: boolean; waiting: number } | null;
}
interface List { rows: Row[]; more: boolean }
defineProps<{ tutorialPassed: boolean; mine: List; open: List; vacant: List }>();
const showMore = (name: string, shown: number) => router.reload({ data: { [name]: shown + 20 }, only: [name] });
const form = useForm({ name: '', is_public: true, order_hours: 24, adjust_hours: 12 });
const starting = ref(false);
const first = useTemplateRef('first');
async function start() {
    starting.value = true;
    await nextTick();
    first.value?.focus();
}
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval>;
onMounted(() => { clock = setInterval(() => { now.value = Date.now(); }, 15000); });
onUnmounted(() => clearInterval(clock));

const others = (n: number) => (n === 1 ? '1 other' : `${n} others`);
const status = (g: Row) => {
    if (g.status === 'lobby') return `Waiting for players, ${g.players} of 7`;
    if (g.status === 'won') return 'Finished with a winner';
    if (g.status === 'drawn') return 'Finished in a draw';
    if (!g.mine) return 'A seat is open';
    if (g.mine.decides && !g.mine.sealed) return 'Your orders are not sealed';
    return `${g.mine.decides ? 'Sealed' : 'Nothing to decide'}, waiting for ${others(g.mine.waiting)}`;
};
</script>

<template>
    <Head title="Games" />
    <TopBar />
    <main>
        <div class="head">
            <h1>Your games</h1>
            <button v-if="!starting" type="button" class="light" @click="start">Start a game</button>
        </div>

        <div v-if="!tutorialPassed" class="pad learn">
            <p><strong>New to the game?</strong> Learn it in six short lessons on the real map.</p>
            <Link class="button" href="/tutorial">Open the tutorial</Link>
        </div>

        <form v-if="starting" class="pad" @submit.prevent="form.post('/games')">
            <h2>Start a game</h2>
            <label class="name">Name <input ref="first" v-model="form.name" required maxlength="80" /></label>
            <p v-if="form.errors.name" class="error" role="alert">{{ form.errors.name }}</p>
            <label>Time for orders
                <select v-model="form.order_hours"><option v-for="h in [24, 48, 72]" :key="h" :value="h">{{ h }} hours</option></select>
            </label>
            <label>Time for retreats and builds
                <select v-model="form.adjust_hours"><option v-for="h in [12, 24]" :key="h" :value="h">{{ h }} hours</option></select>
            </label>
            <fieldset>
                <legend>Who can join</legend>
                <label><input v-model="form.is_public" type="radio" :value="true" />Anyone</label>
                <label><input v-model="form.is_public" type="radio" :value="false" />Only people with the invite link</label>
            </fieldset>
            <p class="note">It begins when seven players have joined. Powers are dealt at random.</p>
            <p class="note">If a player stops sending orders, their seat opens, and the first person to take it gets it. {{ form.is_public ? 'The game does not wait for an open seat.' : 'The game still waits for an open seat until each deadline.' }}</p>
            <div class="buttons">
                <button class="main" :disabled="form.processing">Start game</button>
                <button type="button" @click="starting = false">Cancel</button>
            </div>
        </form>

        <section v-for="list in [
            { name: 'mine', title: '', ...mine, empty: 'You are not in a game yet. Join one below, open an invite link, or start your own.' },
            { name: 'open', title: 'Open games', ...open, empty: 'No public game is waiting for players right now.' },
            { name: 'vacant', title: 'Games that need a replacement', ...vacant, empty: '' },
        ].filter((l) => l.rows.length || l.empty)" :key="list.name">
            <h2 v-if="list.title">{{ list.title }}</h2>
            <ul v-if="list.rows.length">
                <li v-for="g in list.rows" :key="g.id">
                    <div class="mini"><WorldMap :units="[]" :centers="g.centers ?? startingCenters" still /></div>
                    <div class="what">
                        <h3><Link :href="`/games/${g.id}`">{{ g.name }}</Link></h3>
                        <p v-if="g.mine">You play <b><i class="swatch" :style="{ background: `var(--${g.mine.power})` }" />{{ powers[g.mine.power].name }}</b></p>
                        <p v-else-if="g.status === 'lobby'">{{ g.orderHours }} hours for orders</p>
                        <p class="status" :class="{ due: g.mine?.decides && !g.mine.sealed }">{{ status(g) }}</p>
                        <Link v-if="g.unread" class="unread" :href="`/games/${g.id}/messages`">{{ g.unread }} unread {{ g.unread === 1 ? 'message' : 'messages' }}</Link>
                    </div>
                    <div v-if="g.deadline" class="time">
                        <Dial :deadline="g.deadline" :hours="g.hours" :now />
                        <p><strong>{{ left(g.deadline, now) ?? 'Opening now' }}</strong><span class="note">{{ g.turn }}</span></p>
                    </div>
                </li>
            </ul>
            <p v-else>{{ list.empty }}</p>
            <button v-if="list.more" type="button" class="light more" @click="showMore(list.name, list.rows.length)">Show more</button>
        </section>
        <p class="feedback"><Link href="/feedback">Send feedback</Link></p>
    </main>
</template>

<style scoped>
main { --focus: var(--pencil); width: min(100% - 2.8rem, 72rem); margin: 1.75rem auto 3rem; color: #fff; }
.head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; min-height: 2.75rem; }
.head h1 { font-size: clamp(1.75rem, 4vw, 2.3rem); }
.light { background: var(--paper); border-color: var(--paper); }
/* Wider screens have it in the top bar. */
.feedback { display: none; margin-top: 2.6rem; }
.more { margin-top: 1.25rem; }
.learn { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.7rem 1.5rem; margin-top: 1.2rem; padding: 1.4rem 1.6rem 1.1rem; color: var(--ink); }
.learn p { margin: 0; }
section { margin-top: 1.4rem; }
section + section { margin-top: 2.6rem; }
section > h2 { margin-bottom: 1rem; font-size: 1.5rem; }
ul { display: grid; gap: 1.25rem; }
li { position: relative; display: grid; grid-template-columns: 20rem minmax(0, 1fr) auto; align-items: center; gap: 1.8rem; color: var(--ink); background: var(--paper); }
.mini { align-self: stretch; height: 100%; min-height: 10.5rem; position: relative; }
.mini > * { position: absolute; inset: 0; }
.what { padding: 1rem 0; }
.what p { margin: 0.3rem 0 0; }
h3 { font: 600 1.55rem/1.15 var(--display); letter-spacing: -0.01em; overflow-wrap: anywhere; }
h3 a { text-decoration: none; }
/* The whole card opens the game. */
h3 a::after { content: ''; position: absolute; inset: 0; }
li:hover h3 a { text-decoration: underline; }
.status { font-weight: 600; }
.due, .unread { color: var(--wax); }
.unread { position: relative; display: inline-block; margin-top: 0.3rem; font-weight: 500; }
.time { display: flex; align-items: center; gap: 0.9rem; padding-right: 1.8rem; }
.time svg { flex: none; width: 3.75rem; }
.time p { margin: 0; min-width: 9rem; }
.time strong { display: block; font: 600 1.25rem/1.25 var(--display); }
form { --focus: #1c6ea4; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem 1.4rem; margin-top: 1.2rem; padding: 1.7rem 1.6rem 1.5rem; color: var(--ink); }
form > :is(h2, .name, p, fieldset, .buttons) { grid-column: 1 / -1; margin: 0; }
fieldset { border: 0; padding: 0; }
legend { font-weight: 600; padding: 0; }
fieldset label { font-weight: 400; padding: 0.35rem 0; }
.buttons { display: flex; gap: 0.6rem; }
@media (max-width: 56rem) {
    li { grid-template-columns: minmax(0, 1fr) auto; gap: 0 1rem; padding-bottom: 1.1rem; }
    .mini { grid-column: 1 / -1; min-height: 8.5rem; }
    .what { padding: 1rem 0 0 1.2rem; }
    .time { padding: 1rem 1.2rem 0 0; }
}
@media (max-width: 40rem) {
    .feedback { display: block; }
    form { grid-template-columns: minmax(0, 1fr); }
    li { grid-template-columns: minmax(0, 1fr); }
    .what { padding-right: 1.2rem; }
    .time { padding: 0.8rem 1.2rem 0; }
    .time svg { width: 3rem; }
}
</style>
