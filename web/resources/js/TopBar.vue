<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { onMounted, onUnmounted, useTemplateRef } from 'vue';
import { current } from './push.ts';
/** `back` is where the arrow on a phone leads, if not to the list of games. */
defineProps<{ title?: string; back?: string }>();
const page = usePage<{ appName: string; user: { name: string } | null }>();
/** The next person to use this device must not get this one's alerts. */
async function signOut() {
    const device = await current().catch(() => null);
    await device?.unsubscribe();
    sessionStorage.clear(); // unsaved orders, notes and messages
    router.post('/logout', { endpoint: device?.endpoint ?? '' });
}
const menu = useTemplateRef('menu');
const close = (e: Event) => { if (menu.value?.open && (!(e instanceof KeyboardEvent) || e.key === 'Escape') && !(e.type === 'pointerdown' && menu.value.contains(e.target as Node))) menu.value.open = false; };
onMounted(() => { document.addEventListener('pointerdown', close); document.addEventListener('keydown', close); });
onUnmounted(() => { document.removeEventListener('pointerdown', close); document.removeEventListener('keydown', close); });
</script>

<template>
    <header>
        <!-- Signed out, "/" would replace the invite link that sign-in leads back to. -->
        <Link :href="page.props.user ? '/' : '/login'" class="home" :class="{ wide: title && page.props.user }">{{ page.props.appName }}</Link>
        <Link v-if="title && page.props.user" :href="back ?? '/'" preserve-state class="back narrow" :aria-label="back ? 'Back to the map' : 'Back to your games'"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M12.5 4 6.5 10 12.5 16" /></svg>{{ title }}</Link>
        <span class="title wide">{{ title }}</span>
        <template v-if="page.props.user">
            <nav aria-label="Site" class="wide">
                <Link v-if="page.component !== 'Lobby'" href="/">Games</Link>
                <Link v-if="page.component !== 'Ladder'" href="/players">Players</Link>
                <!-- A new tab, so orders that are not saved yet are not lost. -->
                <a v-if="page.component !== 'Rules'" href="/rules" target="_blank">Rules</a>
                <a v-if="page.component !== 'Feedback'" href="/feedback" target="_blank">Feedback</a>
                <Link v-if="page.component !== 'Settings'" href="/settings">Settings</Link>
                <span class="name">{{ page.props.user.name }}</span>
                <button type="button" class="link" @click="signOut">Sign out</button>
            </nav>
            <details ref="menu" class="narrow">
                <summary>Menu</summary>
                <nav aria-label="Site">
                    <Link href="/">Games</Link><Link href="/players">Players</Link><a href="/rules" target="_blank">Rules</a><a href="/feedback" target="_blank">Feedback</a><Link href="/settings">Settings</Link>
                    <button type="button" class="link" @click="signOut">Sign out {{ page.props.user.name }}</button>
                </nav>
            </details>
        </template>
        <nav v-else aria-label="Site"><Link href="/login">Sign in</Link></nav>
    </header>
</template>

<style scoped>
header { --focus: var(--pencil); position: relative; z-index: 5; display: flex; align-items: center; gap: 1.2rem; height: var(--bar); padding: 0 1.5rem; color: #fff; background: var(--deep); }
.home { font: 600 1.35rem/1 var(--display); letter-spacing: -0.01em; text-decoration: none; white-space: nowrap; }
.title { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #c5d7d8; }
header > nav { display: flex; align-items: center; gap: 1.2rem; min-width: 0; white-space: nowrap; }
.name { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
a, button.link { font-weight: 500; color: #fff; }
header > nav > :is(a, button.link) { padding: 0.35rem 0; }
nav a:not(:hover), button.link:not(:hover) { text-decoration: none; }
button.link:hover:not(:disabled) { background: none; }
.narrow { display: none; }
@media (max-width: 40rem), (max-width: 60rem) and (max-height: 30rem) {
    header { padding: 0 1.4rem; }
    header .wide { display: none; }
    .home { margin-right: auto; }
    .back { flex: 1; min-width: 0; min-height: 2.75rem; line-height: 2.75rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font: 600 1.15rem/2.75rem var(--display); text-decoration: none; }
    .narrow { display: block; }
    .back svg { width: 1.25rem; margin: 0 0.35rem 0 -0.4rem; vertical-align: -0.25rem; fill: none; stroke: currentColor; stroke-width: 2.4; stroke-linecap: round; stroke-linejoin: round; }
    summary { padding: 0.65rem 0; font-weight: 500; cursor: pointer; list-style: none; }
    summary::-webkit-details-marker { display: none; }
    summary::after { content: ''; display: inline-block; width: 0.45rem; height: 0.45rem; margin-left: 0.5rem; vertical-align: 0.15rem; border: solid; border-width: 0 2px 2px 0; rotate: 45deg; }
    details nav { position: absolute; top: calc(100% - 0.25rem); right: 0.8rem; display: grid; min-width: 13rem; padding: 0.5rem 0; background: var(--paper); border-radius: 3px; box-shadow: 0 3px 14px rgb(8 28 36 / 0.55); }
    details nav :is(a, button.link) { padding: 0.7rem 1.2rem; text-align: left; color: var(--ink); overflow-wrap: anywhere; }
    details nav button.link { border-top: 1px solid var(--rule); }
}
</style>
