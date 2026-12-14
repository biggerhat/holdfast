<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { GAMES } from '@/lib/games';
import { SEAT_COLOURS } from '@/types/game';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    champions: { id: string; name: string; archetype: string | null; quote: string | null; blurb: string | null }[];
    lore: { intro: string; sections: { id: string; title: string; lead: string | null }[] };
    news: { date: string; title: string; summary: string }[];
    lastRun: string | null;
}>();
const colour = (i: number) => SEAT_COLOURS[i % SEAT_COLOURS.length];
const when = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
</script>

<template>
    <Head title="The games of Moor" />
    <PageMeta :description="lore.intro" />
    <SiteLayout>
        <!-- the world -->
        <section class="relative overflow-hidden border-b border-slate-800" data-testid="hero">
            <div class="pointer-events-none absolute inset-0 flex items-end justify-center gap-3 opacity-25" aria-hidden="true">
                <ChampionPortrait
                    v-for="(c, i) in champions"
                    :key="c.id"
                    :id="c.id"
                    :colour="colour(i)"
                    :size="150"
                    class="hidden shrink-0 translate-y-10 rounded-sm sm:block"
                />
            </div>
            <div class="absolute inset-0 bg-gradient-to-b from-slate-950 via-slate-950/80 to-slate-950/40" aria-hidden="true" />
            <div class="relative mx-auto max-w-6xl px-4 py-20 sm:py-28">
                <p class="text-sm uppercase tracking-[0.3em] text-slate-300">One world · one cast · five ways to play</p>
                <h1 class="mt-3 text-5xl font-bold uppercase tracking-[0.12em] sm:text-7xl">Holdfast</h1>
                <p class="mt-6 max-w-2xl text-xl text-slate-200" data-testid="setting">{{ lore.intro }}</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <Link
                        :href="route('lore')"
                        class="min-h-11 rounded-sm border border-slate-200 bg-slate-100/10 px-5 py-2.5 font-semibold uppercase tracking-wide text-slate-50 hover:bg-slate-100/20"
                        data-testid="hero-story"
                        >Read the story</Link
                    >
                    <Link
                        :href="route('characters')"
                        class="min-h-11 rounded-sm border border-slate-600 px-5 py-2.5 uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                        >Meet the cast</Link
                    >
                    <a
                        href="#games"
                        class="min-h-11 rounded-sm border border-slate-600 px-5 py-2.5 uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                        >Choose a game</a
                    >
                </div>
            </div>
        </section>

        <!-- the cast -->
        <section class="border-b border-slate-800 bg-slate-900/30" data-testid="cast">
            <div class="mx-auto max-w-6xl px-4 py-16">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="text-xs uppercase tracking-[0.3em] text-slate-400">The cast</p>
                        <h2 class="mt-1 text-3xl font-bold uppercase tracking-wide">Eight Champions</h2>
                        <p class="mt-2 max-w-2xl text-slate-300">
                            Pilots, outcasts, saints and opportunists, each with a claim on Moor. The same eight walk into every game, in a different
                            role each time.
                        </p>
                    </div>
                    <Link
                        :href="route('characters')"
                        class="shrink-0 text-sm uppercase tracking-wide text-slate-200 underline-offset-4 hover:underline"
                        >All characters</Link
                    >
                </div>
                <ul class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <li v-for="(c, i) in champions" :key="c.id">
                        <Link
                            :href="route('characters.show', c.id)"
                            class="group flex h-full flex-col gap-3 rounded-sm border border-slate-800 bg-slate-900 p-3 hover:border-slate-500 sm:p-5"
                            :data-testid="`cast-${c.id}`"
                        >
                            <ChampionPortrait :id="c.id" :colour="colour(i)" :size="80" class="rounded-sm" />
                            <div>
                                <h3 class="text-xl font-bold group-hover:underline">{{ c.name }}</h3>
                                <p class="text-xs uppercase tracking-widest text-slate-400">{{ c.archetype }}</p>
                            </div>
                            <p v-if="c.quote" class="hidden text-sm italic text-slate-300 sm:block">{{ c.quote }}</p>
                        </Link>
                    </li>
                </ul>
            </div>
        </section>

        <!-- the games -->
        <section id="games" class="scroll-mt-20 border-b border-slate-800" data-testid="games">
            <div class="mx-auto max-w-6xl px-4 py-16">
                <p class="text-xs uppercase tracking-[0.3em] text-slate-400">The games</p>
                <h2 class="mt-1 text-3xl font-bold uppercase tracking-wide">Five ways to play</h2>
                <div class="mt-8 grid gap-5 md:grid-cols-2">
                    <article
                        v-for="(g, i) in GAMES"
                        :key="g.key"
                        class="flex flex-col gap-4 rounded-sm border border-slate-800 bg-slate-900/60 p-6"
                        :class="i === 0 ? 'md:col-span-2' : ''"
                        :data-testid="`game-${g.key}`"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs uppercase tracking-widest" :class="g.accent.text">{{ g.genre }} · {{ g.players }}</p>
                                <h3 class="text-3xl font-bold uppercase tracking-wide">{{ g.name }}</h3>
                            </div>
                            <span class="mt-2 inline-block size-3 shrink-0 rounded-full" :class="g.accent.dot" aria-hidden="true" />
                        </div>
                        <p class="text-lg text-slate-200">{{ g.tagline }}</p>
                        <p class="text-sm text-slate-300">{{ g.cast }}</p>
                        <div class="mt-auto flex flex-wrap items-center gap-3">
                            <Link
                                :href="route(g.landing)"
                                class="min-h-10 rounded-sm border px-5 py-2 font-semibold uppercase tracking-wide"
                                :class="g.accent.button"
                                >Play {{ g.name }}</Link
                            >
                            <Link
                                v-if="g.key === 'gauntlet' && lastRun"
                                :href="route('gauntlet.runs.show', lastRun)"
                                class="min-h-10 rounded-sm border border-slate-700 px-5 py-2 uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                                >Continue your run</Link
                            >
                            <Link
                                v-if="g.key === 'holdfast'"
                                :href="route('puzzles.index')"
                                class="min-h-10 rounded-sm border border-slate-700 px-5 py-2 uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                                >Daily puzzle</Link
                            >
                            <Link
                                v-if="g.links[0]"
                                :href="route(g.links[0].name)"
                                class="text-sm uppercase tracking-wide text-slate-300 underline-offset-4 hover:underline"
                                >{{ g.links[0].label }}</Link
                            >
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- the story -->
        <section class="border-b border-slate-800 bg-slate-900/30" data-testid="story">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 lg:grid-cols-[1fr_22rem]">
                <div>
                    <p class="text-xs uppercase tracking-[0.3em] text-slate-400">The world</p>
                    <h2 class="mt-1 text-3xl font-bold uppercase tracking-wide">Moor</h2>
                    <ul class="mt-6 grid gap-4 sm:grid-cols-2">
                        <li v-for="s in lore.sections.slice(0, 4)" :key="s.id" class="border-l-2 border-slate-700 pl-4">
                            <Link :href="`${route('lore')}#${s.id}`" class="font-bold text-slate-50 hover:underline">{{ s.title }}</Link>
                            <p v-if="s.lead" class="mt-1 line-clamp-4 text-sm text-slate-300">{{ s.lead }}</p>
                        </li>
                    </ul>
                    <Link :href="route('lore')" class="mt-6 inline-block text-sm uppercase tracking-wide text-slate-200 underline underline-offset-4"
                        >The whole story</Link
                    >
                </div>
                <aside class="self-start rounded-sm border border-slate-800 bg-slate-950 p-5">
                    <h3 class="font-bold uppercase tracking-wide">The Archive</h3>
                    <p class="mt-2 text-sm text-slate-300">
                        Claims Office records, sponsor memos and files from GEN's vaults. Sign in and they unlock as you play.
                    </p>
                    <Link :href="route('archive')" class="mt-3 inline-block text-sm text-slate-200 underline underline-offset-4"
                        >Open the Archive</Link
                    >
                </aside>
            </div>
        </section>

        <!-- what changed -->
        <section data-testid="news">
            <div class="mx-auto max-w-6xl px-4 py-16">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="text-xs uppercase tracking-[0.3em] text-slate-400">Lately</p>
                        <h2 class="mt-1 text-3xl font-bold uppercase tracking-wide">What's new</h2>
                    </div>
                    <Link :href="route('updates')" class="shrink-0 text-sm uppercase tracking-wide text-slate-200 underline-offset-4 hover:underline"
                        >All updates</Link
                    >
                </div>
                <ul class="mt-6 grid gap-4 md:grid-cols-3">
                    <li v-for="n in news" :key="n.title" class="rounded-sm border border-slate-800 bg-slate-900/60 p-5">
                        <p class="text-xs uppercase tracking-widest text-slate-400">{{ when(n.date) }}</p>
                        <h3 class="mt-1 font-bold">{{ n.title }}</h3>
                        <p class="mt-2 text-sm text-slate-300">{{ n.summary }}</p>
                    </li>
                </ul>
            </div>
        </section>
    </SiteLayout>
</template>
