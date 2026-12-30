<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import TopBar from '../TopBar.vue';
const page = usePage<{ appName: string }>();
</script>

<template>
    <Head title="Privacy" />
    <TopBar />
    <main>
        <h1>What {{ page.props.appName }} keeps about you</h1>
        <article class="pad">
            <p>This page describes what the program stores. Whoever runs this server can read its database, and their hosting and mail companies handle what passes through them.</p>
            <h2>Your account</h2>
            <p>Your username, your email address, a hash of your password, your time zone, your alert settings and your rating. The password itself is never stored.</p>
            <h2>While you are signed in</h2>
            <p>The IP address and the browser of each session, for as long as that session lasts. Of the address you last signed in from, the server also keeps a keyed hash. It serves one purpose: a public game does not take two players from the same address, and the owner sees it when a game is reported.</p>
            <h2>Your games</h2>
            <p>Your orders, your votes, and every message you write. Messages cannot be edited or deleted. Another power can intercept a private one, and some hosts open all messages when the game is over. The lobby says so before you join. Notes that you write for yourself are shown to nobody else, and are erased when your seat goes to someone else or you delete your account.</p>
            <h2>Alerts</h2>
            <p>If you turn on notifications, the server keeps the address that your browser's notification service gave out for that device. That service, run by the maker of your browser, delivers the alert in encrypted form.</p>
            <h2>Cookies</h2>
            <p>One for your session, one that keeps you signed in, and one that protects forms. There is no tracking, no advertising, and nothing is loaded from other companies.</p>
            <h2>Leaving</h2>
            <p>You can delete your account in the settings. Your name, email address, password, devices and sessions are erased, and you become "Former player" with a number in the games you played. The orders and messages in those games stay, because they belong to the other players' games too.</p>
        </article>
    </main>
</template>

<style scoped>
main { width: min(100% - 2.8rem, 46rem); margin: 1.75rem auto 3rem; }
h1 { margin-bottom: 1.2rem; font-size: clamp(1.75rem, 4vw, 2.3rem); color: #fff; }
.pad { padding: 1.9rem 1.6rem 1rem; }
h2 { margin: 1.3rem 0 0.4rem; }
</style>
