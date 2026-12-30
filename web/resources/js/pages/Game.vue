<script setup lang="ts">
import { Head, Link, router, useHttp, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { builds, isComplete, powers, type Order, type Report, type State } from '../board.ts';
import Chat, { type Chat as ChatRow, type Intercepts, type Thread } from '../Chat.vue';
import Dial from '../Dial.vue';
import { useDrafting } from '../drafting.ts';
import { echo } from '../echo.ts';
import Emblem from '../Emblem.vue';
import { sights, standing, type After } from '../explain.ts';
import FeedbackForm from '../FeedbackForm.vue';
import { useLive } from '../live.ts';
import OrdersForm from '../OrdersForm.vue';
import Results from '../Results.vue';
import { play } from '../sound.ts';
import Seal from '../Seal.vue';
import Story from '../Story.vue';
import Tally from '../Tally.vue';
import { left, when } from '../time.ts';
import TopBar from '../TopBar.vue';
import { handOver, picture } from '../picture.ts';
import WorldMap from '../WorldMap.vue';
import Years from '../Years.vue';

interface Seat { id: number; power: string | null; player: string | null; computer: boolean; mine: boolean; open: boolean; alive: boolean }
const props = defineProps<{
    game: {
        id: number; name: string; status: 'lobby' | 'active' | 'won' | 'drawn' | 'ended'; orderHours: number; adjustHours: number; winner: string | null; sharers: string[] | null; anonymous: boolean; reliable: boolean; press: 'all' | 'public' | 'none'; inviteUrl: string | null;
        lastYear: number | null; computers: boolean; practice: boolean; isHost: boolean; rematch: { id: number; status: string; seats_count: number } | null;
    };
    seats: Seat[];
    phase: { id: number; number: number; label: string; state: State; results: Report[] | null; after: After | null; waiting: number; deadline: string; open: boolean } | null;
    history: { number: number; label: string }[];
    years: { year: number | null; centers: Record<string, number> }[];
    unseen: number[];
    mine: { power: string; decides: boolean; orders: Order[] | null; ready: boolean; version: string; canVote: boolean; voted: boolean; drawProposed: boolean } | null;
    chats: ChatRow[] | null;
    canWrite: boolean;
    intercepts: Intercepts | null;
    chatting: boolean;
    thread: Thread | null;
}>();
const page = usePage<{ errors: Record<string, string>; user: { id: number } }>();
const unread = computed(() => (props.chats ?? []).reduce((sum, c) => sum + (c.muted ? 0 : c.unread), 0));
/** The request never arrived, so the page has to say so itself. */
const lost = ref('');
const error = computed(() => Object.values(page.props.errors)[0] ?? (lost.value || undefined));
const seat = computed(() => props.seats.find((s) => s.mine));
const centers = computed(() => props.phase?.after?.centers ?? props.phase?.state.centers ?? {});
const count = (power: string) => Object.values(centers.value).filter((p) => p === power).length;
const ranked = computed(() => [...props.seats].sort((a, b) => (a.power && b.power ? count(b.power) - count(a.power) : 0)));

// ---- drafting ----
const { orders, selected, highlighted, hint, warned, pick, actions, act, reset: redraft } = useDrafting(() =>
    props.mine?.decides ? { state: props.phase!.state, power: props.mine.power, saved: props.mine.orders, open: !props.mine.ready } : null);
const savedAs = ref('');
/** What the player started from in this window. */
let untouched = '';
const busy = ref(false);
// Unsaved orders are kept in this tab: an installed app may open a link, such as the rules, in place of the game.
const draftKey = () => `draft-${props.phase?.id}-${props.mine?.power}`;
const reset = () => {
    redraft();
    untouched = JSON.stringify(orders.value);
    savedAs.value = props.mine?.orders ? JSON.stringify(orders.value) : '';
    const kept = props.mine?.decides && !props.mine.ready ? sessionStorage.getItem(draftKey()) : null;
    if (kept) orders.value = JSON.parse(kept);
};
// Only a new phase replaces the draft: a live update must not undo what the player is writing.
watch(() => [props.phase?.id, props.mine?.power, props.mine?.decides], reset, { immediate: true });
/** Orders saved in another window or on another device. Sealed ones are what counts, and otherwise a draft that was worked on here stays. */
watch(() => [props.phase?.id, props.mine?.version] as const, ([id, version], [before, old]) => {
    if (busy.value || id !== before || version === old || old === undefined || !props.mine?.decides) return;
    if (props.mine.ready || JSON.stringify(orders.value) === untouched) { sessionStorage.removeItem(draftKey()); reset(); }
});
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
    lost.value = '';
    router.put(`/phases/${props.phase!.id}/orders`, { orders: JSON.parse(sent), ready, over: props.mine!.version }, {
        preserveScroll: true,
        onSuccess: () => { savedAs.value = untouched = sent; selected.value = null; if (ready) play('seal'); },
        onNetworkError: () => { lost.value = `${ready ? 'Not sealed' : 'Not saved'}. Check your connection and try again.`; return false; },
        onFinish: () => { busy.value = false; },
    });
}

