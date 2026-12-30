<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { builds, isComplete, powers, the, type Order, type Report, type State } from '../board.ts';
import Chat, { type Chat as ChatRow, type Intercepts, type Thread } from '../Chat.vue';
import Dial from '../Dial.vue';
import { useDrafting } from '../drafting.ts';
import { useDrafts } from '../drafts.ts';
import { echo } from '../echo.ts';
import Emblem from '../Emblem.vue';
import { sights, standing, type After } from '../explain.ts';
import FeedbackForm from '../FeedbackForm.vue';
import { named, useIdeas } from '../ideas.ts';
import Briefing from '../Briefing.vue';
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

interface Seat { id: number; power: string | null; player: string | null; computer: boolean; mine: boolean; open: boolean; alive: boolean; rating: number | null; ratingChange: number | null }
const props = defineProps<{
    game: {
        id: number; name: string; status: 'lobby' | 'active' | 'won' | 'drawn' | 'ended'; orderHours: number; adjustHours: number; winner: string | null; sharers: string[] | null; anonymous: boolean; reliable: boolean; grace: boolean; reveal: boolean; rated: boolean; press: 'all' | 'public' | 'none'; inviteUrl: string | null;
        lastYear: number | null; computers: boolean; practice: boolean; isHost: boolean; rematch: { id: number; status: string; seats_count: number } | null;
    };
    seats: Seat[];
    phase: { id: number; number: number; label: string; state: State; results: Report[] | null; after: After | null; waiting: number; deadline: string; extraDays: number; lostMinutes: number; waitedFor: string[]; open: boolean } | null;
    history: { number: number; label: string }[];
    years: { year: number | null; centers: Record<string, number> }[];
    unseen: number[];
    newcomer: boolean;
    mine: { power: string; decides: boolean; orders: Order[] | null; ready: boolean; version: string; canVote: boolean; voted: boolean; drawProposed: boolean; time: { mine: boolean; for: number; of: number; more: boolean } } | null;
    chats: ChatRow[] | null;
    canWrite: boolean;
    intercepts: Intercepts | null;
    chatting: boolean;
    thread: Thread | null;
}>();
const page = usePage<{ errors: Record<string, string>; user: { id: number } }>();
const unread = computed(() => (props.chats ?? []).reduce((sum, c) => sum + (c.muted ? 0 : c.unread), 0));
const error = computed(() => Object.values(page.props.errors)[0] ?? (lost.value || undefined));
const names = new Intl.ListFormat('en-US');
const seat = computed(() => props.seats.find((s) => s.mine));
const centers = computed(() => props.phase?.after?.centers ?? props.phase?.state.centers ?? {});
const count = (power: string) => Object.values(centers.value).filter((p) => p === power).length;
const ranked = computed(() => [...props.seats].sort((a, b) => (a.power && b.power ? count(b.power) - count(a.power) : 0)));

// ---- drafting ----
const { orders, selected, highlighted, hint, warned, pick, idle, next, actions, act, reset: redraft } = useDrafting(() =>
    props.mine?.decides ? { state: props.phase!.state, power: props.mine.power, saved: props.mine.orders, open: !props.mine.ready } : null);
const { lost, busy, dirty, clash, theirs, ours, autosave, save, lastToSeal, asked, kept } = useDrafts({
    turn: () => props.phase, mine: () => props.mine, practice: props.game.practice, orders, redraft,
    send: (phase, body, quiet, answer) => router.put(`/phases/${phase}/orders`, { ...body, orders: JSON.parse(JSON.stringify(body.orders)) }, {
        ...(quiet ? { async: true, showProgress: false, preserveState: true, only: ['mine'] } : {}), preserveScroll: true,
        onSuccess: answer.saved, onError: (errors) => answer.refused(Object.values(errors)[0]), onNetworkError: () => { answer.offline(); return false; }, onFinish: answer.done,
    }),
    saved: (sealed) => { selected.value = null; if (sealed) play('seal'); },
});
const leaving = () => { if (document.visibilityState === 'hidden') autosave(); };
onMounted(() => { document.addEventListener('visibilitychange', leaving); window.addEventListener('online', autosave); });
onUnmounted(() => { autosave(); document.removeEventListener('visibilitychange', leaving); window.removeEventListener('online', autosave); });

