<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { isComplete, powers, type Order, type Report, type State } from '../board.ts';
import Chat, { type Chat as ChatRow, type Intercepts, type Thread } from '../Chat.vue';
import Dial from '../Dial.vue';
import { useDrafting } from '../drafting.ts';
import { echo } from '../echo.ts';
import OrdersForm from '../OrdersForm.vue';
import Results from '../Results.vue';
import { left, when } from '../time.ts';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';

interface Seat { id: number; power: string | null; player: string; mine: boolean; open: boolean; alive: boolean }
const props = defineProps<{
    game: { id: number; name: string; status: 'lobby' | 'active' | 'won' | 'drawn'; orderHours: number; adjustHours: number; winner: string | null; inviteUrl: string | null };
    seats: Seat[];
    phase: { id: number; number: number; label: string; state: State; results: Report[] | null; deadline: string; open: boolean } | null;
    history: { number: number; label: string }[];
    mine: { power: string; decides: boolean; orders: Order[] | null; ready: boolean; canVote: boolean; voted: boolean; drawProposed: boolean } | null;
    chats: ChatRow[] | null;
    canWrite: boolean;
    intercepts: Intercepts | null;
    chatting: boolean;
    thread: Thread | null;
}>();
const page = usePage<{ errors: Record<string, string>; user: { id: number } }>();
const unread = computed(() => (props.chats ?? []).reduce((sum, c) => sum + (c.muted ? 0 : c.unread), 0));
const error = computed(() => Object.values(page.props.errors)[0]);
const seat = computed(() => props.seats.find((s) => s.mine));
const centers = computed(() => props.phase?.state.centers ?? {});
const count = (power: string) => Object.values(centers.value).filter((p) => p === power).length;
const ranked = computed(() => [...props.seats].sort((a, b) => (a.power && b.power ? count(b.power) - count(a.power) : 0)));

// ---- drafting ----
const { orders, selected, highlighted, hint, pick, reset: redraft } = useDrafting(() =>
    props.mine?.decides ? { state: props.phase!.state, power: props.mine.power, saved: props.mine.orders, open: !props.mine.ready } : null);
const savedAs = ref('');
const busy = ref(false);
// Unsaved orders are kept in this tab: an installed app may open a link, such as the rules, in place of the game.
const draftKey = () => `draft-${props.phase?.id}-${props.mine?.power}`;
const reset = () => {
    redraft();
    savedAs.value = props.mine?.orders ? JSON.stringify(orders.value) : '';
    const kept = props.mine?.decides && !props.mine.ready ? sessionStorage.getItem(draftKey()) : null;
    if (kept) orders.value = JSON.parse(kept);
};
// Only a new phase replaces the draft: a live update must not undo what the player is writing.
watch(() => [props.phase?.id, props.mine?.power, props.mine?.decides], reset, { immediate: true });
const dirty = computed(() => JSON.stringify(orders.value) !== savedAs.value);
watch([orders, dirty], () => {
    if (!props.mine?.decides) return;
    if (dirty.value) sessionStorage.setItem(draftKey(), JSON.stringify(orders.value));
    else sessionStorage.removeItem(draftKey());
});

function save(ready: boolean) {
    if (!orders.value.every(isComplete)) return;
    const sent = JSON.stringify(orders.value);
    busy.value = true;
    router.put(`/phases/${props.phase!.id}/orders`, { orders: JSON.parse(sent), ready }, {
        preserveScroll: true,
        onSuccess: () => { savedAs.value = sent; selected.value = null; },
        onFinish: () => { busy.value = false; },
    });
}

// ---- which sheet is on top ----
const waiting = computed(() => props.mine?.drawProposed && props.mine.canVote && !props.mine.voted ? 1 : 0);
// Someone who is not playing has come to watch, or to take over an open seat.
const sheet = ref<'orders' | 'powers'>(!seat.value && props.seats.some((s) => s.open) ? 'powers' : 'orders');
function show(name: 'orders' | 'powers') {
    sheet.value = name;
    if (props.chatting) router.visit(`/games/${props.game.id}`, { preserveState: true, preserveScroll: true });
}
const turn = computed(() => { const { season, year, phase } = props.phase!.state; return `${season[0].toUpperCase()}${season.slice(1)} ${year}${phase === 'orders' || phase === 'finished' ? '' : ` ${phase}`}`; });
const opening = computed(() => { const { phase } = props.phase!.state; return phase[0].toUpperCase() + phase.slice(1); });

// ---- time and live updates ----
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval>;
const channel = `games.${props.game.id}`;
const inbox = `users.${page.props.user.id}`;
onMounted(() => {
    clock = setInterval(() => { now.value = Date.now(); }, 15000);
    echo().private(channel).listen('.updated', () => router.reload());
    if (props.chats || seat.value) echo().private(inbox).listen('.message', () => router.reload({ only: ['chats', 'thread'] }));
});
onUnmounted(() => { clearInterval(clock); echo().leave(channel); echo().leave(inbox); });

