<script setup lang="ts">
import { GAMES, WORLD_LINKS, type GameInfo } from '@/lib/games';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage();
const user = computed(() => (page.props.auth as { user?: { name: string; is_admin?: boolean } | null } | undefined)?.user ?? null);
const announcement = computed(() => (page.props.announcement as { message: string; level: string } | null | undefined) ?? null);
// the layout now outlives page visits, so reading the URL here is what makes every "is this page current" check re-run on a visit
const here = (name: string) => page.url !== null && !!route().current(name);
// a world link stays lit on its own sub-pages (a Champion's profile under Characters)
const inWorld = (name: string) => here(name) || here(`${name}.*`);

// the game whose pages these are, if any: the header then shows its own links in a strip of its colour
const game = computed<GameInfo | null>(() => GAMES.find((g) => g.routes.some(here)) ?? null);
const play = computed(() =>
    game.value ? { href: route(game.value.landing), label: `Play ${game.value.name}` } : { href: route('play'), label: 'Play' },
);

// phones: the links fold into a panel under the bar; it closes whenever the page changes
const open = ref(false);
watch(
    () => page.url,
    () => (open.value = false),
);
const logout = () => router.post(route('logout'));
const worldClass = (name: string) => (inWorld(name) ? 'bg-slate-800 text-white' : 'text-slate-300 hover:text-white');
</script>

