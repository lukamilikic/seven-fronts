<script setup lang="ts">
import { computed, nextTick, useTemplateRef, watch } from 'vue';
import { actionsFor, builds, carriers, couldHelp, helps, isComplete, optionsFor, plays, powers, provinces, strayFrom, the, type Kind, type Options, type Order, type State } from './board.ts';
import Piece from './Piece.vue';
import Seal from './Seal.vue';

const props = defineProps<{ state: State; power: string; ready: boolean; saved: boolean; dirty: boolean; busy: boolean; error?: string; lesson?: boolean; kept?: string; last?: boolean; asked?: boolean; opening?: boolean; sendable?: string; torn?: boolean; held?: string[] }>();
const orders = defineModel<Order[]>('orders', { required: true });
const selected = defineModel<string | null>('selected', { required: true });
const emit = defineEmits<{ save: [ready: boolean]; wait: []; send: []; find: [at: string]; hold: [at: string, on: boolean] }>();

const name = (id: string) => provinces[id].name;
const units = computed(() => (props.state.phase === 'retreats' ? (props.state.dislodged ?? []).filter((d) => d.options.length) : props.state.units).filter((u) => plays(props.power, u)));
/** Trying things out covers the whole board, so only units with something to do are listed. */
const listed = computed(() => (props.power === '*' ? units.value.filter((u) => u.at === selected.value || props.held?.includes(u.at) || orderAt(u.at)?.action !== 'hold') : units.value));
const options = computed<Record<string, Options>>(() =>
    props.state.phase === 'orders' ? Object.fromEntries(units.value.map((u) => [u.at, optionsFor(u, props.state.units)])) : {});
const plan = computed(() => builds(props.state, props.power));
const orderAt = (at: string) => orders.value.find((o) => o.at === at);
const set = (order: Order) => { orders.value = orders.value.map((o) => (o.at === order.at ? order : o)); };
const value = (e: Event) => (e.target as HTMLSelectElement).value;

/** A press anywhere on the line picks the unit, except on something that does its own work. */
const press = (e: Event, at: string) => { if (!(e.target as Element).closest('button, select')) selected.value = selected.value === at ? null : at; };
const others = computed(() => Object.keys(powers).map((power) => ({ power, units: units.value.filter((u) => u.power === power && !listed.value.includes(u)) })).filter((g) => g.units.length));
const kinds = { army: 'Army', fleet: 'Fleet' };

