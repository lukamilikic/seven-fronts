<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { powers, the, type Order } from './board.ts';
import Emblem from './Emblem.vue';
import Plan from './Plan.vue';
import { when } from './time.ts';
import { stay } from './trouble.ts';
import { unsent } from './unsent.ts';

export interface Sent { phase: number; orders: (Order & { power: string })[] }
export interface Chat { id: string; opened: boolean; isPublic: boolean; powers: string[]; unread: number; muted: boolean; last: { power: string; body: string; at: string } | null }
export interface Thread { id: string; earlier: boolean; messages: { id: number; power: string; player: string | null; mine: boolean; body: string; at: string; phase: number; plan: Sent | null; spies: string[] }[] }
export interface Intercepts { left: number | null; tried: boolean; found: { id: number; from: string; to: string[]; body: string; plan: Sent | null; at: string }[] }
const props = defineProps<{ gameId: number; chats: Chat[]; thread: Thread | null; canWrite: boolean; press: string; intercepts: Intercepts; seats: { id: number; power: string | null; player: string | null; mine: boolean; alive: boolean; computer: boolean }[]; history: { number: number; label: string }[]; phase: number | null; orders: boolean; status: string }>();
const emit = defineEmits<{ plan: [orders: Order[], by: string, words: string]; compose: [name: string, seats: number[], draft: string] }>();
const turnOf = (plan: Sent) => props.history.find((h) => h.number === plan.phase)?.label.replace(', orders', '');

const base = `/games/${props.gameId}/messages`;
const names = new Intl.ListFormat('en-US');
const list = (ids: string[]) => names.format(ids.map((p) => powers[p].name));
const title = (c: Chat) => (c.isPublic ? 'Everyone' : list(c.powers));
/** What the others wrote to each other, once the game is over and the host wanted it opened. */
const between = computed(() => props.chats.filter((c) => c.opened));
const open = computed(() => props.chats.find((c) => c.id === props.thread?.id));

// ---- writing ----
const starting = ref(false);
/** One reader, chosen from the list: the same view as a conversation, only still empty. */
const solo = ref<string | null>(null);
/** Unsent text belongs to its conversation, so that a word for one power never turns up in front of another. */
const me = usePage<{ user: { id: number } }>().props.user.id;
const place = (where: string) => `message-${me}-${props.gameId}-${where}`;
const draftKey = () => place(props.thread?.id ?? solo.value ?? 'new');
/** What a row of the list says: words that still wait to be sent come before anything else. */
const preview = (where: string, last: string) => { const text = unsent.read(place(where)); return text ? `Draft: ${text}` : last; };
const form = useForm({ body: '', seats: [] as number[] });
form.body = unsent.read(draftKey()) ?? '';
/** Powers that have no private conversation with this player yet. They are listed all the same. */
const quiet = computed(() => others.value.filter((s) => !props.chats.some((c) => !c.isPublic && c.powers.length === 1 && c.powers[0] === s.power)));
const first = ref<HTMLTextAreaElement>();
async function begin(seats: number[]) {
    form.seats = seats;
    solo.value = props.seats.find((s) => s.id === seats[0])?.power ?? null;
    starting.value = true;
    await nextTick();
    first.value?.focus();
}
const others = computed(() => props.seats.filter((s) => !s.mine && s.alive && !s.computer));
const cut = ref('');
const error = computed(() => Object.values(form.errors)[0] ?? (cut.value ? `Not sent. ${cut.value} Your text is still here.` : undefined));
function send() {
    if (!form.body.trim() || form.processing) return;
    const key = draftKey();
    cut.value = '';
    form.post(props.thread ? `/conversations/${props.thread.id}/messages` : base, {
        preserveScroll: true, preserveState: true,
        onSuccess: () => { form.reset(); starting.value = false; solo.value = null; unsent.keep(key, ''); },
        onNetworkError: () => { cut.value = 'Check your connection and try again.'; return false; },
        onHttpException: stay(() => { cut.value = 'The server is busy. Try again in a moment.'; }),
    });
}
watch(() => form.body, (text) => unsent.keep(draftKey(), text), { flush: 'sync' });
watch(draftKey, (now) => {
    form.body = unsent.read(now) ?? '';
    form.clearErrors();
});
/** Orders to go with the words are put together on the map. */
const readers = (chat: Chat) => (chat.isPublic ? props.seats.filter((s) => !s.mine) : props.seats.filter((s) => chat.powers.includes(s.power!))).map((s) => s.id);
onMounted(() => {
    // Sent here from the list of powers.
    const to = others.value.find((s) => s.id === Number(new URLSearchParams(location.search).get('to')));
    const only = props.press === 'public' && props.chats.length === 1 && !props.thread && props.chats[0];
    if (only) router.visit(`${base}/${only.id}`, { replace: true, preserveState: true, preserveScroll: true });
    if (!to || props.thread || props.press !== 'all') return;
    const chat = props.chats.find((c) => !c.isPublic && c.powers.length === 1 && c.powers[0] === to.power);
    if (chat) router.visit(`${base}/${chat.id}`, { replace: true, preserveState: true, preserveScroll: true });
    else void begin([to.id]);
});