<template>
    <div class="flex min-h-screen flex-col bg-slate-950 text-slate-100">
        <header class="sticky top-0 z-20 border-b border-slate-800 bg-slate-950/90 backdrop-blur">
            <nav class="mx-auto flex max-w-6xl items-center gap-2 px-3 py-3 sm:px-4 md:gap-3" aria-label="Main">
                <Link href="/" class="text-lg font-bold uppercase tracking-[0.2em] text-slate-50 md:text-xl" data-testid="nav-home">Holdfast</Link>
                <div class="hidden min-w-0 flex-1 gap-1 md:flex" data-testid="nav-world">
                    <Link
                        v-for="l in WORLD_LINKS"
                        :key="l.name"
                        prefetch
                        :href="route(l.name)"
                        class="rounded-sm px-3 py-1 text-sm uppercase tracking-wide hover:bg-slate-800"
                        :class="worldClass(l.name)"
                        :aria-current="inWorld(l.name) ? 'page' : undefined"
                        >{{ l.label }}</Link
                    >
                </div>
                <div class="flex-1 md:hidden" />
                <div class="hidden items-center gap-3 text-sm md:flex">
                    <template v-if="user">
                        <Link
                            :href="route('dashboard')"
                            class="inline-flex min-h-8 items-center text-slate-300 hover:underline"
                            data-testid="nav-dashboard"
                            >{{ user.name }}</Link
                        >
                        <Link
                            v-if="user.is_admin"
                            :href="route('admin.index')"
                            class="inline-flex min-h-8 items-center text-amber-300 hover:underline"
                            data-testid="nav-admin"
                            >Admin</Link
                        >
                        <Link :href="route('profile.edit')" class="inline-flex min-h-8 items-center text-slate-400 hover:underline">Settings</Link>
                        <button type="button" class="min-h-8 text-slate-400 hover:underline" data-testid="nav-logout" @click="logout">Log out</button>
                    </template>
                    <template v-else>
                        <Link :href="route('login')" class="inline-flex min-h-8 items-center text-slate-300 hover:underline" data-testid="nav-login"
                            >Log in</Link
                        >
                        <Link
                            :href="route('register')"
                            class="inline-flex min-h-8 items-center text-slate-300 hover:underline"
                            data-testid="nav-register"
                            >Register</Link
                        >
                    </template>
                </div>
                <Link
                    :href="play.href"
                    class="whitespace-nowrap rounded-sm border px-3 py-1 text-sm font-semibold uppercase tracking-wide"
                    :class="game ? game.accent.button : 'border-slate-300 bg-slate-100/10 text-slate-50 hover:bg-slate-100/20'"
                    data-testid="nav-play"
                    ><span class="sm:hidden">Play</span><span class="hidden sm:inline">{{ play.label }}</span></Link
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

            <!-- the game you are in, and its own pages (scrolls sideways inside itself on a narrow screen) -->
            <div v-if="game" class="border-t border-slate-800" :class="game.accent.soft" data-testid="game-bar">
                <nav class="mx-auto flex max-w-6xl items-center gap-1 overflow-x-auto px-3 py-1.5 sm:px-4" :aria-label="`${game.name} pages`">
                    <Link
                        :href="route(game.landing)"
                        class="mr-2 flex min-h-8 shrink-0 items-center gap-2 text-sm font-bold uppercase tracking-widest"
                        :class="game.accent.text"
                        :data-testid="`game-bar-${game.key}`"
                    >
                        <span class="inline-block size-2 rounded-full" :class="game.accent.dot" aria-hidden="true" />{{ game.name }}
                        <span class="hidden font-normal normal-case tracking-normal text-slate-300 sm:inline">· {{ game.genre }}</span>
                    </Link>
                    <Link
                        v-for="l in game.links"
                        :key="l.name"
                        prefetch
                        :href="route(l.name)"
                        class="inline-flex min-h-8 shrink-0 items-center rounded-sm px-3 text-xs uppercase tracking-wide hover:bg-slate-800"
                        :class="here(l.name) ? 'bg-slate-900 text-white' : 'text-slate-300'"
                        :aria-current="here(l.name) ? 'page' : undefined"
                        >{{ l.label }}</Link
                    >
                </nav>
            </div>

            <div
                v-if="open"
                id="site-menu"
                class="max-h-[80vh] overflow-y-auto border-t border-slate-800 px-3 pb-3 pt-2 md:hidden"
                data-testid="nav-menu"
            >
                <Link
                    v-for="l in WORLD_LINKS"
                    :key="l.name"
                    :href="route(l.name)"
                    class="block rounded-sm px-3 py-2 text-sm uppercase tracking-wide hover:bg-slate-800"
                    :class="worldClass(l.name)"
                    >{{ l.label }}</Link
                >
                <p class="mt-2 px-3 text-xs uppercase tracking-widest text-slate-400">The games</p>
                <div class="mt-1 grid grid-cols-2 gap-2">
                    <Link
                        v-for="g in GAMES"
                        :key="g.key"
                        :href="route(g.landing)"
                        class="rounded-sm border px-3 py-2 text-sm"
                        :class="game?.key === g.key ? `${g.accent.border} ${g.accent.soft}` : 'border-slate-700'"
                    >
                        <span class="block font-semibold" :class="g.accent.text">{{ g.name }}</span>
                        <span class="block text-xs text-slate-400">{{ g.genre }}</span>
                    </Link>
                </div>
                <div class="my-2 border-t border-slate-800" />
                <template v-if="user">
                    <Link :href="route('dashboard')" class="block rounded-sm px-3 py-2 text-sm text-slate-200 hover:bg-slate-800"
                        >Dashboard ({{ user.name }})</Link
                    >
                    <Link
                        v-if="user.is_admin"
                        :href="route('admin.index')"
                        class="block rounded-sm px-3 py-2 text-sm text-amber-300 hover:bg-slate-800"
                        >Admin</Link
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
        <p
            v-if="announcement"
            class="border-b px-4 py-2 text-center text-sm"
            :class="
                announcement.level === 'warning' ? 'border-amber-500/50 bg-amber-950 text-amber-100' : 'border-cyan-500/40 bg-cyan-950 text-cyan-100'
            "
            role="status"
            data-testid="announcement"
        >
            {{ announcement.message }}
        </p>
        <main class="flex-1"><slot /></main>
        <footer class="border-t border-slate-800 bg-slate-950">
            <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <p class="font-bold uppercase tracking-[0.2em] text-slate-50">Holdfast</p>
                    <p class="mt-2 text-slate-400">
                        Games set on Moor, a broken world held together by machines nobody remembers building. One cast of eight Champions plays every
                        one of them. Rules are a working draft and change as we playtest.
                    </p>
                </div>
                <nav aria-label="The world">
                    <p class="text-xs uppercase tracking-widest text-slate-400">The world</p>
                    <ul class="mt-2 space-y-1">
                        <li><Link :href="route('lore')" class="text-slate-300 hover:text-white">The story</Link></li>
                        <li><Link :href="route('characters')" class="text-slate-300 hover:text-white">Characters</Link></li>
                        <li><Link :href="route('archive')" class="text-slate-300 hover:text-white">The Archive</Link></li>
                    </ul>
                </nav>
                <nav aria-label="The games">
                    <p class="text-xs uppercase tracking-widest text-slate-400">The games</p>
                    <ul class="mt-2 space-y-1">
                        <li v-for="g in GAMES" :key="g.key">
                            <Link :href="route(g.landing)" class="text-slate-300 hover:text-white">{{ g.name }}</Link>
                        </li>
                    </ul>
                </nav>
                <nav aria-label="The site">
                    <p class="text-xs uppercase tracking-widest text-slate-400">The site</p>
                    <ul class="mt-2 space-y-1">
                        <li><Link :href="route('updates')" class="text-slate-300 hover:text-white">Updates</Link></li>
                        <li><Link :href="route('credits')" class="text-slate-300 hover:text-white">Credits</Link></li>
                    </ul>
                </nav>
            </div>
        </footer>
    </div>
</template>