// ---- support and convoy: one menu for "which unit, going where" ----
const who = (at: string) => { const { power } = props.state.units.find((u) => u.at === at)!; return power === props.power || props.power === '*' ? name(at) : `${name(at)} (${power})`; };
const pair = (from: string, to: string | null) => ({ value: `${from}>${to ?? ''}`, text: to ? `${who(from)} to ${name(to)}` : `${who(from)} holding` });
const pairs = (at: string, action: 'support' | 'convoy') => {
    const table: Record<string, (string | null)[]> = options.value[at][action];
    const planned = orders.value.filter((o) => o.action === 'move' && o.to && table[o.at]?.includes(o.to)).map((o) => pair(o.at, o.to!));
    const known = new Set(planned.map((p) => p.value));
    const rest = (from: string) => table[from].map((t) => pair(from, t)).filter((p) => !known.has(p.value));
    const owned = (wanted: (power: string) => boolean) => Object.keys(table).filter((from) => wanted(props.state.units.find((u) => u.at === from)!.power)).flatMap(rest);
    // What the player most likely means comes first.
    return [
        { label: props.power === '*' ? 'Moves in this idea' : 'Your orders this turn', items: planned },
        ...(props.power === '*' ? Object.keys(powers).map((p) => ({ label: powers[p].name, items: owned((q) => q === p) }))
            : [{ label: 'Your other choices', items: owned((q) => q === props.power) }, { label: 'Other powers', items: owned((q) => q !== props.power) }]),
    ].filter((g) => g.items.length);
};
const setPair = (at: string, action: 'support' | 'convoy', picked: string) => { const [from, to] = picked.split('>'); set({ at, action, from, to: to || null }); };
const backers = (at: string) => orders.value.filter((o) => helps(o, orderAt(at)!)).map((o) => name(o.at));
/** For a support that would do nothing: why, and the one change that makes it count. */
const stray = (at: string) => {
    const support = orderAt(at)!;
    const plan = strayFrom(support, orders.value);
    if (!plan) return null;
    const why = support.to ? `The unit in ${the(plan.at)} is not going to ${the(support.to)}, so this support does nothing.` : `The unit in ${the(plan.at)} is moving away, so this support does nothing.`;
    if (plan.action === 'hold') return { why, fix: `Move ${name(plan.at)} to ${name(support.to!)}`, order: { at: plan.at, action: 'move', to: support.to, convoy: !options.value[plan.at].move.includes(support.to!) } as Order };
    if (plan.action === 'move' && options.value[at].support[plan.at].includes(plan.to!)) return { why, fix: `Support ${name(plan.at)} to ${name(plan.to!)}`, order: { ...support, to: plan.to } };
    return { why };
};
// ---- an army at sea needs every fleet of the chain ----
const chain = (o: Order) => (o.action === 'move' && o.convoy && o.to ? carriers(o.at, o.to, props.state.units, props.power) : []);
const carries = (fleet: string, o: Order) => { const c = orderAt(fleet); return c?.action === 'convoy' && c.from === o.at && c.to === o.to; };
const voyage = (at: string) => {
    const move = orderAt(at)!;
    const fleets = chain(move);
    return fleets.length ? { idle: fleets.filter((u) => plays(props.power, u) && !carries(u.at, move)), others: fleets.filter((u) => !plays(props.power, u)) } : null;
};
const carry = (at: string, fleets: { at: string }[]) => { const { to } = orderAt(at)!; fleets.forEach((f) => set({ at: f.at, action: 'convoy', from: at, to })); };
const crossings = (at: string) => {
    const { move, convoyTo } = options.value[at];
    const far = convoyTo.filter((p) => !move.includes(p));
    const own = far.filter((p) => carriers(at, p, props.state.units, props.power).every((u) => plays(props.power, u)));
    return [
        { label: props.power === '*' ? 'By convoy' : 'By convoy, with your fleets', to: own },
        { label: 'By convoy, needs fleets of others', to: far.filter((p) => !own.includes(p)) },
        { label: 'By convoy, though it is next door', to: convoyTo.filter((p) => move.includes(p)) },
    ].filter((g) => g.to.length);
};
// ---- units of one power that get in each other's way. Legal, and sometimes meant, so only a remark ----
const owner = (at: string) => units.value.find((u) => u.at === at)?.power;
const jam = (at: string) => {
    const move = orderAt(at)!;
    if (move.action !== 'move' || !move.to) return '';
    const own = orders.value.filter((o) => o.at !== at && owner(o.at) === owner(at));
    const rival = own.find((o) => o.action === 'move' && o.to === move.to);
    if (rival) return `The unit in ${the(rival.at)} is going there too. With equal support, neither gets in.`;
    const stays = own.find((o) => o.at === move.to && o.action !== 'move');
    return stays ? `Your unit in ${the(stays.at)} stays there, so this move fails.` : '';
};
const DISBAND = '-';

function setBuild(at: string, kind: string) {
    const rest = orders.value.filter((o) => o.at !== at);
    orders.value = kind ? [...rest, { at, action: 'build', unit: kind as Kind }] : rest;
}
function setDisband(at: string, on: boolean) {
    const rest = orders.value.filter((o) => o.at !== at);
    orders.value = on ? [...rest, { at, action: 'disband' }] : rest;
}
// The button that was pressed is gone, so the keyboard goes on from what replaced it.
const done = useTemplateRef('done');
watch(() => props.ready, async (ready) => { await nextTick(); if (ready) done.value?.focus({ preventScroll: true }); });
/** What the player works on stays above the buttons, also when a second menu or a longer hint has just appeared. */
const rows = useTemplateRef('rows');
watch(() => [selected.value, selected.value && orderAt(selected.value)], async ([at]) => {
    await nextTick();
    if (at) rows.value?.querySelector('.unit.on')?.scrollIntoView({ block: 'nearest' });
});
function finishOrder(at: string) { selected.value = null; void nextTick(() => { selected.value = at; }); }
const missing = computed(() => orders.value.filter((o) => !isComplete(o)));
/** What sealing would mean, where that is easy to overlook. */
const remark = computed(() => {
    if (missing.value.length) return '';
    if (props.state.phase === 'orders' && orders.value.length && orders.value.every((o) => o.action === 'hold')) return ['', 'Your unit holds.', 'Both units hold.'][orders.value.length] ?? `All ${orders.value.length} units hold.`;
    const unused = props.state.phase === 'builds' && plan.value.owed > 0 ? plan.value.most - orders.value.length : 0;
    return unused > 0 ? `${unused} ${unused === 1 ? 'build' : 'builds'} not used.` : '';
});
const short = computed(() => (props.state.phase === 'builds' && plan.value.owed < 0 ? -plan.value.owed - orders.value.length : 0));
</script>