/** For the map without the pad: what has been ordered so far. */
const sealing = computed(() => {
    if (!props.mine?.decides || props.mine.ready) return undefined;
    const { phase } = props.phase!.state;
    const owed = phase === 'builds' ? builds(props.phase!.state, props.mine.power).owed : 0;
    const given = orders.value.filter((o) => o.action !== 'hold' && isComplete(o)).length;
    return {
        text: phase === 'builds' ? `${given} of ${Math.abs(owed)} chosen` : `${given} of ${orders.value.length} ${phase === 'orders' ? 'have orders' : 'decided'}`,
        label: 'Seal orders',
        off: busy.value || !orders.value.every(isComplete) || (owed < 0 && orders.value.length < -owed),
    };
});

// ---- trying things out: any unit on the board, nothing saved ----
const trying = ref(false);
interface Tried { results: Report[]; after: After; next: { state: State; from: string } | null }
const tried = ref<Tried | null>(null);
/** A later turn, once the player follows an idea further. */
const ahead = ref<Tried['next']>(null);
const board = computed(() => ahead.value?.state ?? props.phase!.state);
const lab = useDrafting(() => (props.phase?.open && props.phase.state.phase === 'orders' ? { state: board.value, power: '*', saved: null, open: trying.value && !tried.value } : null));
const attempt = useHttp<{ orders: Order[]; from: string | null }, Tried>({ orders: [], from: null });
const labError = ref('');
let begun = false;
/** The earlier turns of this idea, as they were tried. */
interface Step { ahead: Tried['next']; orders: Order[]; tried: Tried | null }
const past = ref<Step[]>([]);
/** Turns the player stepped back from. They still fit for as long as the turn before them comes out the same. */
const later = ref<Step[]>([]);
const present = (): Step => ({ ahead: ahead.value, orders: lab.orders.value, tried: tried.value });
function put(step: Step) {
    ahead.value = step.ahead;
    tried.value = step.tried;
    lab.reset();
    lab.orders.value = step.orders;
}
/** The orders of the turn that is really open. Only those can be used. */
const firstIdea = computed(() => past.value[0]?.orders ?? lab.orders.value);
const usable = computed(() => !!props.mine?.decides && !props.mine.ready && firstIdea.value.some((o) => o.action !== 'hold' && isComplete(o) && orders.value.some((mine) => mine.at === o.at)));
const labTitle = useTemplateRef('labTitle');
const labLink = useTemplateRef('labLink');
/** The button that was pressed is gone, so the keyboard goes on from the title, or from the way in. */
const land = async () => { await nextTick(); (trying.value ? labTitle : labLink).value?.focus({ preventScroll: true }); pad.value?.scrollTo(0, trying.value ? 0 : pad.value.scrollTop); };
/** Ideas stay until the phase is over. They start from what the player has in mind already. */
function openLab(on: boolean) {
    trying.value = on;
    labError.value = '';
    if (on && !begun) restart();
    void land();
}
function restart() {
    begun = true;
    ahead.value = tried.value = null;
    past.value = []; later.value = [];
    lab.reset();
    lab.orders.value = lab.orders.value.map((o) => orders.value.find((mine) => mine.at === o.at) ?? o);
}
function goAhead() {
    past.value.push(present());
    const known = later.value.pop();
    const next = tried.value!.next;
    if (known && JSON.stringify(known.ahead?.state) === JSON.stringify(next?.state)) put(known);
    else {
        later.value = [];
        ahead.value = next;
        tried.value = null;
        lab.reset();
    }
    void land();
}
function goBack() {
    later.value.push(present());
    put(past.value.pop()!);
    void land();
}
/** Only the first turn can become real orders, and only the player's own units. */
function adopt() {
    orders.value = orders.value.map((o) => firstIdea.value.find((idea) => idea.at === o.at) ?? o);
    openLab(false);
}
const named = ({ season, year }: State) => `${season[0].toUpperCase()}${season.slice(1)} ${year}`;
/** The same on the map alone. */
const labStep = computed(() => {
    if (tried.value) return { text: 'This is how it would go', label: tried.value.next ? `On to ${named(tried.value.next.state)}` : '', off: false, stay: true };
    const given = lab.orders.value.filter((o) => o.action !== 'hold');
    return { text: `${given.length} ${given.length === 1 ? 'order' : 'orders'}`, label: 'See what would happen', off: attempt.processing || !given.length || !given.every(isComplete), stay: true };
});
const labFrame = computed(() => (tried.value ? [...new Set(tried.value.results.filter((r) => r.order.action !== 'hold').flatMap((r) => [r.order.at, r.order.to ?? r.order.at]))] : []));
async function experiment() {
    attempt.orders = lab.orders.value.filter((o) => o.action !== 'hold');
    attempt.from = ahead.value?.from ?? null;
    labError.value = '';
    try { tried.value = await attempt.post(`/games/${props.game.id}/try`); } catch { labError.value = 'That did not work. Try again in a moment.'; }
    lab.selected.value = null;
    if (tried.value) void land();
}
watch(() => props.phase?.id, () => { begun = false; ahead.value = tried.value = null; past.value = []; later.value = []; trying.value = false; });

