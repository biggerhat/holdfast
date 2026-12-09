<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

// The site's main links. In a match they open in a new tab, so the game is never left behind.
defineProps<{ newTab?: boolean }>();
const links = [
    { name: 'rules', label: 'Rules' },
    { name: 'characters', label: 'Characters' },
    { name: 'cards', label: 'Cards' },
    { name: 'stats', label: 'Stats' },
    { name: 'updates', label: 'Updates' },
];
</script>

<template>
    <nav class="flex flex-wrap items-center gap-1" aria-label="Site">
        <a v-if="newTab" :href="route('home')" target="_blank" rel="noopener" class="mr-2 text-sm font-bold uppercase tracking-[0.2em] text-cyan-300"
            >Holdfast</a
        >
        <Link v-else href="/" class="mr-2 text-sm font-bold uppercase tracking-[0.2em] text-cyan-300">Holdfast</Link>
        <template v-for="l in links" :key="l.name">
            <a
                v-if="newTab"
                :href="route(l.name)"
                target="_blank"
                rel="noopener"
                class="rounded-sm px-2 py-0.5 text-xs uppercase tracking-wide text-slate-300 hover:bg-slate-800"
                >{{ l.label }}</a
            >
            <Link v-else :href="route(l.name)" class="rounded-sm px-2 py-0.5 text-xs uppercase tracking-wide text-slate-300 hover:bg-slate-800">{{
                l.label
            }}</Link>
        </template>
    </nav>
</template>
