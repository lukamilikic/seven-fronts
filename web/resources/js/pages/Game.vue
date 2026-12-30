<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { builds, describe, isComplete, powers, provinces, the, The, type Order, type Report, type State } from '../board.ts';
import Chat, { type Chat as ChatRow, type Intercepts, type Thread } from '../Chat.vue';
import Dial from '../Dial.vue';
import { useDrafting } from '../drafting.ts';
import { useDrafts, type Mine } from '../drafts.ts';
import { echo } from '../echo.ts';
import Filled from '../Filled.vue';
import Finale from '../Finale.vue';
import type { Game, Outlook, Seat } from '../game.ts';
import { sights, standing, type After } from '../explain.ts';
import Leave from '../Leave.vue';
import Notes from '../Notes.vue';
import PowersTable from '../PowersTable.vue';
import Votes from '../Votes.vue';
import { named, useIdeas } from '../ideas.ts';
import Briefing from '../Briefing.vue';
import { useLive } from '../live.ts';
import OrdersForm from '../OrdersForm.vue';
import Results from '../Results.vue';
import { play } from '../sound.ts';
import SendPlan, { type Reader } from '../SendPlan.vue';
import Story from '../Story.vue';
import Tally from '../Tally.vue';
import { left, when } from '../time.ts';
import TopBar from '../TopBar.vue';
import { stay } from '../trouble.ts';
import { unsent } from '../unsent.ts';
import WaitingRoom from '../WaitingRoom.vue';
import WorldMap from '../WorldMap.vue';
import Years from '../Years.vue';

const props = defineProps<{
    game: Game;
    seats: Seat[];
    phase: { id: number; number: number; label: string; state: State; results: Report[] | null; after: After | null; waiting: number; deadline: string; extraDays: number; lostMinutes: number; waitedFor: string[]; open: boolean } | null;
    history: { number: number; label: string }[];
    years: { year: number | null; centers: Record<string, number> }[];
    unseen: number[];
    newcomer: boolean;
    mine: { power: string; decides: boolean; orders: Order[] | null; ready: boolean; version: string; canVote: boolean; voted: boolean; drawProposed: boolean; time: { mine: boolean; for: number; of: number; more: boolean } } | null;
    chats: ChatRow[] | null;
    canWrite: boolean;
    outlook: Outlook | null;
    notes: string | null;
    intercepts: Intercepts | null;
    chatting: boolean;
    thread: Thread | null;
}>();
const page = usePage<{ errors: Record<string, string>; user: { id: number } }>();
const unread = computed(() => (props.chats ?? []).reduce((sum, c) => sum + (c.muted ? 0 : c.unread), 0));
const error = computed(() => Object.values(page.props.errors)[0] ?? (lost.value || undefined));
const names = new Intl.ListFormat('en-US');
const seat = computed(() => props.seats.find((s) => s.mine));
/** The board as it is now, or as this turn left it. */
const shown = computed(() => props.phase?.after ?? props.phase?.state);
const centers = computed(() => shown.value?.centers ?? {});
const count = (power: string) => Object.values(centers.value).filter((p) => p === power).length;
const ranked = computed(() => [...props.seats].sort((a, b) => (a.power && b.power ? count(b.power) - count(a.power) : 0)));

// ---- drafting ----
const { orders, selected, highlighted, hint, warned, pick, idle, next, actions, act, reset: redraft } = useDrafting(() =>
    props.mine?.decides ? { state: props.phase!.state, power: props.mine.power, saved: props.mine.orders, open: !props.mine.ready } : null);