<template>
    <form data-seal @submit.prevent="emit('save', true)">
        <fieldset ref="rows" :disabled="ready || busy">
            <legend class="hidden">Your {{ state.phase }}</legend>
            <template v-if="state.phase === 'orders'">
                <div v-for="u in listed" :key="u.at" class="unit row" :data-at="u.at" :class="{ on: selected === u.at }" @click="press($event, u.at)">
                    <svg class="chip" viewBox="-18 -14 36 28" aria-hidden="true"><Piece :power="u.power" :type="u.type" /></svg>
                    <div>
                        <button type="button" class="who" :aria-pressed="selected === u.at" @click="selected = selected === u.at ? null : u.at">{{ kinds[u.type] }} in <b>{{ name(u.at) }}</b></button>
                        <div class="line" @focusin="selected = u.at">
                            <select class="pick" :aria-label="`Order for ${name(u.at)}`" :value="orderAt(u.at)!.action" @change="set({ at: u.at, action: value($event) as Order['action'] }); selected = u.at">
                                <option v-for="a in actionsFor(u, options[u.at])" :key="a.id" :value="a.id" :disabled="a.off">{{ a.text }}</option>
                            </select>
                            <select v-if="orderAt(u.at)!.action === 'move'" class="pick" :class="{ todo: !orderAt(u.at)!.to }" :aria-label="`Destination for ${name(u.at)}`" :value="orderAt(u.at)!.to ? `${orderAt(u.at)!.to}${orderAt(u.at)!.convoy ? '~' : ''}` : ''"
                                @change="set({ at: u.at, action: 'move', to: value($event).slice(0, 3), convoy: value($event).endsWith('~') })">
                                <option value="" disabled>pick on the map</option>
                                <option v-for="p in options[u.at].move" :key="p" :value="p">{{ name(p) }}</option>
                                <optgroup v-for="g in crossings(u.at)" :key="g.label" :label="g.label">
                                    <option v-for="p in g.to" :key="p" :value="`${p}~`">{{ name(p) }}, by convoy</option>
                                </optgroup>
                            </select>
                            <template v-for="action in (['support', 'convoy'] as const)" :key="action">
                                <select v-if="orderAt(u.at)!.action === action" class="pick" :class="{ todo: !isComplete(orderAt(u.at)!) }" :aria-label="`What ${name(u.at)} ${action === 'support' ? 'supports' : 'carries'}`"
                                    :value="isComplete(orderAt(u.at)!) ? `${orderAt(u.at)!.from}>${orderAt(u.at)!.to ?? ''}` : ''" @change="setPair(u.at, action, value($event)); selected = null">
                                    <option value="" disabled>{{ orderAt(u.at)!.from ? `${who(orderAt(u.at)!.from!)}, going where?` : action === 'support' ? 'pick a unit to help' : 'pick an army' }}</option>
                                    <optgroup v-for="g in pairs(u.at, action)" :key="g.label" :label="g.label">
                                        <option v-for="o in g.items" :key="o.value" :value="o.value">{{ o.text }}</option>
                                    </optgroup>
                                </select>
                            </template>
                        </div>
                        <p v-if="power === '*' && orderAt(u.at)!.action === 'hold'" class="aid"><button type="button" class="link" :aria-label="`Leave ${name(u.at)} out`" @click="emit('hold', u.at, false)">Leave it out</button></p>
                        <p v-if="backers(u.at).length" class="aid">Strength {{ backers(u.at).length + 1 }}, with {{ backers(u.at).join(' and ') }}.</p>
                        <p v-if="jam(u.at)" class="aid warn">{{ jam(u.at) }}</p>
                        <p v-if="stray(u.at)" class="aid warn">{{ stray(u.at)!.why }} <button v-if="stray(u.at)!.order" type="button" class="link" @click="set(stray(u.at)!.order!)">{{ stray(u.at)!.fix }}</button></p>
                        <template v-if="voyage(u.at)">
                            <p v-if="voyage(u.at)!.idle.length" class="aid warn">No fleet{{ power === '*' ? '' : ' of yours' }} carries this army yet. <button type="button" class="link" @click="carry(u.at, voyage(u.at)!.idle)">Carry it with {{ voyage(u.at)!.idle.map((f) => the(f.at)).join(' and ') }}</button></p>
                            <p v-if="voyage(u.at)!.others.length" class="aid warn">It also needs {{ voyage(u.at)!.others.map((f) => `${the(f.at)} (${powers[f.power].name})`).join(' and ') }}. Ask them to carry it.</p>
                        </template>
                        <p v-if="couldHelp(orderAt(u.at)!, orders, options, chain(orderAt(u.at)!).map((f) => f.at)).length" class="aid">
                            Add support from
                            <button v-for="h in couldHelp(orderAt(u.at)!, orders, options, chain(orderAt(u.at)!).map((f) => f.at))" :key="h" type="button" class="link" :aria-label="`Support this move from ${name(h)}`" @click="set({ at: h, action: 'support', from: u.at, to: orderAt(u.at)!.to })">{{ name(h) }}</button>
                        </p>
                    </div>
                </div>
                <label v-if="power === '*'" class="add">Add a unit
                    <select value="" @change="selected = value($event); emit('hold', value($event), true); ($event.target as HTMLSelectElement).value = ''">
                        <option value="" disabled>pick it here or on the map</option>
                        <optgroup v-for="g in others" :key="g.power" :label="powers[g.power].name"><option v-for="u in g.units" :key="u.at" :value="u.at">{{ kinds[u.type] }} in {{ name(u.at) }}</option></optgroup>
                    </select>
                </label>
            </template>

            <template v-else-if="state.phase === 'retreats'">
                <div v-for="u in units" :key="u.at" class="unit" :class="{ on: selected === u.at }" @focusin="selected = u.at" @click="emit('find', u.at)">
                    <svg class="chip" viewBox="-18 -14 36 28" aria-hidden="true"><Piece :power="u.power" :type="u.type" /></svg>
                    <label>{{ kinds[u.type] }} driven out of <b>{{ name(u.at) }}</b><template v-if="'attackedFrom' in u"> from {{ the(String(u.attackedFrom)) }}</template><br />
                        <select class="pick" :class="{ todo: !isComplete(orderAt(u.at)!) }" :value="orderAt(u.at)!.action === 'disband' ? DISBAND : (orderAt(u.at)!.to ?? '')" @change="set(value($event) === DISBAND ? { at: u.at, action: 'disband' } : { at: u.at, action: 'retreat', to: value($event) })">
                            <option value="" disabled>pick where to go</option>
                            <option v-for="p in (u as unknown as { options: string[] }).options" :key="p" :value="p">retreats to {{ name(p) }}</option>
                            <option :value="DISBAND">disbands</option>
                        </select>
                    </label>
                </div>
            </template>

            <template v-else-if="plan.owed > 0">
                <p class="ask">You can build {{ plan.most === 1 ? 'one unit' : `up to ${plan.most} units` }}.</p>
                <label v-for="h in plan.sites" :key="h" class="unit build"><b>{{ name(h) }}</b>
                    <select class="pick" :value="orderAt(h)?.unit ?? ''" :disabled="!orderAt(h) && orders.length >= plan.most" @change="setBuild(h, value($event))">
                        <option value="">builds nothing</option>
                        <option value="army">builds an army</option>
                        <option v-if="provinces[h].type === 'coast'" value="fleet">builds a fleet</option>
                    </select>
                </label>
            </template>

            <template v-else>
                <p class="ask">You have more units than supply centers. Choose {{ -plan.owed }} to disband.</p>
                <label v-for="u in units" :key="u.at" class="unit tick">
                    <input type="checkbox" :checked="!!orderAt(u.at)" :disabled="!orderAt(u.at) && orders.length >= -plan.owed" @change="setDisband(u.at, ($event.target as HTMLInputElement).checked)" />
                    {{ kinds[u.type] }} in {{ name(u.at) }}
                </label>
            </template>
        </fieldset>

        <div v-if="power === '*'" class="foot">
            <p v-if="missing.length" class="error">Finish the order for {{ missing.map((o) => name(o.at)).join(', ') }}.</p>
            <div class="buttons"><button class="main" :disabled="busy || !!missing.length || !listed.length">See what would happen</button><button v-if="sendable" type="button" @click="emit('send')">{{ sendable }}</button></div>
        </div>
        <div v-else class="foot">
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <p v-if="missing.length" class="error">Finish the order for <template v-for="(o, i) in missing" :key="o.at">{{ i ? ', ' : '' }}<button type="button" class="link" @click="finishOrder(o.at)">{{ name(o.at) }}</button></template>.</p>
            <p v-if="!ready && asked" class="error" role="alert">{{ remark }} You are the last, so sealing opens the turn at once, and it cannot be undone.</p>
            <p v-else-if="!ready && (last || remark)" class="remark">{{ last ? 'You are the last. ' : '' }}{{ remark }}</p>
            <div v-if="ready" class="sealed">
                <Seal class="wax" />
                <div>
                    <strong ref="done" role="status" tabindex="-1">Your orders are sealed</strong>
                    <button v-if="!opening" type="button" class="link" :disabled="busy" @click="emit('save', false)">Break the seal to change them</button>
                </div>
            </div>
            <div v-else class="buttons">
                <button class="seal" :disabled="busy || torn || !!missing.length || short > 0">{{ asked ? 'Yes, open the turn' : last ? 'Seal and open the turn' : 'Seal orders' }}</button>
                <button v-if="asked" type="button" @click="emit('wait')">Not yet</button>
                <span v-if="kept && !asked" class="note kept" aria-live="polite">{{ kept }}</span>
            </div>
        </div>
        <p v-if="!ready && !lesson && power !== '*'" class="note">
            {{ short > 0 ? `Pick ${short} more to disband before sealing.` : 'Your draft saves itself, and counts at the deadline even if you never seal it. The turn ends early once everyone has sealed.' }}
        </p>
    </form>