/** For the map without the pad: what has been ordered so far. */
const sealing = computed(() => {
    if (!props.mine?.decides || props.mine.ready) return undefined;
    const { phase } = props.phase!.state;
    const owed = phase === 'builds' ? builds(props.phase!.state, props.mine.power).owed : 0;
    const given = orders.value.filter((o) => o.action !== 'hold' && isComplete(o)).length;
    return {
        text: phase === 'builds' ? `${given} of ${Math.abs(owed)} chosen` : `${given} of ${orders.value.length} ${phase === 'orders' ? 'have orders' : 'decided'}`,
        label: lastToSeal.value ? 'Seal and open the turn' : 'Seal orders',
        off: busy.value || !orders.value.every(isComplete) || (owed < 0 && orders.value.length < -owed),
    };
});

const pad = useTemplateRef<HTMLElement>('pad');

// ---- trying things out: any unit on the board, nothing saved ----
const { author, trying, tried, ahead, board, lab, attempt, labError, past, plan, usable, openLab, restart, study, goAhead, goBack, change, adopt, experiment, labStep, labFrame, labFocus } =
    useIdeas(props.game.id, () => props.phase, () => !!props.mine?.decides && !props.mine.ready, orders, pad);
/** Whoever may read a plan: one power, or everyone where that is the only way to write. */
const readers = computed(() => (props.game.practice || !props.canWrite || !props.phase?.open || props.game.press === 'none' ? [] : [
    ...(props.game.press === 'all' ? props.seats.filter((s) => !s.mine && !s.computer && s.alive).map((s) => ({ name: powers[s.power!].name, seats: [s.id] })) : []),
    { name: 'Everyone', seats: props.seats.filter((s) => !s.mine).map((s) => s.id) },
]));
const reader = ref<number[] | null>(null);
/** What the plan depends on, in the sender's words. */
const words = ref('');
const sendPlan = () => router.post(`/games/${props.game.id}/messages`, { seats: reader.value, plan: JSON.parse(JSON.stringify(plan.value)), body: words.value }, {
    preserveState: true, preserveScroll: true, onSuccess: () => { reader.value = null; words.value = ''; openLab(false); },
});
/** Straight to the open turn, even if there are others still to be watched. */
function showPlan(sent: Order[], by: string) {
    sheet.value = 'orders';
    router.visit(props.unseen.length ? `/games/${props.game.id}/${last.value}` : `/games/${props.game.id}`, { preserveState: true, preserveScroll: true, onSuccess: async () => { await nextTick(); study(sent, by); } });
}

