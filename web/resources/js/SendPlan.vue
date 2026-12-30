<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { describe, provinces, type Order } from './board.ts';

export interface Reader { name: string; seats: number[] }
/** Sends orders to someone as an idea. `real` are the orders the player has drafted for this turn, which nobody should learn by accident. */
const props = defineProps<{ gameId: number; plan: Order[]; real: Order[]; readers: Reader[]; turn: string; interceptable: boolean }>();
const reader = defineModel<number[] | null>('reader', { required: true });
const emit = defineEmits<{ sent: [] }>();
const page = usePage<{ errors: Record<string, string> }>();
/** What the plan depends on, in the sender's words. */
const words = ref('');
const busy = ref(false);

const secret = (o: Order) => props.real.some((mine) => mine.at === o.at && describe(mine) === describe(o));
/** What the player has ticked or unticked by hand. Everything else is sent, except their own orders. */
const chosen = ref<Record<string, boolean>>({});
const key = (o: Order) => `${o.at} ${describe(o)}`;
const goes = (o: Order) => chosen.value[key(o)] ?? !secret(o);
const parcel = computed(() => props.plan.filter(goes));
watch(() => props.turn, () => { chosen.value = {}; });

const send = () => router.post(`/games/${props.gameId}/messages`, { seats: reader.value, plan: JSON.parse(JSON.stringify(parcel.value)), body: words.value }, {
    preserveState: true, preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; },
    onSuccess: () => { reader.value = null; words.value = ''; chosen.value = {}; emit('sent'); },
});
</script>

<template>
    <form @submit.prevent="send">
        <h2>Send a plan</h2>
        <fieldset>
            <legend class="note">They see the ticked {{ turn }} orders on their map. It binds nobody.{{ interceptable ? ' It can be intercepted.' : '' }}</legend>
            <label v-for="o in plan" :key="key(o)"><input type="checkbox" :checked="goes(o)" @change="chosen[key(o)] = ($event.target as HTMLInputElement).checked" /><span>{{ provinces[o.at].name }}: {{ describe(o) }}<small v-if="secret(o)">This is your real order.</small></span></label>
        </fieldset>
        <label>To <select v-model="reader" required><option :value="null" disabled>choose a power</option><option v-for="r in readers" :key="r.name" :value="r.seats">{{ r.name }}</option></select></label>
        <label>Add a sentence, if you like <input v-model="words" maxlength="300" placeholder="Only if France goes north" /></label>
        <p v-if="Object.keys(page.props.errors).length" class="error" role="alert">{{ Object.values(page.props.errors)[0] }}</p>
        <button :disabled="!reader || !parcel.length || busy">{{ parcel.length ? `Send ${parcel.length} ${parcel.length === 1 ? 'order' : 'orders'}` : 'Tick what to send' }}</button>
    </form>
</template>

<style scoped>
form { display: grid; gap: 0.7rem; justify-items: start; padding: 0.9rem var(--gutter) 1rem; border-top: 1px solid var(--rule); scroll-margin-top: 4.5rem; }
form > label { width: 100%; }
fieldset { width: 100%; border: 0; margin: 0; padding: 0; }
legend { padding: 0 0 0.3rem; }
fieldset label { display: flex; align-items: flex-start; gap: 0.6rem; padding: 0.35rem 0; font-weight: 400; }
fieldset input { flex: none; margin-top: 0.2rem; }
small { display: block; font-size: 0.9rem; color: var(--wax); }
p { margin: 0; }
</style>
