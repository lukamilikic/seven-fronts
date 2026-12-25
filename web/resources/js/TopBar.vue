<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { current } from './push.ts';
const page = usePage<{ appName: string; user: { name: string } | null }>();
/** The next person to use this device must not get this one's alerts. */
async function signOut() {
    const device = await current().catch(() => null);
    await device?.unsubscribe();
    router.post('/logout', { endpoint: device?.endpoint ?? '' });
}
</script>

<template>
    <header class="top">
        <Link href="/" class="home">{{ page.props.appName }}</Link>
        <template v-if="page.props.user">
            <span>{{ page.props.user.name }}</span>
            <Link href="/settings">Settings</Link>
            <button type="button" class="link" @click="signOut">Sign out</button>
        </template>
    </header>
</template>
