<script setup lang="ts">
import { computed } from 'vue';
import { builds, isComplete, optionsFor, powers, provinces, type Kind, type Options, type Order, type State } from './board.ts';

const props = defineProps<{ state: State; power: string; ready: boolean; saved: boolean; dirty: boolean; busy: boolean; error?: string }>();
const orders = defineModel<Order[]>('orders', { required: true });
const selected = defineModel<string | null>('selected', { required: true });
const emit = defineEmits<{ save: [ready: boolean] }>();

const name = (id: string) => provinces[id].name;
const units = computed(() => (props.state.phase === 'retreats' ? (props.state.dislodged ?? []).filter((d) => d.options.length) : props.state.units).filter((u) => u.power === props.power));
const options = computed<Record<string, Options>>(() =>
    props.state.phase === 'orders' ? Object.fromEntries(units.value.map((u) => [u.at, optionsFor(u, props.state.units)])) : {});
const plan = computed(() => builds(props.state, props.power));
const orderAt = (at: string) => orders.value.find((o) => o.at === at);
const set = (order: Order) => { orders.value = orders.value.map((o) => (o.at === order.at ? order : o)); };
const value = (e: Event) => (e.target as HTMLSelectElement).value;

const actions = (at: string, type: Kind) => [
    { id: 'hold', text: 'Hold' },
    { id: 'move', text: 'Move' },
    { id: 'support', text: 'Support', off: !Object.keys(options.value[at].support).length },
    ...(type === 'fleet' && provinces[at].type === 'sea' ? [{ id: 'convoy', text: 'Convoy', off: !Object.keys(options.value[at].convoy).length }] : []),
];
const unitAt = (at: string) => { const u = props.state.units.find((x) => x.at === at)!; return `${kinds[u.type]}, ${name(at)} (${powers[u.power].name})`; };
const kinds = { army: 'Army', fleet: 'Fleet' };
const HOLD = '-'; // the menu's value for "to hold", which an order stores as null
const DISBAND = '-';

function setBuild(at: string, kind: string) {
    const rest = orders.value.filter((o) => o.at !== at);
    orders.value = kind ? [...rest, { at, action: 'build', unit: kind as Kind }] : rest;
}
function setDisband(at: string, on: boolean) {
    const rest = orders.value.filter((o) => o.at !== at);
    orders.value = on ? [...rest, { at, action: 'disband' }] : rest;
}
const missing = computed(() => orders.value.filter((o) => !isComplete(o)));
const short = computed(() => (props.state.phase === 'builds' && plan.value.owed < 0 ? -plan.value.owed - orders.value.length : 0));
</script>

