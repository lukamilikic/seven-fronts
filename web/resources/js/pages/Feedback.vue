<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import FeedbackForm from '../FeedbackForm.vue';
import { when } from '../time.ts';
import TopBar from '../TopBar.vue';
const props = defineProps<{ rows: { id: number; player: string | null; body: string; at: string }[] | null; more: boolean }>();
const earlier = () => router.reload({ data: { show: props.rows!.length + 50 } });
</script>

<template>
    <Head title="Feedback" />
    <TopBar />
    <main>
        <h1>Feedback</h1>
        <FeedbackForm class="pad" />
        <section v-if="rows" class="pad">
            <h2>From players</h2>
            <article v-for="f in rows" :key="f.id">
                <h3>{{ f.player ?? 'No account' }} <span class="note">{{ when(f.at) }}</span></h3>
                <p class="body">{{ f.body }}</p>
            </article>
            <p v-if="!rows.length">Nobody has sent feedback yet.</p>
            <button v-if="more" type="button" @click="earlier">Show more</button>
        </section>
    </main>
</template>

<style scoped>
main { width: min(100% - 2.8rem, 40rem); margin: 1.75rem auto 3rem; }
h1 { margin-bottom: 1.2rem; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; }
.pad { padding: 1.9rem 1.6rem 1.6rem; }
.pad + .pad { margin-top: 1.4rem; }
article { margin-top: 1.1rem; padding-top: 1.1rem; border-top: 1px solid var(--rule); }
h2 { margin-bottom: 1.1rem; }
h3 { margin-bottom: 0.3rem; }
.body { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
section > button { margin-top: 1.4rem; }
</style>
