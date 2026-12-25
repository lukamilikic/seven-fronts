<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { when } from '../time.ts';
import TopBar from '../TopBar.vue';
const props = defineProps<{ rows: { id: number; player: string; body: string; at: string }[] | null; more: boolean }>();
const earlier = () => router.reload({ data: { show: props.rows!.length + 50 } });
const form = useForm({ body: '' });
const send = () => form.post('/feedback', { preserveScroll: true, preserveState: true, onSuccess: () => form.reset() });
</script>

<template>
    <Head title="Feedback" />
    <TopBar />
    <main>
        <h1>Feedback</h1>
        <form class="pad" @submit.prevent="send">
            <label for="body">What is broken, confusing or missing?</label>
            <textarea id="body" v-model="form.body" rows="5" maxlength="2000" required />
            <p v-if="form.errors.body" class="error" role="alert">{{ form.errors.body }}</p>
            <button class="main" :disabled="form.processing || !form.body.trim()">Send feedback</button>
            <span v-if="form.wasSuccessful && !form.body" role="status">Sent. Thank you.</span>
            <p class="note">Only the owner of this site reads it, with your username.</p>
        </form>
        <section v-if="rows" class="pad">
            <h2>From players</h2>
            <article v-for="f in rows" :key="f.id">
                <h3>{{ f.player }} <span class="note">{{ when(f.at) }}</span></h3>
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
form button { margin: 0.9rem 1rem 0 0; }
form p { margin: 0.9rem 0 0; }
article { margin-top: 1.1rem; padding-top: 1.1rem; border-top: 1px solid var(--rule); }
h2 { margin-bottom: 1.1rem; }
h3 { margin-bottom: 0.3rem; }
.body { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
section > button { margin-top: 1.4rem; }
</style>
