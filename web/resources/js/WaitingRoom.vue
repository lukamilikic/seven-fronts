<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { lastYearRule, type Game, type Seat } from './game.ts';
import { zone } from './time.ts';

/** A game before the seventh player has come. */
const props = defineProps<{ game: Game; seats: Seat[]; error?: string }>();
const seat = computed(() => props.seats.find((s) => s.mine));
const free = computed(() => 7 - props.seats.length);
const post = (url: string) => router.post(url, {}, { preserveScroll: true });
const sure = ref(false);
const copied = ref(false);
const copy = async () => { await navigator.clipboard.writeText(props.game.inviteUrl!); copied.value = true; };
/** What the host chose, where it is worth knowing before the first turn. */
const terms = computed(() => {
    const { orderHours, adjustHours, weekendsOff, timeZone, reliable, grace, reveal, anonymous, press } = props.game;
    return [
        `Orders: ${orderHours} hours. Retreats and builds: ${adjustHours} hours.`,
        weekendsOff && `Saturdays and Sundays do not count (${zone(timeZone)}).`,
        lastYearRule(props.game),
        reliable && 'Only for players who rarely miss a turn or give up.',
        grace && 'Once for each player, the game waits a day longer if they have saved nothing.',
        reveal && 'When it is over, all private messages and intercepts are opened to everyone.',
        anonymous && 'Names stay hidden until it is over.',
        press === 'public' && 'Messages go to everyone at once.',
        press === 'none' && 'There are no messages during the game.',
    ].filter(Boolean).join(' ');
});
</script>

<template>
    <main class="pad">
        <h1>{{ game.name }}</h1>
        <p>{{ seats.length }} of 7 players have joined. The game starts by itself when the seventh does, and powers are dealt at random.</p>
        <p>{{ terms }}</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <button v-if="!seat" class="main" @click="post(`/games/${game.id}/join`)">Join this game</button>
        <ol>
            <li v-for="s in seats" :key="s.id"><Link v-if="s.player" :href="`/players/${encodeURIComponent(s.player)}`">{{ s.player }}</Link><template v-else>Taken</template><span v-if="s.rating" class="note"> {{ s.rating }}</span><template v-if="s.mine"> (you)</template></li>
            <li v-for="n in free" :key="n" class="empty">Empty seat</li>
        </ol>
        <div v-if="game.inviteUrl" class="invite">
            <label>Invite link <input :value="game.inviteUrl" readonly @focus="($event.target as HTMLInputElement).select()" /></label>
            <button type="button" @click="copy">{{ copied ? 'Copied' : 'Copy link' }}</button>
        </div>
        <div v-if="game.isHost" class="host">
            <p>Not enough people? The computer can play the {{ free === 1 ? 'empty seat' : `${free} empty seats` }}. Computer players do not write or answer messages. Anyone can take over from them later.</p>
            <button type="button" @click="post(`/games/${game.id}/fill`)">Start now with {{ free }} computer {{ free === 1 ? 'player' : 'players' }}</button>
        </div>
        <p v-if="seat" class="go">
            <button v-if="!sure" type="button" class="link" @click="sure = true">{{ game.isHost ? 'Cancel this game' : 'Leave this game' }}</button>
            <template v-else>{{ game.isHost ? 'This closes the game for everyone.' : 'Your seat goes to someone else.' }} <button type="button" class="link" @click="post(`/games/${game.id}/leave`)">{{ game.isHost ? 'Cancel the game' : 'Leave' }}</button> <button type="button" class="link" @click="sure = false">Stay</button></template>
        </p>
    </main>
</template>

<style scoped>
main { width: min(100% - 2rem, 36rem); margin: 1.5rem auto; padding: 1.9rem 1.6rem 1.6rem; }
h1 { margin-bottom: 0.75rem; }
ol { list-style: none; margin: 1rem 0; padding: 0; }
li { padding: 0.45rem 0; border-top: 1px solid var(--rule); }
.empty { color: var(--soft); }
.host { margin-top: 1.4rem; padding-top: 1.1rem; border-top: 1px solid var(--rule); }
.go { margin: 1.4rem 0 0; }
.invite { display: flex; gap: 0.5rem; align-items: end; }
.invite label { flex: 1; min-width: 0; }
</style>