const { lost, busy, dirty, clash, theirs, ours, autosave, save, lastToSeal, asked, kept } = useDrafts({
    turn: () => props.phase, mine: () => props.mine, practice: props.game.practice, orders, redraft,
    send: (phase, body, quiet, answer) => router.put(`/phases/${phase}/orders`, { ...body, orders: JSON.parse(JSON.stringify(body.orders)) }, {
        ...(quiet ? { async: true, showProgress: false, preserveState: true, only: ['mine'] } : {}), preserveScroll: true,
        // Only what the server has now for this same phase says whether it took them.
        onSuccess: ({ props: now }) => answer.saved((now.phase as { id: number } | null)?.id === phase ? (now.mine as Mine | null) : null), onError: (errors) => answer.refused(Object.values(errors)[0]), onNetworkError: () => { answer.offline(); return false; },
        onHttpException: stay(() => answer.offline(true)), onFinish: answer.done,
    }),
    saved: (sealed) => { selected.value = null; if (sealed) play('seal'); },
});
/** The refusal has done its work once the player has chosen. */
const settle = (choice: () => void) => { router.replaceProp('errors', {}); choice(); pad.value?.scrollTo(0, 0); };
const leaving = () => { if (document.visibilityState === 'hidden') autosave(); };
onMounted(() => { document.addEventListener('visibilitychange', leaving); window.addEventListener('online', autosave); });
onUnmounted(() => { autosave(); document.removeEventListener('visibilitychange', leaving); window.removeEventListener('online', autosave); });

/** For the map without the pad: what has been ordered so far. */
const sealing = computed(() => {
    if (!props.mine?.decides || props.mine.ready) return undefined;
    const { phase } = props.phase!.state;
    const owed = phase === 'builds' ? builds(props.phase!.state, props.mine.power).owed : 0;
    const given = phase === 'orders' ? orders.value.length - idle.value.length : orders.value.filter((o) => o.action !== 'hold' && isComplete(o)).length;
    return {
        text: phase === 'builds' ? `${given} of ${Math.abs(owed)} chosen` : `${given} of ${orders.value.length} ${phase === 'orders' ? 'have orders' : 'decided'}`,
        label: lastToSeal.value ? 'Seal and open the turn' : 'Seal orders',
        off: busy.value || clash.value || !orders.value.every(isComplete) || (owed < 0 && orders.value.length < -owed),
    };
});

/** What the two drafts disagree on. */
const differing = computed(() => {
    if (!clash.value || props.phase!.state.phase !== 'orders') return [];
    const there = new Map((props.mine!.orders ?? []).map((o) => [o.at, o]));
    return orders.value.map((o) => ({ at: o.at, here: describe(o), there: describe(there.get(o.at) ?? { at: o.at, action: 'hold' }) })).filter((d) => d.here !== d.there);
});

const pad = useTemplateRef<HTMLElement>('pad');

// ---- trying things out: any unit on the board, nothing saved ----
const { held, hold, author, remark, trying, tried, ahead, board, lab, attempt, labError, past, plan, usable, openLab, restart, study, goAhead, goBack, change, adopt, adopted, undo, experiment, labStep, labFrame, labFocus } =
    useIdeas(props.game.id, () => props.phase, () => !!props.mine?.decides && !props.mine.ready, orders, pad);