const post = (url: string) => router.post(url, {}, { preserveScroll: true });
const vote = (agree: boolean) => router.put(`/phases/${props.phase!.id}/draw`, { agree }, { preserveScroll: true });
const copied = ref(false);
const copy = async () => { await navigator.clipboard.writeText(props.game.inviteUrl!); copied.value = true; };
const last = computed(() => props.history.at(-1)?.number);
const ended = computed(() => props.game.status === 'won' ? `${powers[props.game.winner!].name} won the game.` : props.game.status === 'drawn' ? 'The survivors agreed to a draw.' : '');
</script>

<template>
    <Head :title="game.name" />
    <TopBar :title="phase ? game.name : ''" />

    <main v-if="!phase" class="waiting pad">
        <h1>{{ game.name }}</h1>
        <p>{{ seats.length }} of 7 players have joined. The game starts by itself when the seventh does, and powers are dealt at random.</p>
        <p>Orders: {{ game.orderHours }} hours. Retreats and builds: {{ game.adjustHours }} hours.</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <button v-if="!seat" class="main" @click="post(`/games/${game.id}/join`)">Join this game</button>
        <ul><li v-for="s in seats" :key="s.id">{{ s.player }}<template v-if="s.mine"> (you)</template></li></ul>
        <div v-if="game.inviteUrl" class="invite">
            <label>Invite link <input :value="game.inviteUrl" readonly @focus="($event.target as HTMLInputElement).select()" /></label>
            <button type="button" @click="copy">{{ copied ? 'Copied' : 'Copy link' }}</button>
        </div>
    </main>

    <main v-else class="table" :class="{ chatting, reading: chatting && thread }">
        <section class="board" aria-label="Map">
            <WorldMap
                :key="game.id" :units="phase.state.units" :dislodged="phase.state.phase === 'retreats' ? phase.state.dislodged : []" :centers :orders="mine ? orders : []" :results="phase.results" :selected :targets="highlighted"
                :focus="[...(phase.state.dislodged ?? []), ...phase.state.units].find((u) => u.power === seat?.power)?.at" @pick="pick"
            />
        </section>
        <aside class="pad">
            <nav class="tabs" aria-label="Game">
                <button type="button" :aria-current="!chatting && sheet === 'orders' ? 'page' : undefined" @click="show('orders')">Orders</button>
                <Link v-if="chats" :href="`/games/${game.id}/messages`" preserve-state preserve-scroll :aria-current="chatting ? 'page' : undefined">Messages<b v-if="unread">{{ unread }}<span class="hidden"> new</span></b></Link>
                <button type="button" :aria-current="!chatting && sheet === 'powers' ? 'page' : undefined" @click="show('powers')">Powers<b v-if="waiting">{{ waiting }}<span class="hidden"> waiting for you</span></b></button>
            </nav>
            <Chat v-if="chatting && chats" :game-id="game.id" :chats :thread :can-write="canWrite" :intercepts="intercepts!" :seats />

            <template v-else-if="sheet === 'orders'">
                <header>
                    <Dial v-if="phase.open && !ended" class="dial" :deadline="phase.deadline" :hours="phase.state.phase === 'orders' ? game.orderHours : game.adjustHours" :now />
                    <div>
                        <h1>{{ turn }}</h1>
                        <p v-if="ended && phase.number === last"><strong>{{ ended }}</strong></p>
                        <p v-else-if="phase.open" class="note">{{ left(phase.deadline, now) ? `${opening} open in ${left(phase.deadline, now)}, ${when(phase.deadline)}` : `${opening} are being opened now` }}</p>
                        <p v-else class="note">{{ opening }} as they were played</p>
                    </div>
                </header>

                <template v-if="mine?.decides">
                    <p v-if="hint" class="note lead">{{ hint }}</p>
                    <OrdersForm v-model:orders="orders" v-model:selected="selected" :state="phase.state" :power="mine.power" :ready="mine.ready" :saved="!!mine.orders" :dirty :busy :error @save="save" />
                </template>
                <p v-else-if="mine" class="lead">{{ powers[mine.power].name }} has nothing to decide in this phase.</p>
                <p v-else-if="error" class="error lead" role="alert">{{ error }}</p>

                <Results v-if="phase.results" :results="phase.results" :mine="seat?.power" />

                <nav v-if="history.length > 1" class="turns" aria-label="Turns">
                    <Link v-if="phase.number > 1" class="button" :href="`/games/${game.id}/${phase.number - 1}`" preserve-scroll>Earlier</Link>
                    <select aria-label="Go to turn" :value="phase.number" @change="router.visit(`/games/${game.id}/${($event.target as HTMLSelectElement).value}`)">
                        <option v-for="h in history" :key="h.number" :value="h.number">{{ h.label }}</option>
                    </select>
                    <Link v-if="phase.number < last!" class="button" :href="phase.number + 1 === last ? `/games/${game.id}` : `/games/${game.id}/${phase.number + 1}`" preserve-scroll>Later</Link>
                </nav>
            </template>

            <template v-else>
                <section>
                    <h1>Powers</h1>
                    <p v-if="error" class="error" role="alert">{{ error }}</p>
                    <table>
                        <thead><tr><th>Power</th><th>Player</th><th class="n">Centers</th></tr></thead>
                        <tbody>
                            <template v-for="s in ranked" :key="s.id">
                                <tr>
                                    <td><i class="swatch" :style="{ background: `var(--${s.power})` }" />{{ powers[s.power!].name }}</td>
                                    <td>{{ s.mine ? 'You' : s.player }}</td>
                                    <td class="n">{{ count(s.power!) }}</td>
                                </tr>
                                <tr v-if="s.open && game.status === 'active'"><td colspan="3" class="vacant">
                                    <p>This player has stopped sending orders, so the seat is open.</p>
                                    <button v-if="!seat" type="button" @click="post(`/seats/${s.id}/take`)">Take this seat</button>
                                </td></tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="note">18 centers after an autumn turn win the game. On the map, a dot marks a supply center, a star marks one that a power started with and can build in, a dashed line joins two provinces across a gap, and a thick dark line cannot be crossed.</p>
                </section>

                <section v-if="mine?.canVote">
                    <h2>Draw</h2>
                    <p v-if="mine.voted">You have voted for a draw. Votes are secret, and expire when this phase ends.</p>
                    <p v-else-if="mine.drawProposed">Someone has proposed a draw. It passes if every surviving player agrees before this phase ends.</p>
                    <p v-else>If every surviving player agrees in the same phase, the game ends and they share it.</p>
                    <button v-if="mine.voted" type="button" @click="vote(false)">Withdraw my vote</button>
                    <button v-else type="button" @click="vote(true)">{{ mine.drawProposed ? 'Vote for the draw' : 'Propose a draw' }}</button>
                </section>

                <section v-if="game.inviteUrl && seats.some((s) => s.open) && game.status === 'active'" class="invite">
                    <label>Link for a replacement <input :value="game.inviteUrl" readonly @focus="($event.target as HTMLInputElement).select()" /></label>
                    <button type="button" @click="copy">{{ copied ? 'Copied' : 'Copy link' }}</button>
                </section>
            </template>
        </aside>
    </main>