// ---- which sheet is on top ----
const waiting = computed(() => Number(!!props.mine?.drawProposed && props.mine.canVote && !props.mine.voted) + Number(!!props.mine?.canVote && props.mine.time.for > 0 && !props.mine.time.mine));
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
let upcoming = 0;
function settled() {
    hushed.value = false;
    if (!touring.value) return;
    upcoming = window.setTimeout(() => {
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
    if (props.chats || seat.value) echo().private(inbox).listen('.message', () => router.reload({ only: ['chats', 'thread'] })).listen('.orders', () => router.reload({ only: ['mine', 'phase'] }));
});
onUnmounted(() => { clearInterval(clock); clearTimeout(upcoming); echo().leave(channel); echo().leave(inbox); });

const post = (url: string) => router.post(url, {}, { preserveScroll: true });
const vote = (agree: boolean) => router.put(`/phases/${props.phase!.id}/draw`, { agree }, { preserveScroll: true });
const voteTime = (agree: boolean) => router.put(`/phases/${props.phase!.id}/time`, { agree }, { preserveScroll: true });
const unitCount = (power: string) => (props.phase!.after?.units ?? props.phase!.state.units).filter((u) => u.power === power).length;
const signed = (n: number) => (n > 0 ? `+${n}` : `${n}`.replace('-', '−'));
/** Why the clock shows more than the host set. */
const moved = computed(() => {
    const { extraDays, lostMinutes, waitedFor } = props.phase!;
    return [
        waitedFor.length && `The game waits one more day for ${names.format(waitedFor.map((p) => powers[p].name))}, who had saved nothing.`,
        extraDays && `${extraDays} days were added, because everyone agreed.`,
        lostMinutes && `The site was down, so ${lostMinutes < 90 ? `${lostMinutes} minutes` : `${Math.round(lostMinutes / 60)} hours`} came back.`,
    ].filter(Boolean).join(' ');
});
const copied = ref(false);
const copy = async () => { await navigator.clipboard.writeText(props.game.inviteUrl!); copied.value = true; };
const sure = ref(false);
const reporting = ref(false);

// ---- the end ----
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
        await handOver(await map.value!.posed((drawing) => picture(drawing, {
            title: ended.value, victors: victors.value, note: `${props.game.name}, ${turn.value}`,
            standings: ranked.value.map((s) => ({ power: s.power!, name: powers[s.power!].name, player: s.computer ? 'Computer' : (s.player ?? ''), centers: count(s.power!) })),
        })));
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
        <p>Orders: {{ game.orderHours }} hours. Retreats and builds: {{ game.adjustHours }} hours. {{ game.lastYear ? `The game ends after ${game.lastYear}, and whoever has the most centers comes first.` : '' }}{{ game.reliable ? ' Only for players who rarely miss a turn or give up.' : '' }}{{ game.grace ? ' Once for each player, the game waits a day longer if they have saved nothing.' : '' }}{{ game.reveal ? ' When it is over, all private messages and intercepts are opened to everyone.' : '' }}{{ game.anonymous ? ' Names stay hidden until it is over.' : '' }}{{ game.press === 'public' ? ' Messages go to everyone at once.' : game.press === 'none' ? ' There are no messages during the game.' : '' }}</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <button v-if="!seat" class="main" @click="post(`/games/${game.id}/join`)">Join this game</button>
        <ol class="chairs">
            <li v-for="s in seats" :key="s.id"><Link v-if="s.player" :href="`/players/${encodeURIComponent(s.player)}`">{{ s.player }}</Link><template v-else>Taken</template><span v-if="s.rating" class="note"> {{ s.rating }}</span><template v-if="s.mine"> (you)</template></li>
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
                :selected="lab.selected.value" :targets="lab.highlighted.value" :hint="lab.hint.value" :actions="lab.actions.value" :pointed :frame="labFrame" :focus="labFocus ?? standing(seat?.power, board)" :seal="labStep" @pick="lab.pick" @act="lab.act" @seal="tried ? goAhead() : experiment()"
            />
            <WorldMap
                v-else :key="game.id" ref="map" :units="phase.state.units" :dislodged="phase.state.phase === 'retreats' ? phase.state.dislodged : []" :centers="phase.state.centers" :orders="mine ? orders : []" :results="phase.results" :after="phase.after"
                :selected :targets="highlighted" :hint :actions :pointed :frame :focus="over ? 'world' : standing(seat?.power, phase.state)" :skips="touring ? 'always' : 'phone'" :seal="sealing" :more="idle.length > 0" @next="next" @pick="pick" @act="act" @seal="save(true)" @settled="settled"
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
                <Chat :game-id="game.id" :chats :thread :can-write="canWrite" :press="game.press" :intercepts="intercepts!" :seats :history :phase="phase.open ? phase.number : null" :status="seat?.power && phase.open ? `You are ${the(seat.power)}${left(phase.deadline, now) ? `, ${left(phase.deadline, now)} left` : ''}` : ''" @plan="showPlan" />
            </template>

            <template v-else-if="sheet === 'orders' && trying">
                <header><div><h1 ref="labTitle" tabindex="-1">{{ ahead ? `What if: ${named(board)}` : author ? `${author}, ${named(board)}` : 'Try it out' }}</h1><p class="note">{{ ahead ? 'One turn further, if it went as you tried it. Retreats and builds are filled in for you.' : author ? 'See how it would work out, or change it. Nobody is told unless you send it back.' : 'Give orders to any unit and see how they work out. Nobody is told unless you send it to them.' }}</p></div></header>
                <template v-if="tried">
                    <div class="step">
                        <button v-if="tried.next" type="button" class="main" @click="goAhead">On to {{ named(tried.next.state) }}</button>
                        <button type="button" @click="change">Change the orders</button>
                    </div>
                    <Results v-model:pointed="pointed" :results="tried.results" brief :mine="seat?.power" :before="board" :after="tried.after" />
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
                <form v-if="readers.length && plan.length" class="send" @submit.prevent="sendPlan">
                    <label>Send this plan to <select v-model="reader" required><option :value="null" disabled>choose a power</option><option v-for="r in readers" :key="r.name" :value="r.seats">{{ r.name }}</option></select></label>
                    <label class="words">What it depends on, if anything <input v-model="words" maxlength="300" placeholder="Only if France goes north" /></label>
                    <button :disabled="!reader">Send</button>
                    <p class="note">They see these {{ ahead ? `${named(phase.state)} ` : '' }}orders on their map. It binds nobody.{{ game.press === 'all' ? ' It can be intercepted.' : '' }}</p>
                </form>
                <p v-if="error" class="error lead" role="alert">{{ error }}</p>
                <p class="note lead ways"><button type="button" class="link" @click="openLab(false)">Close and return to the game</button><button type="button" class="link" @click="restart()">Start over</button></p>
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
                        <p v-if="phase.open && moved" class="note">{{ moved }}</p>
                        <p v-if="!phase.open" class="note">{{ news ? 'All orders are open' : 'How it was played' }}</p>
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
                            <tbody><tr v-for="s in ranked" :key="s.id"><td><Emblem :power="s.power!" />{{ powers[s.power!].name }}<small>{{ fate(s) }}</small></td><td>{{ s.mine ? 'You' : s.player }}<small v-if="s.ratingChange !== null">{{ signed(s.ratingChange) }} rating</small></td><td class="n">{{ count(s.power!) }}</td></tr></tbody>
                        </table>
                        <Years :years />
                    </section>
                </template>

                <Briefing v-if="phase.number === 1 && mine" class="brief" :power="mine.power" :talks="game.press === 'all' && !game.practice" :open="newcomer" />
                <template v-if="mine?.decides">
                    <div v-if="clash" class="clash" role="alert">
                        <p><b>You saved other orders in another window or on another device.</b> Which ones count?</p>
                        <button type="button" class="main" @click="ours">Keep these</button><button type="button" @click="theirs">Use the other ones</button>
                    </div>
                    <p v-if="hint" class="note lead tell" :class="{ warned }" aria-live="polite">{{ hint }}</p>
                    <OrdersForm v-model:orders="orders" v-model:selected="selected" :state="phase.state" :power="mine.power" :ready="mine.ready" :saved="!!mine.orders" :lesson="game.practice" :dirty :busy :error :kept :last="lastToSeal" :asked :opening="!phase.waiting" @save="save" @wait="asked = false" @find="(at) => map?.find(at)" />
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
                    <Results class="later" :class="{ hushed }" v-model:pointed="pointed" :results="phase.results" :mine="seat?.power" :before="phase.state" :after="phase.after" />
                </template>

                <nav v-if="history.length > 1" class="turns" aria-label="Turns">
                    <button v-if="phase.number > 1" type="button" @click="go(phase.number - 1)">{{ phase.number === last ? 'See last turn' : 'Earlier' }}</button>
                    <select aria-label="Go to turn" :value="phase.number" @change="go(Number(($event.target as HTMLSelectElement).value))">
                        <option v-for="h in history" :key="h.number" :value="h.number">{{ label(h.number) }}</option>
                    </select>
                    <button v-if="phase.number < last!" type="button" @click="go(phase.number + 1)">Later</button>
                </nav>
            </template>

            <template v-else>
                <section>
                    <h1>Powers</h1>
                    <p v-if="error" class="error" role="alert">{{ error }}</p>
                    <table>
                        <thead><tr><th>Power</th><th>Player</th><th class="n">Centers</th><th class="n">Units</th></tr></thead>
                        <tbody>
                            <template v-for="s in ranked" :key="s.id">
                                <tr :class="{ dead: !s.alive }">
                                    <td><Emblem :power="s.power!" />{{ powers[s.power!].name }}</td>
                                    <td><template v-if="s.mine">You</template><template v-else-if="s.computer">Computer</template><template v-else><Link v-if="s.player" :href="`/players/${encodeURIComponent(s.player)}`">{{ s.player }}</Link><span v-else class="note">Hidden</span><small v-if="s.rating">{{ s.rating }} rating</small><Link v-if="canWrite && s.alive && game.press === 'all'" class="write" :href="`/games/${game.id}/messages?to=${s.id}`" preserve-state preserve-scroll :aria-label="`Write to ${powers[s.power!].name}`">Write</Link></template></td>
                                    <td class="n">{{ count(s.power!) }}</td>
                                    <td class="n">{{ unitCount(s.power!) }}<small v-if="count(s.power!) !== unitCount(s.power!)">{{ signed(count(s.power!) - unitCount(s.power!)) }}</small></td>
                                </tr>
                                <tr v-if="s.open && game.status === 'active'"><td colspan="4" class="vacant">
                                    <p>This player has stopped sending orders, so the seat is open.{{ game.computers ? ' The computer plays it until someone takes it.' : '' }}</p>
                                    <button v-if="!seat" type="button" @click="post(`/seats/${s.id}/take`)">Take this seat</button>
                                </td></tr>
                                <tr v-else-if="s.computer && !seat && s.alive && game.status === 'active'"><td colspan="4" class="vacant"><button type="button" @click="post(`/seats/${s.id}/take`)">Take over from the computer</button></td></tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="note">18 centers after an autumn turn win the game. {{ game.lastYear ? `If nobody has them after ${game.lastYear}, whoever has the most comes first.` : '' }} Three years in a row without a center changing hands are a draw. The small number under the units is how many a power may build, or must disband, if its centers stay as they are.</p>
                    <Briefing v-if="seat?.power" :power="seat.power" :talks="game.press === 'all' && !game.practice" />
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

                <section v-if="mine?.canVote && !game.practice && (mine.time.more || phase.extraDays)">
                    <h2>More time</h2>
                    <p v-if="!mine.time.more">This phase cannot get any longer.</p>
                    <template v-else>
                        <p>If every surviving player agrees, this deadline moves by three days. {{ mine.time.for ? `${mine.time.for} of ${mine.time.of} want that now.` : 'Good for holidays and hard decisions.' }}</p>
                        <button type="button" @click="voteTime(!mine.time.mine)">{{ mine.time.mine ? 'Withdraw my vote' : mine.time.for ? 'Agree to three more days' : 'Ask for three more days' }}</button>
                    </template>
                </section>

                <section v-if="game.inviteUrl && seats.some((s) => s.open || s.computer) && game.status === 'active' && !game.practice" class="invite">
                    <label>Link for a replacement <input :value="game.inviteUrl" readonly @focus="($event.target as HTMLInputElement).select()" /></label>
                    <button type="button" @click="copy">{{ copied ? 'Copied' : 'Copy link' }}</button>
                </section>

                <section v-if="seat && game.status === 'active'" class="last">
                    <p v-if="!seat.open"><button v-if="!sure" type="button" class="link" @click="sure = true">{{ game.practice ? 'End this practice game' : 'Give up my seat' }}</button>
                        <template v-else>{{ game.practice ? 'The game stops here.' : `Someone else can take it at once. Until then you can come back by saving orders.${game.rated ? ' Once it is taken, you lose as much rating as for a lost game, and 15 more.' : ''}` }} <button type="button" class="link" @click="post(`/games/${game.id}/resign`); sure = false">{{ game.practice ? 'End it' : 'Give it up' }}</button> <button type="button" class="link" @click="sure = false">Keep playing</button></template></p>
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
.brief { padding: 0 var(--gutter) 0.4rem; }
.send { display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: end; padding: 0.9rem var(--gutter); border-top: 1px solid var(--rule); }
.send label { flex: 1; min-width: 0; }
.send .words { flex-basis: 100%; }
.clash { margin: 0 var(--gutter) 0.8rem; padding: 0.7rem 0.9rem; background: var(--marked); border-radius: 3px; }
.clash p { margin: 0 0 0.6rem; }
.clash button + button { margin-left: 0.6rem; }
.send p { margin: 0; width: 100%; }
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
    .dial { width: 2.6rem; }
    .table > aside > header:not(.finale) { padding: 0.6rem var(--gutter) 0.5rem; gap: 0.8rem; }
    .table > aside > header:not(.finale) h1 { font-size: 1.3rem; }
}
</style>
