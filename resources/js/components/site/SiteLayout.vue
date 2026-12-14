<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage();
const user = computed(() => (page.props.auth as { user?: { name: string } | null } | undefined)?.user ?? null);
const holdfastLinks = [
    { name: 'rules', label: 'Rules' },
    { name: 'skirmish.index', label: 'Skirmish' },
    { name: 'expedition.index', label: 'Expedition' },

    { name: 'puzzles.index', label: 'Puzzles' },
    { name: 'characters', label: 'Characters' },
    { name: 'lore', label: 'Lore' },
    { name: 'cards', label: 'Cards' },
    { name: 'stats', label: 'Stats' },
    { name: 'updates', label: 'Updates' },
];
const gauntletLinks = [
    { name: 'gauntlet.rules', label: 'Rules' },
    { name: 'gauntlet.units', label: 'Units' },
    { name: 'gauntlet.leaderboard', label: 'Best runs' },
    { name: 'characters', label: 'Characters' },
    { name: 'lore', label: 'Lore' },
    { name: 'updates', label: 'Updates' },
];
const siegeLinks = [
    { name: 'siege.index', label: 'Siege' },
    { name: 'characters', label: 'Characters' },
    { name: 'lore', label: 'Lore' },
    { name: 'updates', label: 'Updates' },
];
const here = (name: string) => route().current(name);
// which game the visitor is in: the Gauntlet pages, the Holdfast pages, or neither (the front door, the dashboard, shared pages)
const game = computed<'holdfast' | 'gauntlet' | 'siege' | null>(() => {
    if (here('gauntlet.*')) return 'gauntlet';
    if (['holdfast.index', 'skirmish.*', 'expedition.*', 'rules', 'cards', 'stats', 'games.*'].some(here)) return 'holdfast';

    if (['holdfast.index', 'puzzles.*', 'rules', 'cards', 'stats', 'games.*'].some(here)) return 'holdfast';

    if (here('siege.*')) return 'siege';
    if (['holdfast.index', 'rules', 'cards', 'stats', 'games.*'].some(here)) return 'holdfast';
    return null;
});
const links = computed(() =>
    game.value === 'gauntlet'
        ? gauntletLinks
        : game.value === 'siege'
          ? siegeLinks
          : game.value === 'holdfast'
            ? holdfastLinks
            : [
                  { name: 'characters', label: 'Characters' },
                  { name: 'lore', label: 'Lore' },
                  { name: 'updates', label: 'Updates' },
              ],
);
const games = [
    { key: 'holdfast', label: 'Holdfast', href: () => route('holdfast.index') },
    { key: 'gauntlet', label: 'Gauntlet', href: () => route('gauntlet.index') },
    { key: 'siege', label: 'Siege', href: () => route('siege.index') },
] as const;
const play = computed(() =>
    game.value === 'gauntlet'
        ? { href: route('gauntlet.index'), label: 'Play' }
        : game.value === 'siege'
          ? { href: route('siege.index'), label: 'Play' }
          : { href: route('games.create'), label: 'Play' },
);
// phones: the links fold into a panel under the bar; it closes whenever the page changes
const open = ref(false);
watch(
    () => page.url,
    () => (open.value = false),
);
const logout = () => router.post(route('logout'));
const linkClass = (name: string) => (here(name) ? 'bg-slate-800 text-cyan-300' : 'text-slate-300');
</script>