</template>

<style scoped>
form p { margin: 0; }
fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
.hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.unit { display: flex; align-items: flex-start; gap: 0.75rem; padding: 0.65rem var(--gutter); font-weight: 400; }
.unit > div { flex: 1; min-width: 0; }
.unit.on { background: var(--marked); }
.unit label { font-weight: 400; }
.unit b { font-weight: 600; }
.chip { flex: none; width: 2.4rem; margin-top: 0.5rem; }
.row { cursor: pointer; }
.add { padding: 0.65rem var(--gutter); }
.sealed strong:focus { outline: none; }
.who { min-height: 0; padding: 0; border: 0; background: none; font-weight: 400; text-align: left; }
.who:hover:not(:disabled) { background: none; text-decoration: underline; }
.line { display: flex; flex-wrap: wrap; gap: 0.2rem 0.6rem; }
.aid { margin-top: 0.35rem; font-size: 0.94rem; color: var(--soft); }
.aid .link { margin-right: 0.5rem; color: var(--ink); }
.warn { color: var(--wax); }
.build { align-items: center; }
.build b { flex: 0 0 7rem; }
.ask { padding: 0 var(--gutter) 0.4rem; }
.tick input { flex: none; }
.foot { position: sticky; bottom: 0; display: grid; gap: 0.6rem; padding: 0.85rem var(--gutter); background: var(--paper); }
.buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem 0.9rem; }
.kept { min-width: 0; }
.buttons button { white-space: nowrap; }
.unit { scroll-margin-block: 3.6rem 8.5rem; }
.seal { color: #fff; background: var(--wax); border-color: var(--wax); border-radius: 999px; padding-inline: 1.6rem; }
.seal:hover:not(:disabled) { background: #7f1a22; }
.sealed { display: flex; align-items: center; gap: 0.9rem; }
.sealed strong { display: block; font: 600 1.15rem/1.3 var(--display); }
.wax { flex: none; width: 3.6rem; animation: press 0.35s cubic-bezier(0.2, 0.9, 0.3, 1.2); }
.remark { font-weight: 500; }
form > .note { padding: 0 var(--gutter) 1.1rem; }
@keyframes press { from { transform: scale(1.7) rotate(-14deg); opacity: 0; } }
@media (max-height: 30rem) { .foot { gap: 0.3rem; padding-block: 0.5rem; } .seal { min-height: 2.4rem; padding-block: 0.4rem; } }
@media (prefers-reduced-motion: reduce) { .wax { animation: none; } }
@media (max-width: 40rem), (max-width: 56rem) and (orientation: portrait) {
    .foot { box-shadow: 0 -1px 0 var(--rule); }
    .seal { flex: none; }
    .foot { gap: 0.4rem; padding-block: 0.6rem; }
    .buttons { flex-wrap: wrap; gap: 0.3rem 0.6rem; }
    .kept { flex: 1 1 8rem; }
    .buttons button { padding-inline: 0.9rem; }
    .buttons .seal { padding-inline: 1.4rem; }
    /* The order goes beside the unit where there is room for both. */
    .row > div { display: flex; flex-wrap: wrap; align-items: center; gap: 0 0.6rem; }
    .row .aid { flex-basis: 100%; }
    .row { align-items: center; padding-block: 0.4rem; }
    .row .chip { align-self: flex-start; }
    .aid .link { padding-block: 0.45rem; }
}
</style>