// ---- which sheet is on top ----
const waiting = computed(() => props.mine?.drawProposed && props.mine.canVote && !props.mine.voted ? 1 : 0);
// Someone who is not playing has come to watch, or to take over an open seat.
const sheet = ref<'orders' | 'powers'>(!seat.value && props.seats.some((s) => s.open) ? 'powers' : 'orders');
function show(name: 'orders' | 'powers') {
    sheet.value = name;
    if (props.chatting) router.visit(`/games/${props.game.id}`, { preserveState: true, preserveScroll: true });
}
const turn = computed(() => { const { season, year, phase } = props.phase!.state; return `${season[0].toUpperCase()}${season.slice(1)} ${year}${phase === 'orders' || phase === 'finished' ? '' : ` ${phase}`}`; });

// ---- the turn that was resolved, and the way to the present ----
const map = useTemplateRef('map');
const pointed = ref<string | null>(null);
const last = computed(() => props.history.at(-1)?.number);
/** Still to be watched: this turn, and how many come after it. */
const news = computed(() => (props.phase && props.unseen.includes(props.phase.number) ? props.unseen.filter((n) => n >= props.phase!.number).length : 0));
const go = (number: number) => router.visit(number === last.value && !props.unseen.length ? `/games/${props.game.id}` : `/games/${props.game.id}/${number}`, { preserveState: true, preserveScroll: true });
const seen = (upTo: number) => { sheet.value = 'orders'; router.put(`/games/${props.game.id}/seen`, { up_to: upTo }, { preserveState: true, preserveScroll: true }); };
const label = (number: number) => props.history.find((h) => h.number === number)?.label.replace(', orders', '').replace(',', '') ?? '';
/** What is worth looking at while a turn plays. */
const frame = computed(() => (news.value && seat.value?.power && props.phase?.results ? sights(seat.value.power, props.phase.state, props.phase.results) : undefined));
/** The words wait for the map: reading how it ended spoils watching it. */
const hushed = ref(!!props.phase?.after);
const pad = useTemplateRef('pad');
const title = useTemplateRef('title');
// A turn that opens while the player looks on is still the same phase, now with results.
watch(() => `${props.phase?.id} ${!!props.phase?.results}`, async () => {
    pointed.value = null;
    hushed.value = !!props.phase?.after;
    if (news.value) play('open');
    await nextTick();
    pad.value?.scrollTo(0, 0);
    if (news.value) title.value?.focus({ preventScroll: true });
});
onMounted(() => { if (news.value) play('open'); });

/** Watching the whole game, turn after turn. */
const touring = ref(false);
const pace = 900;
let next = 0;
function settled() {
    hushed.value = false;
    if (!touring.value) return;
    next = window.setTimeout(() => {
        if (!touring.value) return;
        if (props.phase!.number < last.value!) go(props.phase!.number + 1);
        else touring.value = false;
    }, pace);
}
function tour() { touring.value = true; go(1); }
watch(() => props.phase?.id, () => { if (touring.value && !props.phase?.after) settled(); });

