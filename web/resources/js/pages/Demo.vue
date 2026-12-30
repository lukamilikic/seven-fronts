<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, useTemplateRef } from 'vue';
import { builds, powers, type Report, type State } from '../board.ts';
import { useDrafting } from '../drafting.ts';
import { sights, standing, type After } from '../explain.ts';
import { play } from '../sound.ts';
import Story from '../Story.vue';
import FeedbackForm from '../FeedbackForm.vue';
import OrdersForm from '../OrdersForm.vue';
import Results from '../Results.vue';
import Emblem from '../Emblem.vue';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';

const props = defineProps<{ power: string; state: State; turn: string; ended: boolean; played: { state: State; results: Report[]; after: After } | null }>();
const page = usePage<{ user: { name: string } | null; errors: Record<string, string> }>();
const error = computed(() => Object.values(page.props.errors)[0]);
/** The board on the table: the last one with its orders opened, until the visitor goes on. */
const board = props.played?.state ?? props.state;
const { orders, selected, highlighted, hint, warned, pick, actions, act, reset } = useDrafting(() => (props.played || props.ended ? null : { state: props.state, power: props.power, saved: null, open: true }));
reset();

const pointed = ref<string | null>(null);
const busy = ref(false);
const outcome = useTemplateRef('outcome');
onMounted(() => { outcome.value?.focus(); if (props.played) play('open'); });
const send = (url: string, data = {}) => {
    busy.value = true;
    // A new board needs a fresh page. After an error the drafted orders stay.
    router.post(url, data, { preserveState: 'errors', onFinish: () => { busy.value = false; } });
};
const seal = () => { play('seal'); send('/demo/year', { turn: props.turn, orders: JSON.parse(JSON.stringify(orders.value)) }); };

const label = computed(() => `${board.season === 'spring' ? 'Spring' : 'Autumn'} ${board.year}${board.phase === 'orders' ? '' : ` ${board.phase}`}`);
const ranked = Object.keys(powers).map((power) => ({ power, centers: Object.values(props.state.centers).filter((p) => p === power).length })).sort((a, b) => b.centers - a.centers);
const mine = ranked.find((r) => r.power === props.power)!.centers;
const first = !props.played && props.turn === 'spring 1939 orders';
const last = props.turn.startsWith('autumn') && props.state.phase === 'orders';
const building = props.state.phase === 'builds' && builds(props.state, props.power).owed > 0;
const grew = props.state.units.filter((u) => u.power === props.power).length > powers[props.power].units.length;
const focus = standing(props.power, board);
const hushed = ref(!!props.played);
</script>

<template>
    <Head title="Demo" />
    <TopBar title="Demo" />
    <main class="table">
        <section class="board" aria-label="Map">
            <WorldMap skips :units="board.units" :dislodged="board.phase === 'retreats' ? board.dislodged : []" :centers="board.centers" :after="played?.after" :orders :results="played?.results" :selected :targets="highlighted" :focus :frame="played ? sights(power, played.state, played.results) : undefined" :hint :actions :pointed @pick="pick" @act="act" @settled="hushed = false" />
        </section>
        <aside class="pad">
            <header>
                <div>
                    <h1>{{ ended && !played ? 'That was the demo' : label }}</h1>
                    <p class="note">{{ powers[power].name }} owns {{ mine }} supply {{ mine === 1 ? 'center' : 'centers' }}</p>
                </div>
            </header>

            <template v-if="played">
                <div ref="outcome" class="next" tabindex="-1" role="status">
                    <p>All orders are open. The map shows what everyone wrote, and what came of it.</p>
                    <Link class="button main" href="/demo/year">Continue</Link>
                </div>
                <Story class="later" :class="{ hushed }" v-model:pointed="pointed" :power :before="played.state" :results="played.results" :after="played.after" />
                <Results class="later" :class="{ hushed }" v-model:pointed="pointed" :results="played.results" :mine="power" :before="played.state" />
            </template>

            <template v-else-if="ended">
                <p class="lead">In a real game the other six are people. You write to them, make deals, and find out who keeps them. It goes on until someone owns 18 centers.</p>
                <p v-if="!grew" class="lead">The more centers you own at the end of a year, the more units you can have. New ones are built in the centers you started with.</p>
                <div class="next">
                    <Link v-if="page.props.user" class="button main" href="/">Go to your games</Link>
                    <Link v-else class="button main" href="/register">Create an account</Link>
                </div>
                <section>
                    <h2>What did you think?</h2>
                    <FeedbackForm />
                </section>
                <section>
                    <h2>Supply centers</h2>
                    <ol><li v-for="r in ranked" :key="r.power" :class="{ you: r.power === power }"><span><Emblem :power="r.power" />{{ powers[r.power].name }}{{ r.power === power ? ' (you)' : '' }}</span>{{ r.centers }}</li></ol>
                </section>
            </template>

            <template v-else>
                <p v-if="first" class="lead">You play {{ powers[power].name }}, and the computer plays the other six powers. Win supply centers, the provinces with a dot or a star, by standing in them after an autumn turn. The demo is one year: two rounds of orders, then building.</p>
                <p v-else-if="last" class="lead">This is the last round of orders. End it in supply centers you do not own yet, and they are yours. Each one lets you build a new unit.</p>
                <p v-else-if="building" class="lead">You own more centers than you have units, so you can build. New units appear only in the centers you started with, marked with a star, and only where you still own them and they are empty.</p>
                <p v-if="hint" class="note lead tell" :class="{ warned }">{{ hint }}</p>
                <OrdersForm v-model:orders="orders" v-model:selected="selected" :state :power :ready="false" :saved="false" dirty :busy :error lesson @save="seal" />
            </template>

            <p v-if="!first" class="note again"><button type="button" class="link" :disabled="busy" @click="send('/demo/year/restart')">Start over</button></p>
        </aside>
    </main>
</template>

<style scoped>
.warned { color: var(--wax); font-weight: 500; }
.next { padding: 0 var(--gutter) 1rem; }
.next:focus { outline: none; }
ol { list-style: none; margin: 0; padding: 0; }
li { display: flex; justify-content: space-between; padding: 0.45rem 0; border-top: 1px solid var(--rule); font-variant-numeric: tabular-nums; }
h2 { margin-bottom: 0.6rem; }
.you { font-weight: 600; }
.again { margin: 0; padding: 0.8rem var(--gutter) 1.2rem; border-top: 1px solid var(--rule); }
</style>
