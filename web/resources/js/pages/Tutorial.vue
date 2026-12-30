<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import { powers, provinces, type Report, type State } from '../board.ts';
import { useDrafting } from '../drafting.ts';
import { sights, standing, type After } from '../explain.ts';
import { play } from '../sound.ts';
import Emblem from '../Emblem.vue';
import OrdersForm from '../OrdersForm.vue';
import Results from '../Results.vue';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';

const props = defineProps<{
    power: string;
    step: { number: number; last: boolean; lesson: number; lessons: number; title: string; goal: string; message: string | null; state: State };
    attempt: { passed: boolean; text: string; results: Report[]; after: After } | null;
}>();
const page = usePage<{ errors: Record<string, string> }>();
const error = computed(() => Object.values(page.props.errors)[0]);
const { orders, selected, highlighted, hint, warned, pick, actions, act, reset } = useDrafting(() => ({ state: props.step.state, power: props.power, saved: null, open: !props.attempt }));
reset();

const pointed = ref<string | null>(null);
const busy = ref(false);
const outcome = useTemplateRef('outcome');
function seal() {
    busy.value = true;
    play('seal');
    router.post(`/tutorial/${props.step.number}`, { orders: JSON.parse(JSON.stringify(orders.value)) }, {
        onSuccess: async () => { await nextTick(); outcome.value?.focus(); },
        onFinish: () => { busy.value = false; },
    });
}
const { state } = props.step;
const turn = computed(() => { const { season, year, phase } = props.step.state; return `${season === 'spring' ? 'Spring' : 'Autumn'} ${year}${phase === 'orders' ? '' : ` ${phase}`}`; });
/** The lesson's units, and every place it talks about. */
const focus = [...standing(props.power, state), ...Object.keys(provinces).filter((id) => `${props.step.goal} ${props.step.message ?? ''}`.includes(provinces[id].name))];
const hushed = ref(true);
</script>

<template>
    <Head title="Learn to play" />
    <TopBar title="Learn to play" />
    <main class="table">
        <section class="board" aria-label="Map">
            <WorldMap skips
                :units="step.state.units" :dislodged="step.state.phase === 'retreats' ? step.state.dislodged : []" :centers="step.state.centers" :after="attempt?.after" :orders :results="attempt?.results" :selected :targets="highlighted"
                :focus :frame="attempt ? sights(power, step.state, attempt.results) : undefined" :hint :actions :pointed @pick="pick" @act="act" @settled="hushed = false"
            />
        </section>
        <aside class="pad">
            <header>
                <div>
                    <h1>{{ step.title }}</h1>
                    <p class="note">Lesson {{ step.lesson }} of {{ step.lessons }}, {{ turn }}</p>
                </div>
            </header>

            <template v-if="!attempt">
                <p class="lead goal">{{ step.goal }}</p>
                <blockquote v-if="step.message">
                    <p><Emblem power="GB" /><b>{{ powers.GB.name }}</b></p>
                    <p>{{ step.message }}</p>
                </blockquote>
                <p v-if="hint" class="note lead tell" :class="{ warned }">{{ hint }}</p>
                <OrdersForm v-model:orders="orders" v-model:selected="selected" :state="step.state" :power :ready="false" :saved="false" dirty :busy :error lesson @save="seal" />
            </template>

            <template v-else>
                <div ref="outcome" class="outcome" tabindex="-1" role="status">
                    <h2>{{ !attempt.passed ? 'Not quite' : step.last ? 'You have passed the tutorial' : 'Done' }}</h2>
                    <p>{{ attempt.text }}</p>
                </div>
                <div class="next">
                    <Link v-if="!attempt.passed" class="button main" :href="`/tutorial/${step.number}`">Try again</Link>
                    <Link v-else-if="step.last" class="button main" href="/tutorial/leave">Go and play</Link>
                    <Link v-else class="button main" :href="`/tutorial/${step.number + 1}`">Continue</Link>
                </div>
                <Results class="later" :class="{ hushed }" v-model:pointed="pointed" :results="attempt.results" :mine="power" :before="step.state" :after="attempt.after" />
            </template>

            <p v-if="!(attempt?.passed && step.last)" class="note leave"><Link href="/tutorial/leave">Leave the tutorial</Link></p>
        </aside>
    </main>
</template>

<style scoped>
.warned { color: var(--wax); font-weight: 500; }
.lead.goal { padding-bottom: 0.8rem; }
blockquote { margin: 0 var(--gutter) 0.9rem; padding: 0.7rem 0.9rem; background: color-mix(in srgb, var(--GB) 14%, var(--paper)); }
blockquote p { margin: 0; }
.outcome { padding: 0 var(--gutter); }
.outcome:focus { outline: none; }
.outcome h2 { margin-bottom: 0.4rem; }
.outcome p { margin: 0; }
.next { padding: 1rem var(--gutter); }
.leave { margin: 0; padding: 0.8rem var(--gutter) 1.2rem; border-top: 1px solid var(--rule); }
</style>