<template>
    <form @submit.prevent="emit('save', true)">
        <fieldset :disabled="ready || busy">
            <legend class="hidden">Your {{ state.phase }}</legend>
            <template v-if="state.phase === 'orders'">
                <div v-for="u in units" :key="u.at" class="unit" :class="{ on: selected === u.at }">
                    <button type="button" class="link" :aria-pressed="selected === u.at" @click="selected = selected === u.at ? null : u.at">{{ kinds[u.type] }}, {{ name(u.at) }}</button>
                    <div class="menus">
                        <select :aria-label="`Order for ${name(u.at)}`" :value="orderAt(u.at)!.action" @change="set({ at: u.at, action: value($event) as Order['action'] }); selected = u.at">
                            <option v-for="a in actions(u.at, u.type)" :key="a.id" :value="a.id" :disabled="a.off">{{ a.text }}</option>
                        </select>
                        <select v-if="orderAt(u.at)!.action === 'move'" :aria-label="`Destination for ${name(u.at)}`" :value="orderAt(u.at)!.to ? `${orderAt(u.at)!.to}${orderAt(u.at)!.convoy ? '~' : ''}` : ''"
                            @change="set({ at: u.at, action: 'move', to: value($event).slice(0, 3), convoy: value($event).endsWith('~') })">
                            <option value="" disabled>Choose where</option>
                            <option v-for="p in options[u.at].move" :key="p" :value="p">{{ name(p) }}</option>
                            <optgroup v-if="options[u.at].convoyTo.length" label="By convoy">
                                <option v-for="p in options[u.at].convoyTo" :key="p" :value="`${p}~`">{{ name(p) }}, by convoy</option>
                            </optgroup>
                        </select>
                        <template v-for="action in (['support', 'convoy'] as const)" :key="action">
                            <template v-if="orderAt(u.at)!.action === action">
                                <select :aria-label="`Unit to ${action} from ${name(u.at)}`" :value="orderAt(u.at)!.from ?? ''" @change="set({ at: u.at, action, from: value($event) })">
                                    <option value="" disabled>Choose a unit</option>
                                    <option v-for="(_, from) in options[u.at][action]" :key="from" :value="from">{{ unitAt(from) }}</option>
                                </select>
                                <select v-if="orderAt(u.at)!.from" :aria-label="`Where the ${action} from ${name(u.at)} goes`" :value="orderAt(u.at)!.to === undefined ? '' : (orderAt(u.at)!.to ?? HOLD)"
                                    @change="set({ at: u.at, action, from: orderAt(u.at)!.from, to: value($event) === HOLD ? null : value($event) })">
                                    <option value="" disabled>{{ action === 'support' ? 'Hold or move?' : 'Choose where' }}</option>
                                    <option v-for="to in options[u.at][action][orderAt(u.at)!.from!]" :key="to ?? HOLD" :value="to ?? HOLD">{{ to ? `to ${name(to)}` : 'to hold' }}</option>
                                </select>
                            </template>
                        </template>
                    </div>
                </div>
            </template>

            <template v-else-if="state.phase === 'retreats'">
                <div v-for="u in units" :key="u.at" class="unit">
                    <label>{{ kinds[u.type] }} driven out of {{ name(u.at) }}
                        <select :value="orderAt(u.at)!.action === 'disband' ? DISBAND : (orderAt(u.at)!.to ?? '')" @change="set(value($event) === DISBAND ? { at: u.at, action: 'disband' } : { at: u.at, action: 'retreat', to: value($event) })">
                            <option value="" disabled>Choose where to go</option>
                            <option v-for="p in (u as unknown as { options: string[] }).options" :key="p" :value="p">Retreat to {{ name(p) }}</option>
                            <option :value="DISBAND">Disband</option>
                        </select>
                    </label>
                </div>
            </template>

            <template v-else-if="plan.owed > 0">
                <p>You can build {{ plan.most === 1 ? 'one unit' : `up to ${plan.most} units` }}.</p>
                <label v-for="h in plan.sites" :key="h" class="unit">{{ name(h) }}
                    <select :value="orderAt(h)?.unit ?? ''" :disabled="!orderAt(h) && orders.length >= plan.most" @change="setBuild(h, value($event))">
                        <option value="">Build nothing</option>
                        <option value="army">Army</option>
                        <option v-if="provinces[h].type === 'coast'" value="fleet">Fleet</option>
                    </select>
                </label>
            </template>

            <template v-else>
                <p>You have more units than supply centers. Choose {{ -plan.owed }} to disband.</p>
                <label v-for="u in units" :key="u.at" class="unit tick">
                    <input type="checkbox" :checked="!!orderAt(u.at)" :disabled="!orderAt(u.at) && orders.length >= -plan.owed" @change="setDisband(u.at, ($event.target as HTMLInputElement).checked)" />
                    {{ kinds[u.type] }}, {{ name(u.at) }}
                </label>
            </template>
        </fieldset>

        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <p v-if="missing.length" class="error">Finish the order for {{ missing.map((o) => name(o.at)).join(', ') }}.</p>
        <div v-if="ready" class="seal">
            <span class="wax" aria-hidden="true"><svg viewBox="0 0 60 60"><path d="M30 3c6 0 8 4 13 5s9 4 10 9 5 7 4 13-3 7-4 12-5 8-10 9-7 5-13 5-8-3-13-4-8-5-9-10-5-7-4-13 3-7 4-12 5-8 10-9 6-5 12-5Z" /><path class="mark" d="M18 23h24v16H18ZM18 23l12 9 12-9" /></svg></span>
            <div>
                <strong role="status">Your orders are sealed</strong>
                <button type="button" class="link" :disabled="busy" @click="emit('save', false)">Break the seal to change them</button>
            </div>
        </div>
        <div v-else class="buttons">
            <button class="wax-button" :disabled="busy || !!missing.length || short > 0">Seal orders</button>
            <button type="button" :disabled="busy || !!missing.length || !dirty" @click="emit('save', false)">Save draft</button>
        </div>
        <p v-if="!ready" class="note">
            {{ !dirty ? 'Saved.' : saved ? 'You have unsaved changes.' : 'Nothing is saved yet.' }}
            {{ short > 0 ? `Pick ${short} more to disband before sealing.` : 'A saved draft still counts at the deadline. Sealing says you are done, and the turn ends early once everyone has sealed.' }}
        </p>
    </form>
</template>

<style scoped>
form { display: grid; gap: 0.75rem; }
form p { margin: 0; }
fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
.hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.unit { display: block; padding: 0.55rem 0.6rem; border-top: 1px solid var(--sea); }
.unit.on { background: color-mix(in oklab, var(--pick) 35%, var(--paper)); }
.unit > .link { text-decoration: none; font-weight: 700; }
.menus { display: grid; grid-template-columns: 6.2rem minmax(0, 1fr); gap: 0 0.4rem; }
.menus select:nth-child(3) { grid-column: 2; }
.tick { font-weight: 400; }
.tick input { width: 1.1rem; height: 1.1rem; margin-right: 0.4rem; vertical-align: -0.15rem; }
.buttons { display: flex; gap: 0.6rem; flex-wrap: wrap; }
.wax-button { color: #fff; background: var(--seal); border-color: var(--seal); border-radius: 999px; padding-inline: 1.4rem; }
.wax-button:hover:not(:disabled) { background: #7f1a28; }
.seal { display: flex; align-items: center; gap: 0.9rem; }
.seal strong { display: block; font-size: 1.15rem; }
.wax svg { display: block; width: 4.2rem; fill: var(--seal); animation: press 0.35s cubic-bezier(0.2, 0.9, 0.3, 1.2); }
.wax .mark { fill: none; stroke: #e2a5ab; stroke-width: 2.2; stroke-linejoin: round; }
@keyframes press { from { transform: scale(1.7) rotate(-14deg); opacity: 0; } }
@media (prefers-reduced-motion: reduce) { .wax svg { animation: none; } }
</style>