const silence = computed(() => (props.press === 'none' ? 'This game is played without messages. They open when it is over.' : 'In this game you can only write to everyone.'));

// ---- intercepting ----
const spy = useForm({ seat: null as number | null });
const finds = useTemplateRef<HTMLElement[]>('finds');
const intercept = () => spy.post(`/games/${props.gameId}/intercepts`, {
    preserveScroll: true, preserveState: true,
    onSuccess: async () => { spy.reset(); await nextTick(); const last = finds.value?.at(-1); last?.scrollIntoView({ block: 'center', behavior: 'smooth' }); last?.focus({ preventScroll: true }); },
});

// ---- reading ----
const box = ref<HTMLElement>();
const newest = computed(() => props.thread?.messages.at(-1)?.id);
function markRead() {
    // Only what is really on screen counts as read. A hidden tab keeps its unread count.
    if (!open.value?.unread || !newest.value || document.visibilityState !== 'visible') return;
    router.put(`/conversations/${open.value.id}/read`, { up_to: newest.value }, { async: true, showProgress: false, preserveScroll: true, preserveState: true, only: ['chats'], onHttpException: stay(() => {}) });
}
watch([() => props.thread?.id, newest], async () => {
    markRead();
    await nextTick();
    box.value?.scrollTo(0, box.value.scrollHeight);
}, { immediate: true });
onMounted(() => { document.addEventListener('visibilitychange', markRead); box.value?.scrollTo(0, box.value.scrollHeight); });
onUnmounted(() => document.removeEventListener('visibilitychange', markRead));

const earlier = () => router.reload({ data: { show: props.thread!.messages.length + 100 }, only: ['thread'] });
const mute = (c: Chat) => router.put(`/conversations/${c.id}/mute`, { muted: !c.muted }, { preserveScroll: true, preserveState: true });
</script>

