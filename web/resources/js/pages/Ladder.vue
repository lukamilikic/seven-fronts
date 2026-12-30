<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import TopBar from '../TopBar.vue';
defineProps<{ players: { name: string; rating: number; games: number }[] }>();
const page = usePage<{ user: { name: string } }>();
</script>

<template>
    <Head title="Players" />
    <TopBar />
    <main>
        <h1>Players</h1>
        <section class="pad">
            <p class="note">Everyone starts at 1000. Public games with at least four people are rated: a win among equals brings 86, a draw between three brings 19, and going home with nothing costs 14. <a href="/rules#section-14" target="_blank">How it is worked out</a></p>
            <table v-if="players.length">
                <thead><tr><th class="n">#</th><th>Player</th><th class="n">Rated games</th><th class="n">Rating</th></tr></thead>
                <tbody>
                    <tr v-for="p in players" :key="p.name" :class="{ you: p.name === page.props.user.name }">
                        <td class="n">{{ players.findIndex((q) => q.rating === p.rating) + 1 }}</td><td><Link :href="`/players/${encodeURIComponent(p.name)}`">{{ p.name }}</Link></td><td class="n">{{ p.games }}</td><td class="n"><b>{{ p.rating }}</b></td>
                    </tr>
                </tbody>
            </table>
            <p v-else>Nobody has finished a rated game yet. The first one starts this list.</p>
        </section>
    </main>
</template>

<style scoped>
main { --focus: var(--pencil); width: min(100% - 2.8rem, 46rem); margin: 1.75rem auto 3rem; }
h1 { margin-bottom: 1.2rem; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; }
.pad { --focus: #1c6ea4; padding: 1.9rem 1.6rem 1.6rem; }
table { width: 100%; border-collapse: collapse; }
th { text-align: left; font-weight: 500; color: var(--soft); }
td { padding: 0.55rem 0.8rem 0.55rem 0; border-top: 1px solid var(--rule); overflow-wrap: anywhere; }
.n { text-align: right; font-variant-numeric: tabular-nums; }
.n:first-child { width: 2.6rem; padding-right: 1rem; }
.n:last-child { padding-right: 0; }
.you td { background: var(--marked); }
</style>
