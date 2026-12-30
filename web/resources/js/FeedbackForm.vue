<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
const props = defineProps<{ game?: number }>();
const page = usePage<{ user: { name: string } | null }>();
const form = useForm({ body: '' });
const send = () => form.transform((d) => (props.game ? { ...d, game_id: props.game } : d)).post('/feedback', { preserveScroll: true, preserveState: true, onSuccess: () => form.reset() });
</script>

<template>
    <form @submit.prevent="send">
        <label for="body">{{ game ? 'What is wrong in this game?' : 'What is broken, confusing or missing?' }}</label>
        <textarea id="body" v-model="form.body" rows="5" maxlength="2000" required />
        <p v-if="form.errors.body" class="error" role="alert">{{ form.errors.body }}</p>
        <button class="main" :disabled="form.processing || !form.body.trim()">{{ game ? 'Send report' : 'Send feedback' }}</button>
        <span v-if="form.wasSuccessful && !form.body" role="status">Sent. Thank you.</span>
        <p class="note">Only the owner of this site reads it, {{ page.props.user ? 'with your username' : 'without your name' }}.</p>
    </form>
</template>

<style scoped>
button { margin: 0.9rem 1rem 0 0; }
p { margin: 0.9rem 0 0; }
</style>
