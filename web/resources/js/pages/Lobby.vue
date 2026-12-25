<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import TopBar from '../TopBar.vue';
import { when } from '../time.ts';

interface Row { id: number; name: string; status: string; players: number; orderHours: number; turn: string | null; deadline: string | null; unread: number }
defineProps<{ mine: Row[]; open: Row[]; vacant: Row[] }>();
const form = useForm({ name: '', is_public: true, order_hours: 24, adjust_hours: 12 });
const line = (g: Row) => {
    if (g.status === 'lobby') return `Waiting for players, ${g.players} of 7`;
    if (g.status === 'won') return 'Finished with a winner';
    if (g.status === 'drawn') return 'Finished in a draw';
    return `${g.turn}, due ${when(g.deadline!)}`;
};
</script>

<template>
    <Head title="Games" />
    <TopBar />
    <main>
        <div class="lists">
            <section v-for="list in [
                { title: 'Your games', rows: mine, empty: 'You are not in a game yet. Join one below, open an invite link, or start your own.' },
                { title: 'Open games', rows: open, empty: 'No public game is waiting for players right now.' },
                { title: 'Games that need a replacement', rows: vacant, empty: '' },
            ].filter((l) => l.rows.length || l.empty)" :key="list.title">
                <h2>{{ list.title }}</h2>
                <ul v-if="list.rows.length">
                    <li v-for="g in list.rows" :key="g.id">
                        <Link :href="`/games/${g.id}`">{{ g.name }}</Link>
                        <span>{{ line(g) }}</span>
                        <span class="note">{{ g.orderHours }} hours for orders<Link v-if="g.unread" class="unread" :href="`/games/${g.id}/messages`">{{ g.unread }} unread {{ g.unread === 1 ? 'message' : 'messages' }}</Link></span>
                    </li>
                </ul>
                <p v-else>{{ list.empty }}</p>
            </section>
        </div>
        <form @submit.prevent="form.post('/games')">
            <h2>Start a game</h2>
            <label>Name <input v-model="form.name" required maxlength="80" /></label>
            <p v-if="form.errors.name" class="error" role="alert">{{ form.errors.name }}</p>
            <label>Time for orders
                <select v-model="form.order_hours"><option v-for="h in [24, 48, 72]" :key="h" :value="h">{{ h }} hours</option></select>
            </label>
            <label>Time for retreats and builds
                <select v-model="form.adjust_hours"><option v-for="h in [12, 24]" :key="h" :value="h">{{ h }} hours</option></select>
            </label>
            <fieldset>
                <legend>Who can join</legend>
                <label><input v-model="form.is_public" type="radio" :value="true" /> Anyone</label>
                <label><input v-model="form.is_public" type="radio" :value="false" /> Only people with the invite link</label>
            </fieldset>
            <button class="main" :disabled="form.processing">Start game</button>
            <p class="note">It begins when seven players have joined. Powers are dealt at random.</p>
        </form>
    </main>
</template>

<style scoped>
main { display: grid; grid-template-columns: minmax(0, 1fr) 21rem; gap: 2rem; align-items: start; max-width: 72rem; margin: 0 auto; padding: 1rem; }
.lists { display: grid; gap: 2rem; }
h2 { margin-bottom: 0.5rem; }
li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 1rem; padding: 0.7rem 0; border-top: 1px solid var(--line); }
li a { font-weight: 700; font-size: 1.15rem; overflow-wrap: anywhere; }
li .note { grid-column: 1 / -1; }
li .unread { margin-left: 1rem; font-size: inherit; color: var(--seal); }
form { display: grid; gap: 0.8rem; padding: 1.25rem; background: var(--paper); border-radius: 4px; }
form h2, form p { margin: 0; }
fieldset { border: 0; margin: 0; padding: 0; }
legend { font-weight: 500; padding: 0; }
fieldset label { font-weight: 400; padding: 0.3rem 0; }
@media (max-width: 52rem) { main { grid-template-columns: minmax(0, 1fr); } }
</style>
