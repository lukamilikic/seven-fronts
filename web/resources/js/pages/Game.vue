<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { choose, describe, failed, isComplete, optionsFor, outcomeText, powers, provinces, targets, type Order, type Report, type State } from '../board.ts';
import Chat, { type Chat as ChatRow, type Thread } from '../Chat.vue';
import { echo } from '../echo.ts';
import OrdersForm from '../OrdersForm.vue';
import { left, when } from '../time.ts';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';

interface Seat { id: number; power: string | null; player: string; mine: boolean; open: boolean; alive: boolean; asked: boolean; requests: { id: number; player: string }[] }
const props = defineProps<{
    game: { id: number; name: string; status: 'lobby' | 'active' | 'won' | 'drawn'; orderHours: number; adjustHours: number; winner: string | null; isHost: boolean; inviteUrl: string | null };
    seats: Seat[];
    phase: { id: number; number: number; label: string; state: State; results: Report[] | null; deadline: string; open: boolean } | null;
    history: { number: number; label: string }[];
    mine: { power: string; decides: boolean; orders: Order[] | null; ready: boolean; canVote: boolean; voted: boolean; drawProposed: boolean } | null;
    chats: ChatRow[] | null;
    canWrite: boolean;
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
const fresh = (): Order[] => {
    const { state } = props.phase!;
    const saved = new Map((props.mine!.orders ?? []).map((o) => [o.at, o.action === 'support' ? { ...o, to: o.to ?? null } : o]));
    if (state.phase === 'builds') return [...saved.values()];
    const units = state.phase === 'retreats' ? (state.dislodged ?? []).filter((d) => d.options.length) : state.units;
    return units.filter((u) => u.power === props.mine!.power).map((u) => saved.get(u.at) ?? { at: u.at, action: state.phase === 'retreats' ? 'retreat' : 'hold' });
};
const orders = ref<Order[]>([]);
const selected = ref<string | null>(null);
const savedAs = ref('');
const busy = ref(false);
const reset = () => {
    selected.value = null;
    orders.value = props.mine?.decides ? fresh() : [];
    savedAs.value = props.mine?.orders ? JSON.stringify(orders.value) : '';
};
// Only a new phase replaces the draft: a live update must not undo what the player is writing.
watch(() => [props.phase?.id, props.mine?.power, props.mine?.decides], reset, { immediate: true });
const dirty = computed(() => JSON.stringify(orders.value) !== savedAs.value);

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

const editing = computed(() => !!props.mine?.decides && !props.mine.ready && props.phase!.state.phase === 'orders');
const draft = computed(() => orders.value.find((o) => o.at === selected.value));
const options = computed(() => {
    const unit = editing.value && props.phase!.state.units.find((u) => u.at === selected.value);
    return unit ? optionsFor(unit, props.phase!.state.units) : null;
});
const highlighted = computed(() => (draft.value && options.value ? targets(draft.value, options.value) : []));
function pick(id: string) {
    if (!editing.value) return;
    if (draft.value && options.value && highlighted.value.includes(id) && id !== selected.value) {
        const next = choose(draft.value, id, options.value);
        orders.value = orders.value.map((o) => (o.at === next.at ? next : o));
        if (isComplete(next)) selected.value = null;
    } else {
        selected.value = id !== selected.value && orders.value.some((o) => o.at === id) ? id : null;
    }
}
const hint = computed(() => {
    if (!editing.value) return '';
    if (!draft.value) return 'Pick one of your units on the map or in the list.';
    if (draft.value.action === 'support') return draft.value.from ? 'Now pick where that unit is going, or pick it again to support it holding.' : 'Pick the unit to support.';
    if (draft.value.action === 'convoy') return draft.value.from ? 'Now pick where the army lands.' : 'Pick the army to carry.';
    return 'Pick where to move, or change the order in the list.';
});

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
const byPower = computed(() => Object.keys(powers).map((power) => ({ power, reports: (props.phase?.results ?? []).filter((r) => r.order.power === power) })).filter((g) => g.reports.length));
const ended = computed(() => props.game.status === 'won' ? `${powers[props.game.winner!].name} won the game.` : props.game.status === 'drawn' ? 'The survivors agreed to a draw.' : '');
</script>

<template>
    <Head :title="game.name" />
    <TopBar />

    <main v-if="!phase" class="lobby">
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

    <main v-else class="game" :class="{ chatting }">
        <section class="board" aria-label="Map">
            <WorldMap
                :key="game.id" :units="phase.state.units" :dislodged="phase.state.phase === 'retreats' ? phase.state.dislodged : []" :centers :orders="mine ? orders : []" :results="phase.results" :selected :targets="highlighted"
                :focus="phase.state.units.find((u) => u.power === seat?.power)?.at" @pick="pick"
            />
        </section>
        <aside>
            <nav v-if="chats" class="tabs" aria-label="Game">
                <Link :href="`/games/${game.id}`" preserve-state preserve-scroll :aria-current="chatting ? undefined : 'page'">Orders</Link>
                <Link :href="`/games/${game.id}/messages`" preserve-state preserve-scroll :aria-current="chatting ? 'page' : undefined">Messages<b v-if="unread">{{ unread }} new</b></Link>
            </nav>
            <Chat v-if="chatting && chats" :game-id="game.id" :chats :thread :can-write="canWrite" :seats />
            <template v-else>
            <header>
                <h1>{{ game.name }}</h1>
                <p v-if="ended && phase.number === last"><strong>{{ ended }}</strong></p>
                <p v-else-if="phase.open"><strong>{{ phase.label }}</strong><br />Due {{ when(phase.deadline) }}, {{ left(phase.deadline, now) }}</p>
                <p v-else><strong>{{ phase.label }}</strong>, as it was played</p>
                <nav aria-label="Turns">
                    <Link v-if="phase.number > 1" class="button" :href="`/games/${game.id}/${phase.number - 1}`" preserve-scroll>Earlier</Link>
                    <select aria-label="Go to turn" :value="phase.number" @change="router.visit(`/games/${game.id}/${($event.target as HTMLSelectElement).value}`)">
                        <option v-for="h in history" :key="h.number" :value="h.number">{{ h.label }}</option>
                    </select>
                    <Link v-if="phase.number < last!" class="button" :href="phase.number + 1 === last ? `/games/${game.id}` : `/games/${game.id}/${phase.number + 1}`" preserve-scroll>Later</Link>
                </nav>
            </header>

            <section v-if="mine">
                <h2><i :style="{ background: `var(--${mine.power})` }" />Your power: {{ powers[mine.power].name }}</h2>
                <template v-if="mine.decides">
                    <p v-if="hint" class="note">{{ hint }}</p>
                    <OrdersForm v-model:orders="orders" v-model:selected="selected" :state="phase.state" :power="mine.power" :ready="mine.ready" :saved="!!mine.orders" :dirty :busy :error @save="save" />
                </template>
                <p v-else>You have nothing to decide in this phase.</p>
            </section>
            <p v-else-if="error" class="error" role="alert">{{ error }}</p>

            <section v-if="phase.results">
                <h2>What happened</h2>
                <p v-if="!byPower.length">No orders were needed.</p>
                <details v-for="g in byPower" :key="g.power" :open="g.power === seat?.power || byPower.length < 3">
                    <summary><i :style="{ background: `var(--${g.power})` }" />{{ powers[g.power].name }}</summary>
                    <ul class="results">
                        <li v-for="(r, i) in g.reports" :key="i" :class="{ bad: failed(r) || r.dislodged }"><span>{{ provinces[r.order.at]?.name ?? r.order.at }}: {{ describe(r.order) }}</span><b>{{ outcomeText(r) }}</b></li>
                    </ul>
                </details>
            </section>

            <section>
                <h2>Powers</h2>
                <table>
                    <thead><tr><th>Power</th><th>Player</th><th class="n">Centers</th></tr></thead>
                    <tbody>
                        <template v-for="s in ranked" :key="s.id">
                            <tr>
                                <td><i :style="{ background: `var(--${s.power})` }" />{{ powers[s.power!].name }}</td>
                                <td>{{ s.player }}</td>
                                <td class="n">{{ count(s.power!) }}</td>
                            </tr>
                            <tr v-if="s.open && game.status === 'active'"><td colspan="3" class="vacant">
                                <p>This player has stopped sending orders, so the seat is open.</p>
                                <button v-if="!seat && !s.asked" type="button" @click="post(`/seats/${s.id}/requests`)">Ask to take over</button>
                                <p v-if="s.asked">You have asked for this seat. The host decides.</p>
                                <button v-for="r in s.requests" :key="r.id" type="button" @click="post(`/requests/${r.id}/approve`)">Give the seat to {{ r.player }}</button>
                            </td></tr>
                        </template>
                    </tbody>
                </table>
                <p class="note">18 centers after an autumn turn win the game. On the map, a dot marks a supply center, a dashed line joins two provinces across a gap, and a thick black line cannot be crossed.</p>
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
.lobby { max-width: 36rem; margin: 2rem auto; padding: 1.5rem; background: var(--paper); border-radius: 4px; }
.lobby h1 { margin-bottom: 0.75rem; }
.lobby ul { margin: 1rem 0; }
.lobby li { padding: 0.4rem 0; border-top: 1px solid var(--sea); }
.invite { display: flex; gap: 0.5rem; align-items: end; }
.invite label { flex: 1; }
.game { display: grid; grid-template-columns: minmax(0, 1fr) 24rem; align-items: start; }
aside { background: var(--paper); height: calc(100dvh - 3.9rem); overflow-y: auto; }
aside > :is(header, section, p) { padding: 1rem 1.1rem; border-bottom: 1px solid var(--line); }
.chatting aside { display: flex; flex-direction: column; }
.tabs { gap: 0; border-bottom: 1px solid var(--line); }
.tabs a { flex: 1; padding: 0.7rem 1.1rem; font-weight: 700; text-decoration: none; }
.tabs a:not([aria-current]) { background: color-mix(in oklab, var(--sea) 55%, var(--paper)); }
.tabs b { margin-left: 0.5rem; padding: 0.05rem 0.5rem; color: #fff; background: var(--seal); border-radius: 999px; }
aside h2 { margin-bottom: 0.5rem; }
nav { display: flex; gap: 0.4rem; }
nav select { margin: 0; flex: 1; min-width: 0; }
i { display: inline-block; width: 0.85em; height: 0.85em; margin-right: 0.45em; border-radius: 2px; vertical-align: -0.05em; }
table { width: 100%; border-collapse: collapse; margin-bottom: 0.6rem; }
th { text-align: left; font-weight: 500; }
td { padding: 0.3rem 0.4rem 0.3rem 0; border-top: 1px solid var(--sea); overflow-wrap: anywhere; }
.n { text-align: right; font-variant-numeric: tabular-nums; }
.vacant { background: color-mix(in oklab, var(--pick) 30%, var(--paper)); padding: 0.6rem; }
.vacant p { margin-bottom: 0.4rem; }
summary { padding: 0.35rem 0; font-weight: 700; cursor: pointer; }
.results li { display: flex; justify-content: space-between; gap: 1rem; padding: 0.25rem 0 0.25rem 1.2rem; }
.results b { font-weight: 500; text-align: right; }
.results .bad b { color: var(--seal); }
@media (max-width: 56rem) {
    .game { grid-template-columns: minmax(0, 1fr); }
    aside { height: auto; }
    .chatting .board { display: none; }
    .chatting aside { height: calc(100dvh - 3.9rem); }
    .board :deep(.scroll) { max-height: 52dvh; }
}
</style>
