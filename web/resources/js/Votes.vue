<script setup lang="ts">
import { router } from '@inertiajs/vue3';

/** What needs everyone's agreement: a draw (11.2), or more time. */
const props = defineProps<{ mine: { voted: boolean; drawProposed: boolean; time: { mine: boolean; for: number; of: number; more: boolean } }; practice: boolean; phase: { id: number; extraDays: number } }>();
const vote = (agree: boolean) => router.put(`/phases/${props.phase.id}/draw`, { agree }, { preserveScroll: true });
const voteTime = (agree: boolean) => router.put(`/phases/${props.phase.id}/time`, { agree }, { preserveScroll: true });
</script>

<template>
    <section>
        <h2>Draw</h2>
        <p v-if="mine.voted">You have voted for a draw. Votes are secret, and expire when this phase ends.</p>
        <p v-else-if="mine.drawProposed">Someone has proposed a draw. It passes if every surviving player agrees before this phase ends.</p>
        <p v-else>If every surviving player agrees in the same phase, the game ends and they share it. Computer players have no vote.</p>
        <button v-if="mine.voted" type="button" @click="vote(false)">Withdraw my vote</button>
        <button v-else type="button" @click="vote(true)">{{ mine.drawProposed ? 'Vote for the draw' : 'Propose a draw' }}</button>
    </section>

    <section v-if="!practice && (mine.time.more || phase.extraDays)">
        <h2>More time</h2>
        <p v-if="!mine.time.more">This phase cannot get any longer.</p>
        <template v-else>
            <p>If every surviving player agrees, this deadline moves by three days. {{ mine.time.for ? `${mine.time.for} of ${mine.time.of} want that now.` : 'Good for holidays and hard decisions.' }}</p>
            <button type="button" @click="voteTime(!mine.time.mine)">{{ mine.time.mine ? 'Withdraw my vote' : mine.time.for ? 'Agree to three more days' : 'Ask for three more days' }}</button>
        </template>
    </section>
</template>

<style scoped>
h2 { margin-bottom: 0.6rem; }
</style>
