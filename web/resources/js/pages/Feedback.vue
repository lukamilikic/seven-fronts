<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { when } from '../time.ts';
import TopBar from '../TopBar.vue';
const props = defineProps<{ rows: { id: number; player: string; body: string; at: string }[]; more: boolean }>();
const earlier = () => router.reload({ data: { show: props.rows.length + 50 } });
</script>

<template>
    <Head title="Feedback" />
    <TopBar />
    <main>
        <h1>Feedback</h1>
        <div class="pad">
            <article v-for="f in rows" :key="f.id">
                <h2>{{ f.player }} <span class="note">{{ when(f.at) }}</span></h2>
                <p>{{ f.body }}</p>
            </article>
            <p v-if="!rows.length">Nobody has sent feedback yet. Players send it from their settings page.</p>
            <button v-if="more" type="button" @click="earlier">Show more</button>
        </div>
    </main>
</template>

<style scoped>
main { width: min(100% - 2.8rem, 40rem); margin: 1.75rem auto 3rem; }
h1 { margin-bottom: 1.2rem; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; }
.pad { padding: 1.9rem 1.6rem 1.6rem; }
article + article { margin-top: 1.2rem; padding-top: 1.2rem; border-top: 1px solid var(--rule); }
h2 { margin-bottom: 0.4rem; font: 600 1rem/1.3 var(--text); letter-spacing: 0; }
p { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
button { margin-top: 1.4rem; }
</style>
