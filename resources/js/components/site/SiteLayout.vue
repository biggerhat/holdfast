<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const signedIn = computed(() => Boolean((page.props.auth as { user?: unknown } | undefined)?.user));
const links = [
    { name: 'rules', label: 'Rules' },
    { name: 'characters', label: 'Characters' },
    { name: 'cards', label: 'Cards' },
    { name: 'stats', label: 'Stats' },
    { name: 'updates', label: 'Updates' },
];
const here = (name: string) => route().current(name);
</script>

<template>
    <div class="flex min-h-screen flex-col bg-slate-950 text-slate-100">
        <header class="sticky top-0 z-20 border-b border-slate-800 bg-slate-950/90 backdrop-blur">
            <nav class="mx-auto flex max-w-6xl items-center gap-2 px-3 py-3 sm:gap-6 sm:px-4" aria-label="Main">
                <Link href="/" class="text-base font-bold uppercase tracking-[0.12em] text-cyan-300 sm:text-xl sm:tracking-[0.2em]">Holdfast</Link>
                <div class="flex min-w-0 flex-1 gap-0 sm:gap-1">
                    <Link
                        v-for="l in links"
                        :key="l.name"
                        :href="route(l.name)"
                        class="rounded-sm px-2 py-1 text-sm uppercase tracking-wide hover:bg-slate-800 sm:px-3"
                        :class="here(l.name) ? 'bg-slate-800 text-cyan-300' : 'text-slate-300'"
                        >{{ l.label }}</Link
                    >
                </div>
                <Link v-if="signedIn" :href="route('dashboard')" class="hidden text-sm text-slate-400 hover:underline sm:block">Dashboard</Link>
                <Link
                    :href="route('games.create')"
                    class="rounded-sm border border-cyan-400 bg-cyan-400/10 px-2 py-1 text-sm font-semibold uppercase tracking-wide text-cyan-200 hover:bg-cyan-400/20 sm:px-3"
                    >Play</Link
                >
            </nav>
        </header>
        <main class="flex-1"><slot /></main>
        <footer class="border-t border-slate-800 py-6 text-center text-xs text-slate-400">
            Holdfast: a hex-territory card game. Rules are a working draft and change as we playtest.
            <Link :href="route('credits')" class="ml-2 underline hover:text-slate-200">Credits</Link>
        </footer>
    </div>
</template>
