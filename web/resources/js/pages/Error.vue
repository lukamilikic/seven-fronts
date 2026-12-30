<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import TopBar from '../TopBar.vue';

const props = defineProps<{ code: number }>();
const text = computed(() => ({
    403: { title: 'You cannot open this', body: 'The link may have expired, or it belongs to another account.' },
    404: { title: 'There is nothing here', body: 'The link may be wrong, or what it led to is gone. A private game opens only with its invite link.' },
    429: { title: 'Too many tries', body: 'Wait a minute, then try again.' },
    503: { title: 'Back in a few minutes', body: 'The site is being updated. Saved orders are safe.' },
})[props.code] ?? { title: 'Something broke on our side', body: 'Saved orders are safe. Try again in a minute.' });
</script>

<template>
    <Head :title="text.title" />
    <TopBar />
    <main class="pad">
        <h1>{{ text.title }}</h1>
        <p>{{ text.body }}</p>
        <Link class="button main" href="/">Go to your games</Link>
    </main>
</template>

<style scoped>
main { width: min(100% - 2.8rem, 32rem); margin: 3rem auto; padding: 1.9rem 1.6rem 1.8rem; }
p { margin: 0.7rem 0 1.3rem; }
</style>
