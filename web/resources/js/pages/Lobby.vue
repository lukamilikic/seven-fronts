<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { powers, startingCenters } from '../board.ts';
import Dial from '../Dial.vue';
import Emblem from '../Emblem.vue';
import { left, zone } from '../time.ts';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';

interface Row {
    id: number; name: string; status: string; players: number; computers: number; orderHours: number; adjustHours: number; terms: { press: string; reliable: boolean; grace: boolean; reveal: boolean; weekends_off: boolean; time_zone: string; last_year: number | 'drawn' | null; anonymous: boolean; computers: boolean }; turn: string | null; deadline: string | null; hours: number; unread: number;
    centers: Record<string, string> | null; mine: { power: string; decides: boolean; sealed: boolean; waiting: number } | null;
}
interface List { rows: Row[]; more: boolean }
const page = usePage<{ status: string | null; errors: Record<string, string> }>();
const props = defineProps<{ tutorialPassed: boolean; verified: boolean; mine: List; open: List; vacant: List }>();
const showMore = (name: string, shown: number) => router.reload({ data: { [name]: shown + 20 }, only: [name] });
const form = useForm({ name: '', is_public: props.verified, order_hours: 24, adjust_hours: 12, last_year: 'drawn' as number | 'drawn' | null, computers: false, anonymous: false, reliable: false, grace: true, reveal: false, weekends_off: false, time_zone: Intl.DateTimeFormat().resolvedOptions().timeZone, press: 'all' });
/** What the closed part of the form has set. */
const chosen = computed(() => [`${form.adjust_hours} hours for retreats and builds`, ...choices(form)].join(', '));
const starting = ref(false);
const lessonsHidden = ref(localStorage.getItem('no-lessons') === 'yes');
watch(lessonsHidden, () => localStorage.setItem('no-lessons', 'yes'));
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

const due = (g: Row) => Number(!!g.mine?.decides && !g.mine.sealed);
const dueFirst = (rows: Row[]) => [...rows].sort((a, b) => due(b) - due(a));
const others = (n: number) => (n === 1 ? '1 other' : `${n} others`);
type Terms = Row['terms'];
/** What the host chose besides the deadlines, where it is worth a word. */
const choices = (t: Terms) => [t.last_year ? `ends ${t.last_year === 'drawn' ? 'at a secret time between 1945 and 1950' : `after ${t.last_year}`}` : 'no fixed end', t.press === 'public' && 'public messages only', t.press === 'none' && 'no messages', t.weekends_off && `rests on weekends (${zone(t.anonymous ? 'UTC' : t.time_zone)})`, t.anonymous && 'names hidden', t.reliable && 'reliable players only', t.grace && 'waits a day once for each player', t.reveal && 'all messages open at the end', t.computers && 'computers replace whoever leaves'].filter(Boolean);
const terms = ({ terms: t, orderHours, adjustHours }: Row) => {
    const length = weeks(t.last_year ?? 1950, orderHours, adjustHours, t);
    return [`${orderHours} hours for orders`, t.last_year ? `${length} weeks at most` : `about ${length} weeks if it takes until 1950`, ...choices(t)].join(', ');
};
/** Every deadline used up: two turns of orders and retreats a year, and one of builds. Seven players may each be a day late once. */
const weeks = (last: number | 'drawn', orders: number, adjust: number, { grace, weekends_off: rests }: Pick<Terms, 'grace' | 'weekends_off'>) =>
    Math.ceil((((last === 'drawn' ? 1950 : last) - 1938) * (2 * (orders + adjust) + adjust) + (grace ? 7 * 24 : 0)) / (rests ? 120 : 168));
const status = (g: Row) => {
    if (g.status === 'lobby') return `Waiting for players, ${g.players} of 7`;
    if (g.status === 'won') return 'Finished with a winner';
    if (g.status === 'drawn') return 'Finished in a draw';
    if (g.status === 'ended') return 'Ended without a winner';
    if (!g.mine) return 'A seat is open';
    if (g.mine.decides && !g.mine.sealed) return 'Your orders are not sealed';
    if (!g.mine.waiting) return 'All orders are being opened now';
    return `${g.mine.decides ? 'Sealed' : 'Nothing to decide'}, waiting for ${others(g.mine.waiting)}`;
};
</script>