<template>
    <div v-if="thread && open" class="thread">
        <header>
            <Link :href="base" preserve-state preserve-scroll>All messages</Link>
            <Link class="map" :href="`/games/${gameId}`" preserve-state preserve-scroll>Map</Link>
            <button v-if="!open.opened" type="button" class="link" @click="mute(open)">{{ open.muted ? 'Unmute' : 'Mute' }}</button>
            <h2>{{ title(open) }}</h2>
            <p v-if="status" class="note">{{ status }}</p>
            <p v-if="open.muted" class="note">Muted: new messages here do not alert you.</p>
            <details v-if="$slots.notes" class="own"><summary>Your notes</summary><slot name="notes" /></details>
        </header>
        <div ref="box" class="messages" tabindex="0" role="log" :aria-label="`Messages with ${title(open)}`">
            <button v-if="thread.earlier" type="button" @click="earlier">Show earlier messages</button>
            <template v-for="(m, i) in thread.messages" :key="m.id">
            <p v-if="m.phase !== thread.messages[i - 1]?.phase" class="turn"><Link :href="`/games/${gameId}/${m.phase}`" preserve-state preserve-scroll>{{ history.find((h) => h.number === m.phase)?.label }}</Link></p>
            <article :style="{ '--owner': `var(--${m.power})` }">
                <h3><Emblem :power="m.power" />{{ m.mine ? 'You' : powers[m.power].name }} <span class="note">{{ m.mine || !m.player ? '' : `${m.player}, ` }}{{ when(m.at) }}</span></h3>
                <p v-if="m.body">{{ m.body }}</p>
                <Plan v-if="m.plan" :plan="m.plan" :turn="turnOf(m.plan)" :current="m.plan.phase === phase" @show="emit('plan', m.plan.orders, m.mine ? 'Your plan' : `Plan from ${the(m.power)}`, m.body)" />
                <p v-if="m.spies.length" class="note">Intercepted by {{ list(m.spies) }}.</p>
            </article>
            </template>
            <p v-if="!thread.messages.length" class="note">Nothing has been said here yet.</p>
        </div>
        <form v-if="!open.opened && canWrite && (press === 'all' || (press === 'public' && open.isPublic))" @submit.prevent="send">
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <textarea v-model="form.body" rows="1" maxlength="2000" required :aria-label="`Message to ${title(open)}`" :placeholder="`Write to ${open.isPublic ? 'everyone' : title(open)}`" @keydown.enter.ctrl="send" @keydown.enter.meta="send" />
            <button class="main" :disabled="form.processing || !form.body.trim()">Send</button>
            <button v-if="orders" type="button" class="link" @click="emit('compose', title(open), readers(open), draftKey())">Add orders</button>
            <span class="note keys">Ctrl+Enter sends</span>
            <span v-if="!thread.messages.some((m) => m.mine)" class="note">Nobody can edit or delete a message.<template v-if="!open.isPublic"> Another power could intercept it.</template></span>
        </form>
        <p v-else class="note out">{{ open.opened ? 'You were not in this conversation. It was opened when the game ended.' : canWrite ? silence : 'Your power is out of the game. You can still read.' }}</p>
    </div>

    <div v-else-if="starting && solo" class="thread">
        <header>
            <button type="button" class="link" @click="starting = false; solo = null">All messages</button>
            <Link class="map" :href="`/games/${gameId}`" preserve-state preserve-scroll>Map</Link>
            <h2>{{ powers[solo].name }}</h2>
        </header>
        <div class="messages"><p class="note">Nothing has been said here yet.</p></div>
        <form @submit.prevent="send">
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <textarea ref="first" v-model="form.body" rows="1" maxlength="2000" required :aria-label="`Message to ${powers[solo].name}`" :placeholder="`Write to ${powers[solo].name}`" @keydown.enter.ctrl="send" @keydown.enter.meta="send" />
            <button class="main" :disabled="form.processing || !form.body.trim()">Send</button>
            <button v-if="orders" type="button" class="link" @click="emit('compose', powers[solo].name, form.seats, draftKey())">Add orders</button>
            <span class="note keys">Ctrl+Enter sends</span>
            <span class="note">Nobody can edit or delete a message. Another power could intercept it.</span>
        </form>
    </div>

    <div v-else class="list">
        <h1 class="hidden">Messages</h1>
        <ul>
            <li v-for="c in chats.filter((c) => !c.opened)" :key="c.id">
                <Link :href="`${base}/${c.id}`" preserve-state preserve-scroll :class="{ unread: c.unread && !c.muted }">
                    <strong><Emblem v-for="p in c.isPublic ? [] : c.powers" :key="p" :power="p" />{{ title(c) }}</strong>
                    <b v-if="c.unread" class="count">{{ c.unread }}<span class="hidden"> unread</span></b>
                    <span class="note">{{ preview(c.id, c.last ? `${powers[c.last.power].name}: ${c.last.body}` : 'Nothing has been said here yet.') }}</span>
                    <span v-if="c.muted" class="note">Muted</span>
                </Link>
            </li>
            <template v-if="canWrite && press === 'all'">
                <li v-for="s in quiet" :key="s.id"><button type="button" class="row" @click="begin([s.id])"><strong><Emblem :power="s.power!" />{{ powers[s.power!].name }}</strong><span class="note">{{ preview(s.power!, 'Nothing has been said here yet.') }}</span></button></li>
            </template>
        </ul>
        <template v-if="canWrite && press === 'all'">
            <button v-if="!starting" type="button" @click="begin([])">Write to several powers</button>
            <form v-else @submit.prevent="send">
                <fieldset>
                    <legend>Who should read this?</legend>
                    <label v-for="s in others" :key="s.id"><input v-model="form.seats" type="checkbox" :value="s.id" /> <Emblem :power="s.power!" />{{ powers[s.power!].name }} <span class="note">{{ s.player }}</span></label>
                </fieldset>
                <p v-if="error" class="error" role="alert">{{ error }}</p>
                <textarea ref="first" v-model="form.body" rows="3" maxlength="2000" required aria-label="Message" @keydown.enter.ctrl="send" @keydown.enter.meta="send" />
                <button class="main" :disabled="form.processing || !form.seats.length || !form.body.trim()">Send</button>
                <button type="button" @click="starting = false">Cancel</button>
                <span v-if="intercepts.left !== null && form.seats.length < seats.length - 1" class="note">Another power could intercept this message.</span>
            </form>
        </template>
        <p v-else class="note">{{ canWrite ? silence : 'Your power is out of the game. You can still read.' }}</p>

        <section v-if="between.length" class="intercepts">
            <h2>Between the others</h2>
            <p class="note">The host chose to open every private message at the end.</p>
            <ul><li v-for="c in between" :key="c.id"><Link :href="`${base}/${c.id}`" preserve-state preserve-scroll><strong><Emblem v-for="p in c.powers" :key="p" :power="p" />{{ title(c) }}</strong><span class="note">{{ powers[c.last!.power].name }}: {{ c.last!.body }}</span></Link></li></ul>
        </section>

        <section v-if="intercepts.left || intercepts.found.length" class="intercepts">
            <h2>Intercepts</h2>
            <form v-if="intercepts.left" @submit.prevent="intercept">
                <p>You have {{ intercepts.left }} left for the whole game. Each one shows you a random private message to or from the power you choose, from this year or the last. They are not told. {{ intercepts.tried ? 'You have tried in this phase already. The next one brings another chance.' : 'You can try once per phase.' }}</p>
                <p v-if="spy.hasErrors" class="error" role="alert">{{ Object.values(spy.errors)[0] }}</p>
                <select v-model="spy.seat" required aria-label="Whose messages">
                    <option :value="null" disabled>Choose a power</option>
                    <option v-for="s in seats.filter((s) => !s.mine && !s.computer)" :key="s.id" :value="s.id">{{ powers[s.power!].name }}</option>
                </select>
                <button :disabled="spy.processing || !spy.seat || intercepts.tried">Intercept a message</button>
            </form>
            <p v-else-if="intercepts.left === 0" class="note">You have used all your intercepts.</p>
            <div aria-live="polite">
                <article v-for="i in intercepts.found" :key="i.id" ref="finds" tabindex="-1" :style="{ '--owner': `var(--${i.from})` }">
                    <h3><Emblem :power="i.from" />{{ powers[i.from].name }} to {{ list(i.to) }} <span class="note">{{ when(i.at) }}</span></h3>
                    <p v-if="i.body">{{ i.body }}</p>
                    <Plan v-if="i.plan" :plan="i.plan" :turn="turnOf(i.plan)" :current="i.plan.phase === phase" @show="emit('plan', i.plan.orders, `Plan from ${the(i.from)}`, i.body)" />
                </article>
            </div>
        </section>
    </div>
