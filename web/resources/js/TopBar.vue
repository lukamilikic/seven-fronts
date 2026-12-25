<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { current } from './push.ts';
defineProps<{ title?: string }>();
const page = usePage<{ appName: string; user: { name: string } | null }>();
/** The next person to use this device must not get this one's alerts. */
async function signOut() {
    const device = await current().catch(() => null);
    await device?.unsubscribe();
    sessionStorage.clear(); // unsaved orders
    router.post('/logout', { endpoint: device?.endpoint ?? '' });
}
</script>

<template>
    <header>
        <!-- Signed out, "/" would replace the invite link that sign-in leads back to. -->
        <Link :href="page.props.user ? '/' : '/login'" class="home">{{ page.props.appName }}</Link>
        <span class="title">{{ title }}</span>
        <nav v-if="page.props.user" aria-label="Site">
            <!-- The name on the left leads there too, which leaves a phone room for the rest. -->
            <Link v-if="page.component !== 'Lobby'" href="/" class="wide">Games</Link>
            <!-- A new tab, so orders that are not saved yet are not lost. -->
            <a v-if="page.component !== 'Rules'" href="/rules" target="_blank">Rules</a>
            <!-- No room for this on a phone, where the end of the games list has it. -->
            <a v-if="page.component !== 'Feedback'" href="/feedback" target="_blank" class="wide">Feedback</a>
            <Link v-if="page.component !== 'Settings'" href="/settings">Settings</Link>
            <span class="wide name">{{ page.props.user.name }}</span>
            <!-- On a phone there is only room for this on the settings page. -->
            <button type="button" class="link" :class="{ wide: page.component !== 'Settings' }" @click="signOut">Sign out</button>
        </nav>
        <nav v-else aria-label="Site"><Link href="/login">Sign in</Link></nav>
    </header>
</template>

<style scoped>
header { --focus: var(--pencil); display: flex; align-items: center; gap: 1.2rem; height: var(--bar); padding: 0 1.5rem; color: #fff; background: var(--deep); }
.home { font: 600 1.35rem/1 var(--display); letter-spacing: -0.01em; text-decoration: none; white-space: nowrap; }
.title { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #c5d7d8; }
nav { display: flex; align-items: center; gap: 1.2rem; min-width: 0; white-space: nowrap; }
.name { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
a, button.link { font-weight: 500; color: #fff; }
nav a:not(:hover), button.link:not(:hover) { text-decoration: none; }
button.link:hover:not(:disabled) { background: none; }
@media (max-width: 40rem) {
    header { padding: 0 1.4rem; }
    .wide, .title { display: none; }
    .home { margin-right: auto; }
}
@media (max-width: 22rem) {
    header { gap: 0.8rem; padding: 0 1rem; }
    nav { gap: 0.8rem; }
}
</style>