// ---- time and live updates ----
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval>;
const channel = `games.${props.game.id}`;
const inbox = `users.${page.props.user.id}`;
const live = computed(() => props.game.status === 'active' || props.game.status === 'lobby');
useLive(() => live.value && !!props.phase?.open && Date.parse(props.phase.deadline) < Date.now());
onMounted(() => {
    clock = setInterval(() => { now.value = Date.now(); }, 15000);
    echo().private(channel).listen('.updated', () => router.reload());
    if (props.chats || seat.value) echo().private(inbox).listen('.message', () => router.reload({ only: ['chats', 'thread'] })).listen('.orders', () => router.reload());
});
onUnmounted(() => { clearInterval(clock); clearTimeout(next); echo().leave(channel); echo().leave(inbox); });

const post = (url: string) => router.post(url, {}, { preserveScroll: true });
const vote = (agree: boolean) => router.put(`/phases/${props.phase!.id}/draw`, { agree }, { preserveScroll: true });
const copied = ref(false);
const copy = async () => { await navigator.clipboard.writeText(props.game.inviteUrl!); copied.value = true; };
const sure = ref(false);
const reporting = ref(false);

// ---- the end ----
const names = new Intl.ListFormat('en-US');
/** 18 centers, and not just the most of them when time ran out. */
const outright = computed(() => !!props.game.winner && count(props.game.winner) >= 18);
const over = computed(() => !live.value && !!props.phase && props.phase.number === last.value);
const ended = computed(() => {
    const { status, winner } = props.game;
    if (status === 'won') return `${powers[winner!].name} ${outright.value ? 'won the game' : 'came out ahead'}`;
    if (status === 'ended') return !seat.value ? 'Nobody is left to play' : seat.value.alive ? `You gave up in ${props.phase!.state.year}` : `You were eliminated in ${props.phase!.state.year}`;
    return status === 'drawn' ? `A draw between ${victors.value.length > 3 ? `${['four', 'five', 'six', 'seven'][victors.value.length - 4]} powers` : names.format(victors.value.map((p) => powers[p].name))}` : '';
});
/** Whoever won or shares the draw, and nobody if the game just stopped. */
const victors = computed(() => (props.game.winner ? [props.game.winner] : props.game.status === 'drawn' ? (props.game.sharers ?? ranked.value.filter((s) => s.alive).map((s) => s.power!)) : []));
const bands = computed(() => victors.value.flatMap((p, i, all) => [`var(--${p}) ${(100 * i) / all.length}%`, `var(--${p}) ${(100 * (i + 1)) / all.length}%`]).join(', ') || 'var(--ink), var(--ink)');
/** One picture of how it ended, for the group chat. */
const painting = ref(false);
async function paint() {
    painting.value = true;
    try {
        await handOver(await picture(map.value!.drawing(), {
            title: ended.value, victors: victors.value, note: `${props.game.name}, ${turn.value}`,
            standings: ranked.value.map((s) => ({ power: s.power!, name: powers[s.power!].name, player: s.computer ? 'Computer' : (s.player ?? ''), centers: count(s.power!) })),
        }));
    } finally { painting.value = false; }
}
const fate = (s: Seat) => (props.game.winner === s.power ? (outright.value ? 'Won' : 'Led at the end') : !s.alive ? 'Eliminated' : props.game.status === 'drawn' && victors.value.includes(s.power!) ? 'Shares the draw' : 'Survived');
</script>

