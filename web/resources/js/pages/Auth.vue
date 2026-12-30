<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, useTemplateRef } from 'vue';
import { powers, startingCenters, type Report, type Unit } from '../board.ts';
import PasswordField from '../PasswordField.vue';
import WorldMap from '../WorldMap.vue';

const props = defineProps<{ mode: 'login' | 'register' | 'forgot' | 'reset'; token: string | null; email: string }>();
const page = usePage<{ appName: string; status: string | null }>();
const text = computed(() => ({
    login: { title: 'Sign in', url: '/login', button: 'Sign in' },
    register: { title: 'Create your account', url: '/register', button: 'Create account' },
    forgot: { title: 'Reset your password', url: '/forgot-password', button: 'Email me a link' },
    reset: { title: 'Choose a new password', url: '/reset-password', button: 'Change password' },
})[props.mode]);
const form = useForm({ name: '', email: props.email, password: '', token: props.token, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone });
const box = useTemplateRef('box');
const submit = () => form.post(text.value.url, {
    onError: async () => {
        await nextTick();
        // The server does not say which of the two was wrong. It is nearly always the password, and that has to be typed again anyway.
        box.value?.querySelector<HTMLInputElement>(props.mode === 'login' ? '[autocomplete="current-password"]' : '[aria-invalid="true"]')?.focus();
    },
    // A new password that was fine need not be typed again because of something else.
    onFinish: () => { if (!isNew.value || form.errors.password) form.reset('password'); },
});
/** The link was asked for, so there is nothing left to fill in. */
const sent = computed(() => props.mode === 'forgot' && !!page.props.status);
const isNew = computed(() => props.mode === 'register' || props.mode === 'reset');

const units: Unit[] = Object.entries(powers).flatMap(([power, p]) => p.units.map(([type, at]) => ({ power, type, at })));
/** A first turn as it opens: who is in whose way. */
const results = [['DE', 'BER', 'POL', 1], ['SU', 'MOS', 'POL', 0], ['DE', 'HAM', 'LOW', 0], ['FR', 'PAR', 'LOW', 0], ['FR', 'AQU', 'PRO', 1], ['GB', 'LON', 'NTH', 1], ['IT', 'MIL', 'BAL', 1], ['FR', 'ALG', 'MOR', 1], ['IT', 'RME', 'WME', 1], ['IT', 'TRI', 'TUN', 1], ['SU', 'LEN', 'FIN', 1]]
    .map(([power, at, to, moved]) => ({ order: { power, at, to, action: 'move' }, outcome: moved ? 'moved' : 'bounced' }) as Report)
    .concat({ order: { power: 'DE', at: 'VIE', action: 'support', from: 'BER', to: 'POL' }, outcome: 'supported' } as Report);
</script>

<template>
    <Head :title="text.title" />
    <main>
        <div class="world" aria-hidden="true"><WorldMap :units :centers="startingCenters" :results still /></div>
        <div class="front">
        <h1>{{ page.props.appName }}</h1>
        <p>Seven powers, one map. Promise what you like, then write your orders in secret. They all open at the same moment.</p>
        <p class="pace">For seven players. One turn a day, a few minutes each. <a href="/rules" target="_blank">Read the rules</a></p>
        <Link v-if="mode === 'login' || mode === 'register'" class="button demo" href="/demo">Play a demo, no account needed</Link>
        <form ref="box" class="pad" @submit.prevent="submit">
            <h2 v-if="mode !== 'login'">{{ sent ? 'Check your email' : text.title }}</h2>
            <p v-if="page.props.status" role="status"><strong>{{ page.props.status }}</strong></p>
            <label v-if="mode === 'register'">Username
                <input v-model="form.name" autocomplete="nickname" required maxlength="30" :aria-invalid="!!form.errors.name" />
                <span class="note">Other players see this name.</span>
            </label>
            <p v-if="form.errors.name" class="error" role="alert">{{ form.errors.name }}</p>
            <label v-if="!sent">Email <input v-model="form.email" type="email" autocomplete="email" required :aria-invalid="!!form.errors.email" /></label>
            <p v-if="form.errors.email" class="error" role="alert">{{ form.errors.email }}</p>
            <PasswordField v-if="mode !== 'forgot'" v-model="form.password" :label="mode === 'reset' ? 'New password' : 'Password'" :fresh="isNew" :error="form.errors.password" />
            <div class="go">
                <button v-if="!sent" class="main" :disabled="form.processing">{{ mode === 'forgot' && form.processing ? 'Sending…' : text.button }}</button>
                <Link v-if="mode === 'login'" href="/register">Create an account</Link>
                <Link v-else href="/login">Back to sign in</Link>
                <Link v-if="sent" href="/forgot-password">Try another address</Link>
            </div>
            <p v-if="mode === 'register'" class="note"><a href="/privacy" target="_blank">What we keep about you</a></p>
            <p v-if="mode === 'login'"><Link href="/forgot-password">Forgot your password?</Link></p>
        </form>
        </div>
    </main>
</template>

<style scoped>
main { --focus: var(--pencil); position: relative; display: grid; align-items: center; min-height: 100dvh; padding: 2rem clamp(1.4rem, 5vw, 4.5rem); overflow: hidden; background: var(--sea); }
/* The crowded middle of the map, moved right so the form does not hide it. */
.world { position: absolute; inset: 0 -45% 0 5%; pointer-events: none; }
main::before { content: ''; position: absolute; z-index: 1; inset: 0; background: linear-gradient(90deg, var(--deep) 30%, transparent 64%); }
.front { position: relative; z-index: 2; width: min(100%, 25rem); color: #fff; }
h1 { font-size: clamp(3rem, 9vw, 4.1rem); line-height: 0.98; letter-spacing: -0.02em; }
.front > p { margin: 1.1rem 0 1.4rem; font-size: 1.1rem; }
.front .pace { font-size: 1rem; color: #d3e2e1; }
.demo { margin-bottom: 1.6rem; font-size: 1.1rem; color: var(--ink); background: var(--pencil); border-color: var(--pencil); }
.demo:hover { background: #ffe683; }
form { --focus: #1c6ea4; display: grid; gap: 0.95rem; padding: 1.8rem 1.5rem 1.5rem; color: var(--ink); }
form p { margin: 0; }
.front { padding-block: 1rem; }
.go { display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem 1.2rem; }
.go a { font-weight: 500; }
label .note { display: block; margin-top: 0.2rem; }
@media (max-width: 52rem) {
    .world { inset: 0 -60% 0 -60%; }
    main::before { background: linear-gradient(rgb(27 65 77 / 0.86), var(--deep) 62%); }
    .front { justify-self: center; }
}
</style>
