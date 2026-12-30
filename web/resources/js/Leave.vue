<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { nextTick, ref, useTemplateRef } from 'vue';
import FeedbackForm from './FeedbackForm.vue';
import type { Game, Seat } from './game.ts';

/** Giving up the seat, which is asked about once more, and reporting the game. */
const props = defineProps<{ game: Game; seat: Seat }>();
const sure = ref(false);
const reporting = ref(false);
const question = useTemplateRef('question');
async function ask() { sure.value = true; await nextTick(); question.value?.scrollIntoView({ block: 'center' }); question.value?.focus({ preventScroll: true }); }
const resign = () => { router.post(`/games/${props.game.id}/resign`, {}, { preserveScroll: true }); sure.value = false; };
</script>

<template>
    <section class="last">
        <template v-if="!seat.open && seat.alive">
            <p v-if="!sure"><button type="button" class="link" @click="ask">{{ game.practice ? 'End this practice game' : 'Give up my seat' }}</button></p>
            <div v-else ref="question" class="ask" tabindex="-1">
                <h2>{{ game.practice ? 'End this practice game?' : 'Give up your seat?' }}</h2>
                <p>{{ game.practice ? 'The game stops here.' : `Someone else can take it at once. Until then you can come back by saving orders.${game.rated ? ' Once it is taken, you lose as much rating as for a lost game, and 15 more.' : ''}` }}</p>
                <div class="ways"><button type="button" class="main" @click="sure = false">Keep playing</button><button type="button" @click="resign">{{ game.practice ? 'End it' : 'Give it up' }}</button></div>
            </div>
        </template>
        <p v-if="!game.practice"><button type="button" class="link" @click="reporting = !reporting">Report this game</button></p>
        <FeedbackForm v-if="reporting" :game="game.id" />
    </section>
</template>

<style scoped>
.ways { display: flex; flex-wrap: wrap; gap: 0.6rem; }
.ask { margin-bottom: 1rem; padding: 0.9rem; background: var(--marked); border-radius: 3px; }
.ask:focus { outline: none; }
.last > p:last-child { margin: 0; }
</style>