/** Whoever may read a plan: one power, or everyone where that is the only way to write. */
const readers = computed<Reader[]>(() => {
    if (props.game.practice || !props.canWrite || !props.phase?.open || props.game.press === 'none') return [];
    const single = props.game.press === 'all' ? props.seats.filter((s) => !s.mine && !s.computer && s.alive).map((s) => ({ name: powers[s.power!].name, seats: [s.id] })) : [];
    return [...single, ...(circle.value ? [circle.value] : []), { name: 'Everyone', seats: props.seats.filter((s) => !s.mine).map((s) => s.id) }];
});
const reader = ref<number[] | null>(null);
/** A conversation of several, when the player came from there to add orders. */
const circle = ref<Reader | null>(null);
const sending = useTemplateRef<HTMLElement>('sending');
const toSending = () => { sending.value?.scrollIntoView({ block: 'start' }); sending.value?.querySelector('select')?.focus({ preventScroll: true }); };
const openTurn = (then: () => void) => {
    sheet.value = 'orders';
    router.visit(props.unseen.length ? `/games/${props.game.id}/${last.value}` : `/games/${props.game.id}`, { preserveState: true, preserveScroll: true, onSuccess: async () => { await nextTick(); then(); } });
};
/** The words that go with a plan. */
const words = ref('');
/** The conversation the player came from, with what they had typed there. */
const origin = ref<{ name: string; seats: number[]; draft: string } | null>(null);
watch(trying, (on) => { if (!on) { origin.value = circle.value = null; words.value = ''; } });
const aim = computed(() => (origin.value && reader.value?.join() === origin.value.seats.join() ? origin.value : null));
/** The same text must not wait in the conversation once it is sent. It comes back if the sending fails. */
const settleDraft = (sent: boolean) => { if (aim.value) unsent.keep(aim.value.draft, sent ? '' : words.value); };
/** From a conversation, to put orders together for the people in it. */
const compose = (name: string, seats: number[], draft: string) => openTurn(() => {
    openLab(true);
    words.value = unsent.read(draft) ?? '';
    origin.value = { name, seats, draft };
    const there = readers.value.find((r) => r.seats.length === seats.length && r.seats.every((id) => seats.includes(id)));
    circle.value = there ? null : { name, seats };
    reader.value = there?.seats ?? seats;
    origin.value.seats = reader.value;
});
/** Straight to the open turn, even if there are others still to be watched. */
const showPlan = (sent: Order[], by: string, words: string) => openTurn(() => study(sent, by, words));

// ---- which sheet is on top ----
const waiting = computed(() => Number(!!props.mine?.drawProposed && props.mine.canVote && !props.mine.voted) + Number(!!props.mine?.canVote && props.mine.time.for > 0 && !props.mine.time.mine));
// Someone who is not playing has come to watch, or to take over an open seat.
const sheet = ref<'orders' | 'powers'>(!seat.value && props.seats.some((s) => s.open) ? 'powers' : 'orders');
function show(name: 'orders' | 'powers') {
    sheet.value = name;
    if (props.chatting) router.visit(`/games/${props.game.id}`, { preserveState: true, preserveScroll: true });
}
/** Back to the conversation that was open last, unless something new waits in another one. */
const latest = ref<string | null>(null);
watch(() => [props.chatting, props.thread?.id], () => { if (props.chatting) latest.value = props.thread?.id ?? null; }, { immediate: true });
const mailbox = computed(() => {
    const again = !props.chatting && props.chats?.find((c) => c.id === latest.value);
    return `/games/${props.game.id}/messages${again && !(unread.value && !again.unread) ? `/${again.id}` : ''}`;
});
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
const over = computed(() => !live.value && !!props.phase && props.phase.number === last.value);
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
useLive(() => live.value && !!props.phase?.open && Date.parse(props.phase.deadline) < Date.now(), () => (props.chatting && live.value ? ['chats', 'thread'] : []));
onMounted(() => {
    clock = setInterval(() => { now.value = Date.now(); }, 15000);
    echo().private(channel).listen('.updated', () => router.reload());
    if (props.chats || seat.value) echo().private(inbox).listen('.message', () => router.reload({ only: ['chats', 'thread'] })).listen('.orders', () => router.reload({ only: ['mine', 'phase'] }));
});
onUnmounted(() => { clearInterval(clock); clearTimeout(upcoming); echo().leave(channel); echo().leave(inbox); });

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

</script>