</template>

<style scoped>
p { margin: 0; }
.list { padding: 1rem var(--gutter) 1.2rem; }
.thread > form, .out { padding: 0.8rem var(--gutter); }
.list { display: grid; gap: 1.1rem; align-content: start; justify-items: start; overflow-y: auto; }
.list ul, .list form { width: 100%; }
.list li a, .list .row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0.1rem 0.75rem; margin: 0 calc(-1 * var(--gutter)); padding: 0.75rem var(--gutter); border-bottom: 1px solid var(--rule); text-decoration: none; }
.list .row { width: calc(100% + 2 * var(--gutter)); font-weight: 400; text-align: left; border-width: 0 0 1px; border-radius: 0; }
.list li a:hover, .list .row:hover { background: #e9eee9; }
.list li strong { font-weight: 500; }
.list li .unread strong { font-weight: 700; }
.list li .note { grid-column: 1 / -1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.list strong :deep(.emblem) { margin-right: 0.3em; }
.turn { display: flex; align-items: center; gap: 0.8rem; font-size: 0.86rem; color: var(--soft); }
.turn::before, .turn::after { content: ''; flex: 1; border-top: 1px solid var(--rule); }
.count { min-width: 1.5rem; padding: 0 0.4rem; font-size: 0.85rem; line-height: 1.5rem; text-align: center; color: #fff; background: var(--wax); border-radius: 999px; }
a:not(.unread) .count { background: var(--soft); }
.hidden { position: absolute; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
fieldset { border: 0; margin: 0 0 0.6rem; padding: 0; }
legend { padding: 0 0 0.3rem; font: 600 1.15rem/1.2 var(--display); }
fieldset label { padding: 0.4rem 0; font-weight: 500; }
form { display: flex; flex-wrap: wrap; align-items: center; gap: 0.7rem; }
form fieldset, form .error, textarea { width: 100%; margin-top: 0; }
/* One line that grows with the text, with the button beside it. */
.thread textarea { flex: 1; width: auto; min-width: 0; field-sizing: content; min-height: 2.75rem; max-height: 9rem; resize: none; }
.thread form .note:not(.keys) { width: 100%; }
.thread form .link { order: 1; padding-block: 0.2rem; }
.keys { order: 1; margin-left: auto; }
.thread form .note:not(.keys) { order: 2; }
.map { display: none; }
@media (hover: none), (pointer: coarse) { .keys { display: none; } }
.intercepts { display: grid; gap: 0.8rem; width: 100%; padding: 1.1rem 0 0; border-top: 1px solid var(--rule); }
.intercepts form p { width: 100%; }
.intercepts select { flex: 1 1 13rem; min-width: 0; margin: 0; }
.intercepts article { margin: 0 calc(-1 * var(--gutter)); }
.intercepts article + article { margin-top: 0.5rem; }
.thread { display: flex; flex-direction: column; min-height: 0; flex: 1; }
.own { flex-basis: 100%; }
.own summary { cursor: pointer; }
.own :deep(h2) { position: absolute; clip-path: inset(50%); }
.own :deep(textarea) { margin-top: 0.4rem; min-height: 4rem; max-height: 11rem; }
.own :deep(.note) { color: inherit; }
.thread header { --focus: var(--pencil); display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0.2rem 1rem; padding: 0.8rem var(--gutter) 0.9rem; color: #fff; background: var(--sea); }
.thread header h2, .thread header p { width: 100%; }
.thread header h2 { font-size: 1.4rem; }
.thread header .link { color: #fff; font-weight: 400; }
.thread header .link:hover { background: none; }
.thread header .note { color: #d5e3e3; }
.thread form { border-top: 1px solid var(--rule); }
.messages { flex: 1; min-height: 6rem; overflow-y: auto; padding: 0.8rem 0; }
.messages > button, .messages > p { margin: 0.5rem var(--gutter); }
article { padding: 0.6rem var(--gutter) 0.7rem calc(var(--gutter) - 6px); border-left: 6px solid var(--owner); background: color-mix(in oklab, var(--owner) 14%, var(--paper)); }
article + article { margin-top: 0.5rem; }
article p { white-space: pre-wrap; overflow-wrap: anywhere; }
@media (max-width: 40rem) {
    .thread header { padding-block: 0.5rem 0.6rem; }
    .thread header h2 { font-size: 1.2rem; }
    .map { display: inline; }
}
</style>