<template>
    <Head title="Games" />
    <TopBar />
    <main :class="{ busy: mine.rows.length }">
        <div class="head">
            <h1>Your games</h1>
            <div class="ways">
                <button v-if="!starting" type="button" class="outline" @click="router.post('/practice')">Practice against the computer</button>
                <button v-if="!starting" type="button" class="light" @click="start">Start a game</button>
            </div>
        </div>
        <p v-if="page.props.status" class="told" role="status">{{ page.props.status }}</p>
        <form v-if="starting" class="pad" @submit.prevent="form.post('/games')">
            <h2>Start a game</h2>
            <label class="name">Name <input ref="first" v-model="form.name" required maxlength="80" /></label>
            <p v-if="form.errors.name" class="error" role="alert">{{ form.errors.name }}</p>
            <label>Time for orders
                <select v-model="form.order_hours"><option v-for="h in [24, 48, 72]" :key="h" :value="h">{{ h }} hours</option></select>
            </label>
            <fieldset>
                <legend>Who can join</legend>
                <label><input v-model="form.is_public" type="radio" :value="true" />Anyone</label>
                <label><input v-model="form.is_public" type="radio" :value="false" />Only people with the invite link</label>
            </fieldset>
            <details class="options">
                <summary>More options <span class="note">Now: {{ chosen }}.</span></summary>
                <div>
                    <label>Time for retreats and builds
                        <select v-model="form.adjust_hours"><option v-for="h in [12, 24]" :key="h" :value="h">{{ h }} hours</option></select>
                    </label>
                    <label>The game ends
                        <select v-model="form.last_year"><option value="drawn">Between 1945 and 1950, drawn in secret</option><option v-for="y in [1943, 1946, 1950]" :key="y" :value="y">After {{ y }}, at the latest</option><option :value="null">Only with a win or a draw</option></select>
                    </label>
                    <label>When a player disappears
                        <select v-model="form.computers"><option :value="false">Their units hold</option><option :value="true">The computer plays</option></select>
                    </label>
                    <label>Messages
                        <select v-model="form.press"><option value="all">Private and public</option><option value="public">Public only</option><option value="none">None during the game</option></select>
                    </label>
                    <label class="tick"><input v-model="form.weekends_off" type="checkbox" />Rest on weekends: Saturdays and Sundays do not count toward any deadline. They begin and end at midnight in {{ form.anonymous ? 'UTC, because names are hidden' : zone(form.time_zone) }}</label>
                    <label class="tick"><input v-model="form.grace" type="checkbox" />Wait one more day, once for each player, when someone has saved nothing at the deadline</label>
                    <label class="tick"><input v-model="form.reveal" type="checkbox" />Open all private messages and intercepts to everyone when the game is over</label>
                    <label class="tick"><input v-model="form.anonymous" type="checkbox" />Hide names until the game is over, so players know each other only by their powers</label>
                    <label class="tick"><input v-model="form.reliable" type="checkbox" />Only players who rarely miss a turn or give up. New players can join</label>
                    <p class="note">The {{ form.last_year ? 'longest time' : 'number of weeks' }} is with every deadline used up. Players who seal early make it shorter, and it gets longer only if everyone agrees.{{ form.last_year === 'drawn' ? ' From 1945 on, every autumn may be the last, so nobody can count on one more turn.' : '' }}{{ form.is_public ? ' A public game needs at least four people to count for the rating, and only 18 centers bring a full win.' : ' Private games do not count for the rating.' }} If a player stops sending orders, their seat opens, and the first person to take it gets it. {{ form.is_public ? 'The game does not wait for an open seat.' : 'The game still waits for an open seat until each deadline.' }}</p>
                </div>
            </details>
            <p class="length"><template v-if="form.last_year"><b>At most {{ weeks(form.last_year, form.order_hours, form.adjust_hours, form) }} weeks.</b> If nobody has 18 centers by then, whoever has the most comes first, and that is how most games are likely to end.</template><template v-else><b>No fixed end.</b> If it takes until 1950, that is up to {{ weeks(1950, form.order_hours, form.adjust_hours, form) }} weeks.</template>
                It begins when seven players have joined.{{ form.is_public ? ' Public games count for the rating.' : '' }}</p>
            <div class="buttons">
                <button class="main" :disabled="form.processing">Start game</button>
                <button type="button" @click="starting = false">Cancel</button>
            </div>
        </form>

        <div v-if="!tutorialPassed && !lessonsHidden" class="pad learn" :class="{ after: mine.rows.length }">
            <p><strong>New to the game?</strong> Learn it in eight short lessons on the real map.</p>
            <div class="ways"><Link class="button main" href="/tutorial">Open the tutorial</Link><button type="button" @click="lessonsHidden = true">Not now</button></div>
        </div>
        <template v-for="list in [
            { name: 'mine', title: '', ...mine, empty: 'You are not in a game yet. Join one below, open an invite link, or start your own. To try the game right now, practice against six computer players at your own pace.' },
            { name: 'open', title: 'Open games', ...open, empty: 'No public game is waiting for players right now.' },
            { name: 'vacant', title: 'Games that need a replacement', ...vacant, empty: '' },
        ].filter((l) => l.rows.length || l.empty)" :key="list.name">
        <section :class="[list.name, { compact: list.rows.length > 2 }]">
            <h2 v-if="list.title">{{ list.title }}</h2>
            <ul v-if="list.rows.length">
                <li v-for="g in dueFirst(list.rows)" :key="g.id">
                    <div class="mini"><WorldMap :units="[]" :centers="g.centers ?? startingCenters" still /></div>
                    <div class="what">
                        <h3><Link :href="`/games/${g.id}`">{{ g.name }}</Link></h3>
                        <p v-if="g.mine">You play <b><Emblem :power="g.mine.power" />{{ powers[g.mine.power].name }}</b></p>
                        <p v-else-if="['lobby', 'active'].includes(g.status)">{{ terms(g) }}</p>
                        <p v-if="g.computers" class="note">{{ g.computers }} computer {{ g.computers === 1 ? 'player' : 'players' }}</p>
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
        <div v-if="!verified && list.name === 'mine'" class="pad learn">
            <p><strong>Confirm your email to play in public games.</strong> The link is in your inbox. Games with friends and practice work without it.</p>
            <button type="button" @click="router.post('/verify-email')">Send it again</button>
        </div>

        </template>
    </main>