<template>
    <Head :title="game.name" />
    <a v-if="phase" href="#pad" class="skip" @click.prevent="pad?.focus()">Skip to orders</a>
    <TopBar :title="phase ? game.name : ''" :back="chatting ? `/games/${game.id}` : undefined" />

    <WaitingRoom v-if="!phase" :game :seats :error />

    <main v-else class="table" :class="{ chatting, reading: chatting && thread }">
        <section class="board" aria-label="Map">
            <WorldMap
                v-if="trying" key="lab" :units="board.units" :centers="board.centers" :orders="lab.orders.value" :results="tried?.results" :after="tried?.after"
                :selected="lab.selected.value" :targets="lab.highlighted.value" :hint="lab.hint.value" :actions="lab.actions.value" :pointed :frame="labFrame" :focus="labFocus ?? standing(seat?.power, board)" :seal="labStep" @pick="lab.pick" @act="lab.act" @seal="tried ? goAhead() : experiment()"
            />
            <WorldMap
                v-else :key="game.id" ref="map" :units="phase.state.units" :dislodged="phase.state.phase === 'retreats' ? phase.state.dislodged : []" :centers="phase.state.centers" :orders="mine ? orders : []" :results="phase.results" :after="phase.after"
                :selected :targets="highlighted" :hint :actions :pointed :frame :focus="over ? 'world' : standing(seat?.power, phase.state)" :seal="sealing" :more="idle.length > 0" @next="next" @pick="pick" @act="act" @seal="save(true)" @settled="settled"
            />
        </section>
        <aside id="pad" ref="pad" class="pad" tabindex="-1">
            <nav class="tabs" aria-label="Game">
                <button type="button" :aria-current="!chatting && sheet === 'orders' ? 'page' : undefined" @click="show('orders')">Orders</button>
                <Link v-if="chats && !game.practice" :href="mailbox" preserve-state preserve-scroll :aria-current="chatting ? 'page' : undefined">Messages<b v-if="unread">{{ unread }}<span class="hidden"> new</span></b></Link>
                <button type="button" :aria-current="!chatting && sheet === 'powers' ? 'page' : undefined" @click="show('powers')">Powers<b v-if="waiting">{{ waiting }}<span class="hidden"> waiting for you</span></b></button>
            </nav>
            <template v-if="chatting && chats">
                <p v-if="unseen.length" class="opened"><b>{{ label(unseen[0]) }} was opened.</b> <Link :href="`/games/${game.id}`" preserve-state preserve-scroll>See what happened</Link></p>
                <Chat :game-id="game.id" :chats :thread :can-write="canWrite" :press="game.press" :intercepts="intercepts!" :seats :history 
                    :phase="phase.open ? phase.number : null" :orders="phase.open && phase.state.phase === 'orders' && game.press !== 'none'" :status="seat?.power && phase.open ? `You are ${the(seat.power)}${left(phase.deadline, now) ? `, ${left(phase.deadline, now)} left` : ''}` : ''" @plan="showPlan" @compose="compose">
                    <template v-if="notes !== null" #notes><Notes :game-id="game.id" :notes /></template>
                </Chat>
            </template>

            <template v-else-if="sheet === 'orders' && trying">
                <header><div><h1 ref="labTitle" tabindex="-1">{{ ahead ? `What if: ${named(board)}` : author ? `${author}, ${named(board)}` : aim ? `A plan for ${aim.name}` : 'Try it out' }}</h1><p class="note">{{ ahead ? 'One turn further, if it went as you tried it.' : author ? 'See how it would work out, or change it. Nobody is told unless you send it back.' : aim ? 'Give orders to any unit, yours or not, and send them with your words.' : 'Give orders to any unit and see how they work out. Nobody is told unless you send it to them.' }}</p></div></header>
                <blockquote v-if="author && remark && !ahead">{{ remark }}</blockquote>
                <Filled v-if="ahead" :reports="ahead.filled" />
                <template v-if="tried">
                    <div class="step">
                        <button v-if="tried.next" type="button" class="main" @click="goAhead">On to {{ named(tried.next.state) }}</button>
                        <button type="button" @click="change">Change the orders</button>
                    </div>
                    <Results v-model:pointed="pointed" :results="tried.results" brief :told="held" :mine="seat?.power" :before="board" :after="tried.after" />
                </template>
                <template v-else>
                    <p class="note lead tell" :class="{ warned: lab.warned.value }">{{ lab.hint.value }}</p>
                    <p v-if="labError" class="error lead" role="alert">{{ labError }}</p>
                    <OrdersForm v-model:orders="lab.orders.value" v-model:selected="lab.selected.value" :state="board" power="*" :ready="false" :saved="false" dirty :busy="attempt.processing" :held @hold="hold" :sendable="!readers.length || !plan.length ? '' : aim ? `Send to ${aim.name}` : 'Send plan'" @save="experiment" @send="toSending" />
                </template>
                <div class="step">
                    <button v-if="usable" type="button" @click="adopt">Make these my real {{ ahead ? `${named(phase.state)} ` : '' }}orders</button>
                    <button v-if="past.length" type="button" @click="goBack">One turn back, to {{ named(past.at(-1)!.ahead?.state ?? phase.state) }}</button>
                </div>
                <div v-if="readers.length && plan.length" ref="sending"><SendPlan v-model:reader="reader" v-model:words="words" :game-id="game.id" :plan :real="mine?.decides ? orders : []" :readers :turn="named(phase.state)" :interceptable="game.press === 'all'" @leaves="settleDraft(true)" @stays="settleDraft(false)" @sent="openLab(false)" /></div>
                <p class="note lead ways"><button type="button" class="link" @click="openLab(false)">Close and return to the game</button><button type="button" class="link" @click="restart()">Start over</button><button v-if="plan.length || ahead" type="button" class="link" @click="restart([])">Clear the board</button></p>
            </template>

            <template v-else-if="sheet === 'orders'">
                <Finale v-if="over" :game :seats="ranked" :centers :years :year="phase.state.year" :turn :touring :posed="(take) => map!.posed(take)" @tour="touring ? (touring = false) : tour()" />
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

                <Briefing v-if="phase.number === 1 && mine" class="brief" :power="mine.power" :talks="game.press === 'all' && !game.practice" :open="newcomer" />
                <template v-if="mine?.decides">
                    <div v-if="clash" class="clash" role="alert">
                        <p><b>You saved other orders in another window or on another device.</b> Which ones count?</p>
                        <ul v-if="differing.length"><li v-for="d in differing" :key="d.at"><b>{{ provinces[d.at].name }}</b>: {{ d.here }} here, {{ d.there }} there</li></ul>
                        <div><button type="button" class="main" @click="settle(ours)">Keep these</button><button type="button" @click="settle(theirs)">Use the other ones</button></div>
                    </div>
                    <div v-if="adopted?.length" class="clash" role="status">
                        <p><b>Your real orders have changed.</b></p>
                        <ul><li v-for="l in adopted" :key="l">{{ l }}</li></ul>
                        <div><button type="button" @click="undo">Undo</button></div>
                    </div>
                    <p v-if="hint" class="note lead tell" :class="{ warned }" aria-live="polite">{{ hint }}</p>
                    <OrdersForm v-model:orders="orders" v-model:selected="selected" :state="phase.state" :power="mine.power" :ready="mine.ready" :saved="!!mine.orders" :lesson="game.practice" :dirty :busy :torn="clash" :error="clash ? '' : error" :kept :last="lastToSeal" :asked :opening="!phase.waiting" @save="save" @wait="asked = false" @find="(at) => map?.find(at)" />
                </template>
                <p v-else-if="seat && !seat.alive && phase.open" class="lead"><b>{{ The(seat.power!) }} is out of the game.</b> You can follow it here to the end, and still read your messages.</p>
                <p v-else-if="mine" class="lead">{{ The(mine.power) }} has nothing to decide in this phase.</p>
                <p v-else-if="error" class="error lead" role="alert">{{ error }}</p>
                <p v-if="phase.open && !game.practice && phase.waiting" class="note lead">Waiting for {{ phase.waiting - Number(mine?.decides && !mine.ready) === 0 ? 'you alone' : `${phase.waiting - Number(mine?.decides && !mine.ready)} ${mine?.decides && !mine.ready ? (phase.waiting === 2 ? 'other' : 'others') : 'more'} to seal` }}.</p>
                <p v-if="phase.open && !phase.waiting" class="note lead" role="status">Everyone has sealed. The orders are being opened now.</p>
                <p v-if="phase.open && phase.waiting && phase.state.phase === 'orders'" class="note lead"><button ref="labLink" type="button" class="link" @click="openLab(true)">Try out ideas</button> on this board first, with any unit.</p>

                <template v-if="touring">
                    <Tally :centers="hushed || !phase.after ? phase.state.centers : phase.after.centers" />
                    <div class="step"><button type="button" class="main" @click="touring = false">Stop</button><button v-if="hushed && phase.after" type="button" @click="map?.finish()">Skip this turn</button></div>
                </template>
                <template v-if="phase.results && !touring">
                    <div class="step">
                        <button v-if="news" type="button" class="main" @click="seen(phase.number)">Continue{{ phase.number < last! ? ` to ${label(phase.number + 1)}` : '' }}</button>
                        <button v-if="news > 1" type="button" @click="seen(last!)">Skip to now</button>
                        <button v-if="phase.after" type="button" @click="hushed ? map?.finish() : map?.play()">{{ hushed ? 'Skip to the result' : 'Play it again' }}</button>
                    </div>
                    <Tally v-if="hushed" :centers="phase.state.centers" />
                    <Story v-if="seat?.power && !hushed" v-model:pointed="pointed" :power="seat.power" :before="phase.state" :results="phase.results" :after="phase.after" />
                    <Results v-if="!hushed" v-model:pointed="pointed" :results="phase.results" :mine="seat?.power" :before="phase.state" :after="phase.after" />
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
                    <PowersTable :game :seats="ranked" :state="shown!" :can-write="canWrite" :outlook />
                    <Notes v-if="notes !== null && !game.practice" class="own" :game-id="game.id" :notes />
                    <Briefing v-if="seat?.power" :power="seat.power" :talks="game.press === 'all' && !game.practice" />
                </section>

                <section v-if="years.length > 1">
                    <h2>Centers, year by year</h2>
                    <Years :years />
                </section>

                <Votes v-if="mine?.canVote" :mine :practice="game.practice" :phase />

                <section v-if="game.inviteUrl && seats.some((s) => s.alive && (s.open || s.computer)) && game.status === 'active' && !game.practice" class="invite">
                    <label>Link for a replacement <input :value="game.inviteUrl" readonly @focus="($event.target as HTMLInputElement).select()" /></label>
                    <button type="button" @click="copy">{{ copied ? 'Copied' : 'Copy link' }}</button>
                </section>

                <Leave v-if="seat && game.status === 'active'" :game :seat />
            </template>
        </aside>
    </main>
</template>

<style scoped>
.own { padding: 0.9rem 0 0.2rem; }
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
.ways { display: flex; gap: 1.2rem; }
.brief { padding: 0 var(--gutter) 0.4rem; }
blockquote { margin: 0 var(--gutter) 0.8rem; padding: 0.1rem 0 0.1rem 0.8rem; border-left: 3px solid var(--ink); overflow-wrap: anywhere; }
.clash { margin: 0 var(--gutter) 0.8rem; padding: 0.7rem 0.9rem; background: var(--marked); border-radius: 3px; }
.clash p { margin: 0 0 0.6rem; }
.clash ul { margin: 0 0 0.7rem; padding-left: 1.1rem; }
.clash div { display: flex; flex-wrap: wrap; gap: 0.5rem; }
.warned { color: var(--wax); font-weight: 500; }
h1:focus { outline: none; }
.opened { margin: 0; padding: 0.7rem var(--gutter); background: var(--marked); }
.turns { display: flex; gap: 0.5rem; padding: 0.9rem var(--gutter) 1.2rem; border-top: 1px solid var(--rule); }
.turns select { margin: 0; flex: 1; min-width: 0; }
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