<template>
    <Head :title="game.name" />
    <TopBar :title="phase ? game.name : ''" />

    <main v-if="!phase" class="waiting pad">
        <h1>{{ game.name }}</h1>
        <p>{{ seats.length }} of 7 players have joined. The game starts by itself when the seventh does, and powers are dealt at random.</p>
        <p>Orders: {{ game.orderHours }} hours. Retreats and builds: {{ game.adjustHours }} hours. {{ game.lastYear ? `The game ends after ${game.lastYear}, and whoever has the most centers comes first.` : '' }}{{ game.reliable ? ' Only for players who rarely miss a turn or give up.' : '' }}{{ game.anonymous ? ' Names stay hidden until it is over.' : '' }}{{ game.press === 'public' ? ' Messages go to everyone at once.' : game.press === 'none' ? ' There are no messages during the game.' : '' }}</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <button v-if="!seat" class="main" @click="post(`/games/${game.id}/join`)">Join this game</button>
        <ol class="chairs">
            <li v-for="s in seats" :key="s.id"><Link v-if="s.player" :href="`/players/${encodeURIComponent(s.player)}`">{{ s.player }}</Link><template v-else>Taken</template><template v-if="s.mine"> (you)</template></li>
            <li v-for="n in 7 - seats.length" :key="n" class="empty">Empty seat</li>
        </ol>
        <div v-if="game.inviteUrl" class="invite">
            <label>Invite link <input :value="game.inviteUrl" readonly @focus="($event.target as HTMLInputElement).select()" /></label>
            <button type="button" @click="copy">{{ copied ? 'Copied' : 'Copy link' }}</button>
        </div>
        <div v-if="game.isHost" class="host">
            <p>Not enough people? The computer can play the {{ 7 - seats.length === 1 ? 'empty seat' : `${7 - seats.length} empty seats` }}. Computer players do not write or answer messages. Anyone can take over from them later.</p>
            <button type="button" @click="post(`/games/${game.id}/fill`)">Start now with {{ 7 - seats.length }} computer {{ seats.length === 6 ? 'player' : 'players' }}</button>
        </div>
        <p v-if="seat" class="go">
            <button v-if="!sure" type="button" class="link" @click="sure = true">{{ game.isHost ? 'Cancel this game' : 'Leave this game' }}</button>
            <template v-else>{{ game.isHost ? 'This closes the game for everyone.' : 'Your seat goes to someone else.' }} <button type="button" class="link" @click="post(`/games/${game.id}/leave`)">{{ game.isHost ? 'Cancel the game' : 'Leave' }}</button> <button type="button" class="link" @click="sure = false">Stay</button></template>
        </p>
    </main>

    <main v-else class="table" :class="{ chatting, reading: chatting && thread }">
        <section class="board" aria-label="Map">
            <WorldMap
                v-if="trying" key="lab" :units="board.units" :centers="board.centers" :orders="lab.orders.value" :results="tried?.results" :after="tried?.after"
                :selected="lab.selected.value" :targets="lab.highlighted.value" :hint="lab.hint.value" :actions="lab.actions.value" :pointed :frame="labFrame" :focus="standing(seat?.power, board)" :seal="labStep" @pick="lab.pick" @act="lab.act" @seal="tried ? goAhead() : experiment()"
            />
            <WorldMap
                v-else :key="game.id" ref="map" :units="phase.state.units" :dislodged="phase.state.phase === 'retreats' ? phase.state.dislodged : []" :centers="phase.state.centers" :orders="mine ? orders : []" :results="phase.results" :after="phase.after"
                :selected :targets="highlighted" :hint :actions :pointed :frame :focus="over ? 'world' : standing(seat?.power, phase.state)" :skips="touring ? 'always' : 'phone'" :seal="sealing" @pick="pick" @act="act" @seal="save(true)" @settled="settled"
            />
        </section>
        <aside ref="pad" class="pad">
            <nav class="tabs" aria-label="Game">
                <button type="button" :aria-current="!chatting && sheet === 'orders' ? 'page' : undefined" @click="show('orders')">Orders</button>
                <Link v-if="chats && !game.practice" :href="`/games/${game.id}/messages`" preserve-state preserve-scroll :aria-current="chatting ? 'page' : undefined">Messages<b v-if="unread">{{ unread }}<span class="hidden"> new</span></b></Link>
                <button type="button" :aria-current="!chatting && sheet === 'powers' ? 'page' : undefined" @click="show('powers')">Powers<b v-if="waiting">{{ waiting }}<span class="hidden"> waiting for you</span></b></button>
            </nav>
            <template v-if="chatting && chats">
                <p v-if="unseen.length" class="opened"><b>{{ label(unseen[0]) }} was opened.</b> <Link :href="`/games/${game.id}`" preserve-state preserve-scroll>See what happened</Link></p>
                <Chat :game-id="game.id" :chats :thread :can-write="canWrite" :press="game.press" :intercepts="intercepts!" :seats :history />
            </template>

            <template v-else-if="sheet === 'orders' && trying">
                <header><div><h1 ref="labTitle" tabindex="-1">{{ ahead ? `What if: ${named(board)}` : 'Try it out' }}</h1><p class="note">{{ ahead ? 'One turn further, if it went as you tried it. Retreats and builds are filled in for you.' : 'Give orders to any unit and see how they work out. Nothing is saved, and nobody is told.' }}</p></div></header>
                <template v-if="tried">
                    <div class="step">
                        <button v-if="tried.next" type="button" class="main" @click="goAhead">On to {{ named(tried.next.state) }}</button>
                        <button type="button" @click="tried = null; land()">Change the orders</button>
                    </div>
                    <Results v-model:pointed="pointed" :results="tried.results" brief :mine="seat?.power" :before="board" />
                </template>
                <template v-else>
                    <p class="note lead tell" :class="{ warned: lab.warned.value }">{{ lab.hint.value }}</p>
                    <p v-if="labError" class="error lead" role="alert">{{ labError }}</p>
                    <OrdersForm v-model:orders="lab.orders.value" v-model:selected="lab.selected.value" :state="board" power="*" :ready="false" :saved="false" dirty :busy="attempt.processing" @save="experiment" />
                </template>
                <div class="step">
                    <button v-if="usable" type="button" @click="adopt">Use my {{ ahead ? `${named(phase.state)} ` : '' }}orders</button>
                    <button v-if="past.length" type="button" @click="goBack">One turn back, to {{ named(past.at(-1)!.ahead?.state ?? phase.state) }}</button>
                </div>
                <p class="note lead ways"><button type="button" class="link" @click="openLab(false)">Close and return to the game</button><button type="button" class="link" @click="restart">Start over</button></p>
            </template>

            <template v-else-if="sheet === 'orders'">
                <header v-if="over" class="finale" :class="{ shared: victors.length > 1 }" :style="{ '--band': bands }">
                    <Seal class="stamp" />
                    <div>
                        <div class="marks"><Emblem v-for="p in victors" :key="p" :power="p" /></div>
                        <h1>{{ ended }}</h1>
                        <p class="note">{{ turn }}{{ game.winner && !outright ? `. The last year was over, and ${count(game.winner)} centers were the most.` : '' }}</p>
                    </div>
                </header>
                <header v-else>
                    <Dial v-if="phase.open && !game.practice" class="dial" :deadline="phase.deadline" :hours="phase.state.phase === 'orders' ? game.orderHours : game.adjustHours" :now />
                    <div>
                        <h1 ref="title" tabindex="-1">{{ turn }}</h1>
                        <p v-if="phase.open && game.practice" class="note">Practice. The turn opens as soon as you seal.</p>
                        <p v-else-if="phase.open" class="note">{{ left(phase.deadline, now) ? `Due in ${left(phase.deadline, now)}, ${when(phase.deadline)}` : 'All orders are being opened now' }}</p>
                        <p v-else class="note">{{ news ? 'All orders are open' : 'How it was played' }}</p>
                    </div>
                </header>

                <template v-if="over">
                    <div class="step">
                        <button type="button" @click="touring ? (touring = false) : tour()">{{ touring ? 'Stop' : 'Watch the whole game' }}</button>
                        <button v-if="seat && !game.practice" type="button" class="main" @click="post(`/games/${game.id}/rematch`)">{{ game.rematch ? 'Join the rematch' : 'Play again together' }}</button>
                        <button v-else-if="seat" type="button" class="main" @click="router.post('/practice')">Practice again</button>
                        <button type="button" :disabled="painting" @click="paint">Save a picture</button>
                    </div>
                    <p v-if="game.rematch?.status === 'lobby'" class="note lead">{{ game.rematch.seats_count }} of 7 are in the next game already.</p>
                    <section>
                        <table>
                            <thead><tr><th>Power</th><th>Player</th><th class="n">Centers</th></tr></thead>
                            <tbody><tr v-for="s in ranked" :key="s.id"><td><Emblem :power="s.power!" />{{ powers[s.power!].name }}<small>{{ fate(s) }}</small></td><td>{{ s.mine ? 'You' : s.player }}</td><td class="n">{{ count(s.power!) }}</td></tr></tbody>
                        </table>
                        <Years :years />
                    </section>
                </template>

                <template v-if="mine?.decides">
                    <p v-if="hint" class="note lead tell" :class="{ warned }" aria-live="polite">{{ hint }}</p>
                    <OrdersForm v-model:orders="orders" v-model:selected="selected" :state="phase.state" :power="mine.power" :ready="mine.ready" :saved="!!mine.orders" :lesson="game.practice" :dirty :busy :error @save="save" @find="(at) => map?.find(at)" />
                </template>
                <p v-else-if="mine" class="lead">{{ powers[mine.power].name }} has nothing to decide in this phase.</p>
                <p v-else-if="error" class="error lead" role="alert">{{ error }}</p>
                <p v-if="phase.open && !game.practice && phase.waiting" class="note lead">Waiting for {{ phase.waiting - Number(mine?.decides && !mine.ready) === 0 ? 'you alone' : `${phase.waiting - Number(mine?.decides && !mine.ready)} ${mine?.decides && !mine.ready ? (phase.waiting === 2 ? 'other' : 'others') : 'more'} to seal` }}.</p>
                <p v-if="phase.open && !phase.waiting" class="note lead" role="status">Everyone has sealed. The orders are being opened now.</p>
                <p v-if="phase.open && phase.waiting && phase.state.phase === 'orders'" class="note lead"><button ref="labLink" type="button" class="link" @click="openLab(true)">Try out ideas</button> on this board first, with any unit.</p>

                <template v-if="touring">
                    <Tally :centers="hushed || !phase.after ? phase.state.centers : phase.after.centers" />
                    <div class="step"><button type="button" class="main" @click="touring = false">Stop</button><button v-if="hushed && phase.after" type="button" @click="map?.finish()">Skip this turn</button></div>
                </template>
                <template v-if="phase.results && !touring">
                    <Story v-if="seat?.power" class="later" :class="{ hushed }" v-model:pointed="pointed" :power="seat.power" :before="phase.state" :results="phase.results" :after="phase.after" />
                    <div class="step">
                        <button v-if="news" type="button" class="main" @click="seen(phase.number)">Continue{{ phase.number < last! ? ` to ${label(phase.number + 1)}` : '' }}</button>
                        <button v-if="news > 1" type="button" @click="seen(last!)">Skip to now</button>
                        <button v-if="hushed && phase.after" type="button" :class="{ narrow: !touring }" @click="map?.finish()">Skip</button>
                        <button v-if="phase.after && !touring" type="button" @click="map?.play()">Play it again</button>
                    </div>
                    <Results class="later" :class="{ hushed }" v-model:pointed="pointed" :results="phase.results" :mine="seat?.power" :before="phase.state" />
                </template>

                <nav v-if="history.length > 1" class="turns" aria-label="Turns">
                    <button v-if="phase.number > 1" type="button" @click="go(phase.number - 1)">{{ phase.number === last ? 'See last turn' : 'Earlier' }}</button>
                    <select aria-label="Go to turn" :value="phase.number" @change="go(Number(($event.target as HTMLSelectElement).value))">
                        <option v-for="h in history" :key="h.number" :value="h.number">{{ h.label }}</option>
                    </select>
                    <button v-if="phase.number < last!" type="button" @click="go(phase.number + 1)">Later</button>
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
                                <tr :class="{ dead: !s.alive }">
                                    <td><Emblem :power="s.power!" />{{ powers[s.power!].name }}</td>
                                    <td><template v-if="s.mine">You</template><template v-else-if="s.computer">Computer</template><template v-else><Link v-if="s.player" :href="`/players/${encodeURIComponent(s.player)}`">{{ s.player }}</Link><span v-else class="note">Hidden</span><Link v-if="canWrite && s.alive && game.press === 'all'" class="write" :href="`/games/${game.id}/messages?to=${s.id}`" preserve-state preserve-scroll :aria-label="`Write to ${powers[s.power!].name}`">Write</Link></template></td>
                                    <td class="n">{{ count(s.power!) }}</td>
                                </tr>
                                <tr v-if="s.open && game.status === 'active'"><td colspan="3" class="vacant">
                                    <p>This player has stopped sending orders, so the seat is open.{{ game.computers ? ' The computer plays it until someone takes it.' : '' }}</p>
                                    <button v-if="!seat" type="button" @click="post(`/seats/${s.id}/take`)">Take this seat</button>
                                </td></tr>
                                <tr v-else-if="s.computer && !seat && s.alive && game.status === 'active'"><td colspan="3" class="vacant"><button type="button" @click="post(`/seats/${s.id}/take`)">Take over from the computer</button></td></tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="note">18 centers after an autumn turn win the game. {{ game.lastYear ? `If nobody has them after ${game.lastYear}, whoever has the most comes first.` : '' }} Three years in a row without a center changing hands are a draw.</p>
                </section>

                <section v-if="years.length > 1">
                    <h2>Centers, year by year</h2>
                    <Years :years />
                </section>

                <section v-if="mine?.canVote">
                    <h2>Draw</h2>
                    <p v-if="mine.voted">You have voted for a draw. Votes are secret, and expire when this phase ends.</p>
                    <p v-else-if="mine.drawProposed">Someone has proposed a draw. It passes if every surviving player agrees before this phase ends.</p>
                    <p v-else>If every surviving player agrees in the same phase, the game ends and they share it. Computer players have no vote.</p>
                    <button v-if="mine.voted" type="button" @click="vote(false)">Withdraw my vote</button>
                    <button v-else type="button" @click="vote(true)">{{ mine.drawProposed ? 'Vote for the draw' : 'Propose a draw' }}</button>
                </section>

                <section v-if="game.inviteUrl && seats.some((s) => s.open || s.computer) && game.status === 'active' && !game.practice" class="invite">
                    <label>Link for a replacement <input :value="game.inviteUrl" readonly @focus="($event.target as HTMLInputElement).select()" /></label>
                    <button type="button" @click="copy">{{ copied ? 'Copied' : 'Copy link' }}</button>
                </section>

                <section v-if="seat && game.status === 'active'" class="last">
                    <p v-if="!seat.open"><button v-if="!sure" type="button" class="link" @click="sure = true">{{ game.practice ? 'End this practice game' : 'Give up my seat' }}</button>
                        <template v-else>{{ game.practice ? 'The game stops here.' : 'Someone else can take it at once. Until then you can come back by saving orders.' }} <button type="button" class="link" @click="post(`/games/${game.id}/resign`); sure = false">{{ game.practice ? 'End it' : 'Give it up' }}</button> <button type="button" class="link" @click="sure = false">Keep playing</button></template></p>
                    <p v-if="!game.practice"><button type="button" class="link" @click="reporting = !reporting">Report this game</button></p>
                    <FeedbackForm v-if="reporting" :game="game.id" />
                </section>
            </template>
        </aside>
    </main>
