<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { powers, type Unit } from '../board.ts';
import TopBar from '../TopBar.vue';
import WorldMap from '../WorldMap.vue';

const props = defineProps<{ mode: 'login' | 'register' | 'forgot' | 'reset'; token: string | null; email: string }>();
const page = usePage<{ status: string | null }>();
const text = computed(() => ({
    login: { title: 'Sign in', url: '/login', button: 'Sign in' },
    register: { title: 'Create your account', url: '/register', button: 'Create account' },
    forgot: { title: 'Reset your password', url: '/forgot-password', button: 'Email me a link' },
    reset: { title: 'Choose a new password', url: '/reset-password', button: 'Change password' },
})[props.mode]);
const form = useForm({ name: '', email: props.email, password: '', password_confirmation: '', token: props.token, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone });
const submit = () => form.post(text.value.url, { onFinish: () => form.reset('password', 'password_confirmation') });
const isNew = computed(() => props.mode === 'register' || props.mode === 'reset');

const units: Unit[] = Object.entries(powers).flatMap(([power, p]) => p.units.map(([type, at]) => ({ power, type, at })));
const centers = Object.fromEntries(Object.entries(powers).flatMap(([power, p]) => p.home.map((h) => [h, power])));
</script>

<template>
    <Head :title="text.title" />
    <TopBar />
    <main>
        <div class="world" aria-hidden="true"><WorldMap :units :centers still /></div>
        <form @submit.prevent="submit">
            <h1>{{ text.title }}</h1>
            <p v-if="mode === 'login' || mode === 'register'">Seven powers, one map. Talk to everyone, promise what you like, then write your orders in secret. They are all opened at the same moment.</p>
            <p v-if="page.props.status" role="status"><strong>{{ page.props.status }}</strong></p>
            <label v-if="mode === 'register'">Username
                <input v-model="form.name" autocomplete="nickname" required maxlength="30" :aria-invalid="!!form.errors.name" />
                <span class="note">Other players see this name.</span>
            </label>
            <p v-if="form.errors.name" class="error" role="alert">{{ form.errors.name }}</p>
            <label>Email <input v-model="form.email" type="email" autocomplete="email" required :aria-invalid="!!form.errors.email" /></label>
            <p v-if="form.errors.email" class="error" role="alert">{{ form.errors.email }}</p>
            <label v-if="mode !== 'forgot'">{{ mode === 'reset' ? 'New password' : 'Password' }}
                <input v-model="form.password" type="password" :autocomplete="isNew ? 'new-password' : 'current-password'" required :aria-invalid="!!form.errors.password" />
            </label>
            <p v-if="form.errors.password" class="error" role="alert">{{ form.errors.password }}</p>
            <label v-if="isNew">Repeat the password <input v-model="form.password_confirmation" type="password" autocomplete="new-password" required /></label>
            <button class="main" :disabled="form.processing">{{ text.button }}</button>
            <p class="other">
                <template v-if="mode === 'login'"><Link href="/register">Create an account</Link> <Link href="/forgot-password">Forgot your password?</Link></template>
                <Link v-else href="/login">Back to sign in</Link>
            </p>
        </form>
    </main>
</template>

<style scoped>
main { position: relative; overflow: hidden; min-height: calc(100dvh - 3.2rem); padding: 1rem; display: grid; grid-template-columns: minmax(0, 1fr); align-items: center; justify-items: end; }
.world { position: absolute; inset: 0 auto auto 0; width: max(100%, 1100px); pointer-events: none; }
form { position: relative; width: min(100%, 25rem); margin-right: clamp(0rem, 6vw, 6rem); padding: 1.5rem; display: grid; gap: 0.8rem; background: var(--paper); border-radius: 4px; border-top: 6px solid var(--ink); }
form p { margin: 0; }
.other { display: flex; justify-content: space-between; gap: 1rem; }
.note { font-weight: 400; }
@media (max-width: 40rem) { main { justify-items: center; } form { margin-right: 0; } }
</style>