<template>
    <div class="flex min-h-screen flex-col bg-slate-950 text-slate-100">
        <header class="sticky top-0 z-20 border-b border-slate-800 bg-slate-950/90 backdrop-blur">
            <nav class="mx-auto flex max-w-6xl items-center gap-2 px-3 py-3 sm:px-4 md:gap-4" aria-label="Main">
                <Link href="/" class="text-lg font-bold uppercase tracking-[0.2em] text-cyan-300 md:text-xl" data-testid="nav-home">Holdfast</Link>
                <div class="hidden items-center rounded-sm border border-slate-700 text-xs uppercase tracking-wide sm:flex" data-testid="game-switch">
                    <Link
                        v-for="g in games"
                        :key="g.key"
                        :href="g.href()"
                        class="px-2 py-1"
                        :class="game === g.key ? 'bg-cyan-400/15 text-cyan-200' : 'text-slate-400 hover:text-slate-200'"
                        :data-testid="`switch-${g.key}`"
                        >{{ g.key === 'holdfast' ? 'Card duel' : g.label }}</Link
                    >
                </div>
                <div class="hidden min-w-0 flex-1 gap-1 md:flex">
                    <Link
                        v-for="l in links"
                        :key="l.name"
                        :href="route(l.name)"
                        class="rounded-sm px-3 py-1 text-sm uppercase tracking-wide hover:bg-slate-800"
                        :class="linkClass(l.name)"
                        >{{ l.label }}</Link
                    >
                </div>
                <div class="flex-1 md:hidden" />
                <div class="hidden items-center gap-3 text-sm md:flex">
                    <template v-if="user">
                        <Link :href="route('dashboard')" class="text-slate-300 hover:underline" data-testid="nav-dashboard">{{ user.name }}</Link>
                        <Link :href="route('profile.edit')" class="text-slate-400 hover:underline">Settings</Link>
                        <button type="button" class="text-slate-400 hover:underline" data-testid="nav-logout" @click="logout">Log out</button>
                    </template>
                    <template v-else>
                        <Link :href="route('login')" class="text-slate-300 hover:underline" data-testid="nav-login">Log in</Link>
                        <Link :href="route('register')" class="text-slate-300 hover:underline" data-testid="nav-register">Register</Link>
                    </template>
                </div>
                <Link
                    :href="play.href"
                    class="rounded-sm border border-cyan-400 bg-cyan-400/10 px-3 py-1 text-sm font-semibold uppercase tracking-wide text-cyan-200 hover:bg-cyan-400/20"
                    >{{ play.label }}</Link
                >
                <button
                    type="button"
                    class="rounded-sm border border-slate-700 px-2 py-1 text-slate-200 hover:bg-slate-800 md:hidden"
                    :aria-expanded="open"
                    aria-controls="site-menu"
                    aria-label="Menu"
                    data-testid="nav-toggle"
                    @click="open = !open"
                >
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <path v-if="!open" d="M3 5h14M3 10h14M3 15h14" />
                        <path v-else d="M4 4l12 12M16 4L4 16" />
                    </svg>
                </button>
            </nav>
            <div v-if="open" id="site-menu" class="border-t border-slate-800 px-3 pb-3 pt-2 md:hidden" data-testid="nav-menu">
                <div class="mb-2 flex gap-2">
                    <Link
                        v-for="g in games"
                        :key="g.key"
                        :href="g.href()"
                        class="flex-1 rounded-sm border px-3 py-2 text-center text-sm uppercase tracking-wide"
                        :class="game === g.key ? 'border-cyan-400 bg-cyan-400/10 text-cyan-200' : 'border-slate-700 text-slate-300'"
                        >{{ g.key === 'holdfast' ? 'Card duel' : g.label }}</Link
                    >
                </div>
                <Link
                    v-for="l in links"
                    :key="l.name"
                    :href="route(l.name)"
                    class="block rounded-sm px-3 py-2 text-sm uppercase tracking-wide hover:bg-slate-800"
                    :class="linkClass(l.name)"
                    >{{ l.label }}</Link
                >
                <div class="my-2 border-t border-slate-800" />
                <template v-if="user">
                    <Link :href="route('dashboard')" class="block rounded-sm px-3 py-2 text-sm text-slate-200 hover:bg-slate-800"
                        >Dashboard ({{ user.name }})</Link
                    >
                    <Link :href="route('profile.edit')" class="block rounded-sm px-3 py-2 text-sm text-slate-300 hover:bg-slate-800">Settings</Link>
                    <button
                        type="button"
                        class="block w-full rounded-sm px-3 py-2 text-left text-sm text-slate-300 hover:bg-slate-800"
                        @click="logout"
                    >
                        Log out
                    </button>
                </template>
                <template v-else>
                    <Link :href="route('login')" class="block rounded-sm px-3 py-2 text-sm text-slate-200 hover:bg-slate-800">Log in</Link>
                    <Link :href="route('register')" class="block rounded-sm px-3 py-2 text-sm text-slate-200 hover:bg-slate-800">Register</Link>
                </template>
            </div>
        </header>
        <main class="flex-1"><slot /></main>
        <footer class="border-t border-slate-800 py-6 text-center text-xs text-slate-400">
            Holdfast: a hex-territory card duel, a solo auto-battler and a tower defence, with one cast of eight Champions. Rules are a working draft
            and change as we playtest.
            <Link :href="route('credits')" class="ml-2 underline hover:text-slate-200">Credits</Link>
        </footer>
    </div>
</template>