</template>

<style scoped>
.waiting { width: min(100% - 2rem, 36rem); margin: 1.5rem auto; padding: 1.9rem 1.6rem 1.6rem; }
.waiting h1 { margin-bottom: 0.75rem; }
.waiting ul { margin: 1rem 0; }
.waiting li { padding: 0.45rem 0; border-top: 1px solid var(--rule); }
.invite { display: flex; gap: 0.5rem; align-items: end; }
.invite label { flex: 1; min-width: 0; }
.chatting aside { display: flex; flex-direction: column; height: calc(100% - 2.5rem); }
.tabs { display: flex; gap: 1.4rem; padding: 0.2rem var(--gutter) 0; }
.tabs > * { min-height: 0; padding: 0.6rem 0 0.45rem; border: 0; border-bottom: 3px solid transparent; border-radius: 0; font-weight: 600; text-decoration: none; color: var(--soft); }
.tabs > :hover:not(:disabled) { background: none; color: var(--ink); }
.tabs > [aria-current] { color: var(--ink); border-color: var(--ink); }
.tabs b { display: inline-block; min-width: 1.35rem; margin-left: 0.4rem; padding: 0 0.35rem; font-size: 0.8rem; line-height: 1.35rem; text-align: center; color: #fff; background: var(--wax); border-radius: 999px; }
.hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.dial { flex: none; width: 3.4rem; }
aside h2, aside section h1 { margin-bottom: 0.6rem; }
.turns { display: flex; gap: 0.5rem; padding: 0.9rem var(--gutter) 1.2rem; border-top: 1px solid var(--rule); }
.turns select { margin: 0; flex: 1; min-width: 0; }
table { width: 100%; border-collapse: collapse; margin-bottom: 0.9rem; }
th { text-align: left; font-weight: 500; color: var(--soft); }
td { padding: 0.45rem 0.4rem 0.45rem 0; border-top: 1px solid var(--rule); overflow-wrap: anywhere; }
td:first-child { font-weight: 600; }
.n { text-align: right; font-variant-numeric: tabular-nums; }
.vacant { padding: 0.7rem; font-weight: 400; background: var(--marked); }
.vacant p { margin-bottom: 0.4rem; }
/* Upright screens: the map on top, the pad below it. Phones stay so when the keyboard makes them look wide. */
@media (max-width: 40rem), (max-width: 56rem) and (orientation: portrait) {
    .chatting aside { height: auto; max-height: none; }
    .chatting { grid-template-rows: minmax(0, 1fr); }
    .chatting .board, .reading .tabs { display: none; }
    .chatting aside { margin: 0; }
    .reading aside { padding-top: 0; }
}
</style>