</template>

<style scoped>
.waiting { width: min(100% - 2rem, 36rem); margin: 1.5rem auto; padding: 1.9rem 1.6rem 1.6rem; }
.waiting h1 { margin-bottom: 0.75rem; }
.chairs { list-style: none; margin: 1rem 0; padding: 0; }
.chairs li { padding: 0.45rem 0; border-top: 1px solid var(--rule); }
.empty { color: var(--soft); }
.host { margin-top: 1.4rem; padding-top: 1.1rem; border-top: 1px solid var(--rule); }
.go { margin: 1.4rem 0 0; }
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
.step { display: flex; flex-wrap: wrap; gap: 0.6rem; padding: 0.3rem var(--gutter) 1rem; }
.narrow { display: none; }
@media (max-width: 40rem) { .narrow { display: block; } }
.ways { display: flex; gap: 1.2rem; }
.warned { color: var(--wax); font-weight: 500; }
h1:focus { outline: none; }
.table > aside > .finale { align-items: flex-start; padding: 1.4rem var(--gutter) 1.2rem; color: #fff; background: linear-gradient(rgb(0 0 0 / 0.16), rgb(0 0 0 / 0.16)), linear-gradient(90deg, var(--band)); margin-bottom: 1rem; }
.table > aside > .finale.shared { padding-top: 1.9rem; background: linear-gradient(90deg, var(--band)) top / 100% 0.55rem no-repeat, var(--deep); }
.finale > div { flex: 1; min-width: 0; }
.finale h1 { font-size: 2rem; }
.finale .note { margin-top: 0.5rem; color: #fff; }
.finale .marks { display: flex; gap: 0.35rem; font-size: 2.4rem; line-height: 1; margin-bottom: 0.7rem; }
.finale.shared .marks { font-size: 1.75rem; }
.finale .marks :deep(.emblem) { margin: 0; }
.finale .marks :deep(rect) { stroke: rgb(255 255 255 / 0.75); }
.stamp { order: 1; flex: none; width: 5rem; margin-right: -0.4rem; rotate: 9deg; filter: drop-shadow(0 2px 3px rgb(0 0 0 / 0.35)); }
.opened { margin: 0; padding: 0.7rem var(--gutter); background: var(--marked); }
.last p:last-child { margin: 0; }
.write { float: right; font-weight: 600; }
.dead td { color: var(--soft); text-decoration: line-through; }
td small { display: block; font-size: 0.86rem; font-weight: 400; color: var(--soft); }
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
