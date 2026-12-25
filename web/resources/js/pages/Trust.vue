<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, useTemplateRef } from 'vue';
import { powers, type Report, type State } from '../board.ts';
import FeedbackForm from '../FeedbackForm.vue';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';

type Power = 'GB' | 'DE';
interface Round { choice: string; before: State; results: Report[]; after: Pick<State, 'units' | 'centers'> }
const props = defineProps<{ rumor: Power; rounds: Round[]; board: State | null; liar: Power | null }>();
const page = usePage<{ user: { name: string } | null }>();
const names = { LON: [545, 297], NTH: [596, 264], PAR: [588, 367], LOW: [559, 320], RHI: [644, 345], HAM: [662, 309] };

/** What just happened: first everyone's orders, a moment later what came of them, until the visitor goes on. */
const [first, second] = props.rounds;
const latest = second ?? first;
const settled = ref(false);
const deciding = ref(!latest);
const outcome = useTemplateRef('outcome');
let timer = 0;
onMounted(() => {
    if (!latest) return;
    outcome.value?.focus();
    timer = window.setTimeout(() => { settled.value = true; }, 2600);
});
onUnmounted(() => clearTimeout(timer));
const board = computed(() => (deciding.value ? props.board! : settled.value ? latest.after : latest.before));

const liarName = props.liar ? powers[props.liar].name : '';
const lost = first && (first.after.centers.PAR !== 'FR' ? 'Paris' : first.after.centers.LOW !== 'FR' ? 'the Low Countries' : '');
const kept = second?.choice === 'keep';
const messages: { from: Power; text: string }[] = first
    ? [{ from: 'GB', text: `${props.liar === 'GB' ? 'I lied to you last year, and I am asking anyway.' : 'I told you the truth last year.'} Help my fleet take Hamburg tonight. I am counting on you.` }]
    : [
        { from: 'GB', text: 'Germany marches on Paris tonight. Stay home and defend it.' },
        { from: 'DE', text: 'Britain is sailing for the Low Countries. Guard them! Paris is safe.' },
    ];
const answers = first
    ? [{ id: 'keep', text: 'Keep your word: help Britain' }, { id: 'break', text: 'Break it: take the Rhineland' }]
    : [{ id: 'GB', text: 'Trust Britain and stay in Paris' }, { id: 'DE', text: 'Trust Germany and leave Paris' }];

const busy = ref(false);
const send = (url: string, data = {}) => {
    busy.value = true;
    // Every answer opens a new scene, so the page starts afresh.
    router.post(url, data, { preserveState: 'errors', onFinish: () => { busy.value = false; } });
};
</script>

<template>
    <Head title="Who do you trust?" />
    <TopBar title="Demo" />
    <main class="table">
        <section class="board" aria-label="Map">
            <WorldMap :units="board.units" :centers="board.centers" :results="deciding || settled ? null : latest.results" :labels="names" focus="LOW" />
        </section>
        <aside class="pad">
            <template v-if="deciding">
                <header><h1>{{ first ? 'One year later, it is your turn' : 'Who do you trust?' }}</h1></header>
                <p v-if="first" class="lead">{{ lost === 'the Low Countries' ? 'You have won the Low Countries back. ' : '' }}You promised to help Britain. But the Rhineland is empty, and nobody is watching.</p>
                <p v-else class="lead">You are France, with one army. Tonight one of your neighbors is lying to you.</p>
                <blockquote v-for="m in messages" :key="m.from" :style="{ '--from': `var(--${m.from})` }"><b>{{ powers[m.from].name }}:</b> {{ m.text }}</blockquote>
                <p v-if="!first" class="note lead">You remember: last spring {{ powers[rumor].name }} broke a promise to Italy.</p>
                <div class="answers">
                    <button v-for="a in answers" :key="a.id" type="button" :disabled="busy" @click="send('/demo', { choice: a.id })">{{ a.text }}</button>
                </div>
            </template>

            <div v-else ref="outcome" class="outcome" tabindex="-1" role="status">
                <header><h1>{{ !settled ? 'All orders open at once' : !second ? `${liarName} lied` : kept ? 'You kept your word' : 'You broke your word' }}</h1></header>
                <template v-if="settled && !second">
                    <p class="lead">{{ lost ? `You believed them, and it cost you ${lost}.` : 'You saw it coming, and kept both provinces.' }}</p>
                    <blockquote :style="{ '--from': `var(--${props.liar})` }"><b>{{ liarName }}:</b> {{ lost ? 'Nothing personal. You would have done the same.' : 'You cannot blame me for trying.' }}</blockquote>
                    <div class="answers"><button type="button" class="main" @click="deciding = true">{{ lost ? 'Would you?' : 'Continue' }}</button></div>
                </template>
                <template v-else-if="settled">
                    <p class="lead">{{ kept ? 'Together you drove Germany out of Hamburg. Britain gained a province, and you gained someone who owes you.' : 'You gained the Rhineland. Britain attacked alone, and failed.' }}</p>
                    <blockquote :style="{ '--from': 'var(--GB)' }"><b>{{ powers.GB.name }}:</b> {{ kept ? 'You kept your word. I will remember that.' : 'You gave me your word.' }}</blockquote>
                </template>
            </div>

            <template v-if="second && settled">
                <section>
                    <h2>That was a computer. Next time, it will be a person.</h2>
                    <p>In a real game seven people write to each other in secret, and all orders open together. Nobody has to tell the truth.</p>
                    <div class="next">
                        <Link class="button main" :href="page.props.user ? '/' : '/register'">{{ page.props.user ? 'Go to your games' : 'Create an account' }}</Link>
                        <button type="button" :disabled="busy" @click="send('/demo/restart')">Play again</button>
                    </div>
                    <p class="note">The liar may be someone else next time. Or <Link href="/demo/year">play a full year against the computer</Link>, with your own orders.</p>
                </section>
                <section>
                    <h2>What did you think?</h2>
                    <FeedbackForm />
                </section>
            </template>
        </aside>
    </main>
</template>

<style scoped>
blockquote { margin: 0 var(--gutter) 0.7rem; padding: 0.6rem 0.9rem; border-left: 4px solid var(--from); background: color-mix(in srgb, var(--from) 13%, var(--paper)); }
/* The second message arrives a moment after the first. */
blockquote + blockquote { animation: arrive 0.4s 1.2s ease-out backwards; }
.answers { display: grid; gap: 0.6rem; padding: 0.3rem var(--gutter) 1.1rem; }
.outcome header { padding: 1.1rem var(--gutter) 0.9rem; }
.outcome:focus { outline: none; }
h2 { margin-bottom: 0.6rem; }
.next { display: flex; flex-wrap: wrap; gap: 0.6rem; margin-bottom: 0.9rem; }
.note { margin: 0; }
@keyframes arrive { from { opacity: 0; transform: translateY(0.6rem); } }
@media (prefers-reduced-motion: reduce) { blockquote + blockquote { animation: none; } }
</style>