</template>

<style scoped>
main { --focus: var(--pencil); width: min(100% - 2.8rem, 72rem); margin: 1.75rem auto 3rem; color: #fff; }
.head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; min-height: 2.75rem; }
.head h1 { font-size: clamp(1.75rem, 4vw, 2.3rem); }
.ways { display: flex; flex-wrap: wrap; gap: 0.7rem; }
.light { background: var(--paper); border-color: var(--paper); }
.outline { color: #fff; border-color: #fff; }
.outline:hover:not(:disabled) { background: #2b5562; }
.more { margin-top: 1.25rem; }
.learn { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.7rem 1.5rem; margin-top: 1.2rem; padding: 1.4rem 1.6rem 1.1rem; color: var(--ink); }
.learn .ways { gap: 0.6rem; }
.length { margin: 0; }
.learn p { margin: 0; flex: 1 1 24rem; }
.told { margin: 1rem 0 0; font-weight: 500; }
section { margin-top: 1.4rem; }
section:has(> h2) { margin-top: 2.6rem; }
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
form > :is(h2, .name, p, details, .buttons) { grid-column: 1 / -1; margin: 0; }
summary { padding: 0.3rem 0; font-weight: 600; cursor: pointer; }
summary .note { display: block; font-weight: 400; }
.options[open] summary .note { display: none; }
.options p { grid-column: 1 / -1; margin: 0; }
.options > div { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem 1.4rem; padding-top: 0.6rem; }
.options .tick { grid-column: 1 / -1; }
fieldset { border: 0; padding: 0; }
legend { font-weight: 600; padding: 0; }
.tick { font-weight: 400; }
fieldset label { font-weight: 400; padding: 0.35rem 0; }
.buttons { display: flex; gap: 0.6rem; }
@media (min-width: 40.01rem) {
    .busy { display: flex; flex-direction: column; }
    .busy > .learn { order: 1; }
    .busy > section:not(.mine) { order: 2; }
}
@media (max-width: 56rem) {
    li { grid-template-columns: minmax(0, 1fr) auto; gap: 0 1rem; padding-bottom: 1.1rem; }
    .mini { grid-column: 1 / -1; min-height: 8.5rem; }
    .what { padding: 1rem 0 0 1.2rem; }
    .time { padding: 1rem 1.2rem 0 0; }
}
@media (max-width: 40rem) {
    /* What waits for the player comes before the buttons that start something new. */
    main:has(.mine li) { display: flex; flex-direction: column; }
    main:has(.mine li) > * { order: 3; }
    main:has(.mine li) > :is(.mine, .told) { order: 1; }
    main:has(.mine li) > form { order: 2; margin-top: 1.4rem; }
    main:has(.mine li) .head { display: contents; }
    main:has(.mine li) .head .ways { order: 2; margin-top: 1.4rem; }
    .head .ways { width: 100%; }
    .head .ways button { flex: 1; padding-inline: 0.6rem; }
    form, .options > div { grid-template-columns: minmax(0, 1fr); }
    li { grid-template-columns: minmax(0, 1fr); }
    .what { padding-right: 1.2rem; }
    .time { padding: 0.8rem 1.2rem 0; }
    .time svg { width: 3rem; }
    /* With several games, each takes less of the screen. */
    .compact ul { gap: 0.8rem; }
    .compact li { grid-template-columns: 6.2rem minmax(0, 1fr); gap: 0; padding-bottom: 0; }
    .compact .mini { grid-column: 1; grid-row: 1 / 3; min-height: 7rem; }
    .compact .what { padding: 0.7rem 0.9rem 0.6rem; }
    .compact h3 { font-size: 1.25rem; }
    .compact .time { padding: 0 0.9rem 0.7rem; }
    .compact .time svg { display: none; }
    .compact .time strong { display: inline; font-size: 1rem; }
    .compact .time .note { margin-left: 0.5rem; }
}
</style>
