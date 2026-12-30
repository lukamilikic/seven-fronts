<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { describe, provinces, type Order } from './board.ts';
import { stay } from './trouble.ts';

export interface Reader { name: string; seats: number[] }
/** Sends orders to someone as an idea. `real` are the orders the player has drafted for this turn, which nobody should learn by accident. */
const props = defineProps<{ gameId: number; plan: Order[]; real: Order[]; readers: Reader[]; turn: string; interceptable: boolean }>();
const reader = defineModel<number[] | null>('reader', { required: true });
/** What the plan depends on, in the sender's words. */
const words = defineModel<string>('words', { required: true });
const emit = defineEmits<{ leaves: []; stays: []; sent: [] }>();
const page = usePage<{ errors: Record<string, string> }>();
const busy = ref(false);
const lost = ref('');

const secret = (o: Order) => props.real.some((mine) => mine.at === o.at && describe(mine) === describe(o));
/** What the player has ticked or unticked by hand. Everything else is sent, except their own orders. */
const chosen = ref<Record<string, boolean>>({});
const key = (o: Order) => `${o.at} ${describe(o)}`;
const goes = (o: Order) => chosen.value[key(o)] ?? !secret(o);
const parcel = computed(() => props.plan.filter(goes));
watch(() => props.turn, () => { chosen.value = {}; });

const failed = (why: string) => { emit('stays'); lost.value = why; };
const send = () => { lost.value = ''; router.post(`/games/${props.gameId}/messages`, { seats: reader.value, plan: JSON.parse(JSON.stringify(parcel.value)), body: words.value }, {
    preserveState: true, preserveScroll: true, onStart: () => { busy.value = true; emit('leaves'); }, onFinish: () => { busy.value = false; },
    onError: () => emit('stays'), onNetworkError: () => { failed('Check your connection and try again.'); return false; }, onHttpException: stay(() => failed('The server is busy. Try again in a moment.')),
    onSuccess: () => { reader.value = null; words.value = ''; chosen.value = {}; emit('sent'); },
}); };
const name = computed(() => props.readers.find((r) => r.seats === reader.value || (reader.value && r.seats.join() === reader.value.join()))?.name);
</script>

<template>
    <form @submit.prevent="send">
        <h2>Send a plan</h2>
        <fieldset>
            <legend class="note">They see the ticked {{ turn }} orders on their map. It binds nobody.{{ interceptable ? ' It can be intercepted.' : '' }}</legend>
            <label v-for="o in plan" :key="key(o)"><input type="checkbox" :checked="goes(o)" @change="chosen[key(o)] = ($event.target as HTMLInputElement).checked" /><span>{{ provinces[o.at].name }}: {{ describe(o) }}<small v-if="secret(o)">This is your real order.</small></span></label>
        </fieldset>
        <label>To <select v-model="reader" required><option :value="null" disabled>choose a power</option><option v-for="r in readers" :key="r.name" :value="r.seats">{{ r.name }}</option></select></label>
        <label>Your words, if you like <textarea v-model="words" rows="1" maxlength="2000" placeholder="Only if this stays between us" /></label>
        <p v-if="Object.keys(page.props.errors).length" class="error" role="alert">{{ Object.values(page.props.errors)[0] }}</p>
        <p v-if="lost" class="error" role="alert">Not sent. {{ lost }}</p>
        <div class="go"><button class="main" :disabled="!reader || !parcel.length || busy">Send {{ parcel.length || '' }} {{ parcel.length === 1 ? 'order' : 'orders' }}{{ name ? ` to ${name === 'Everyone' ? 'everyone' : name}` : '' }}</button><span v-if="!parcel.length" class="note">Tick at least one order above.</span></div>
    </form>
</template>

<style scoped>
form { display: grid; gap: 0.7rem; justify-items: start; padding: 0.9rem var(--gutter) 1rem; border-top: 1px solid var(--rule); scroll-margin-top: 4.5rem; }
form > label { width: 100%; }
fieldset { width: 100%; border: 0; margin: 0; padding: 0; }
legend { padding: 0 0 0.3rem; }
fieldset label { display: flex; align-items: flex-start; gap: 0.6rem; padding: 0.35rem 0; font-weight: 400; }
fieldset input { flex: none; margin-top: 0.2rem; }
textarea { field-sizing: content; min-height: 2.75rem; max-height: 9rem; resize: none; }
.go { display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem 0.8rem; }
small { display: block; font-size: 0.9rem; color: var(--wax); }
p { margin: 0; }
</style>
