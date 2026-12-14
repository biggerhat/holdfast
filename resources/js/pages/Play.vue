<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { GAMES } from '@/lib/games';
import { SEAT_COLOURS } from '@/types/game';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ champions: { id: string; name: string }[]; lastRun: string | null }>();
</script>

<template>
    <Head title="Games" />
    <PageMeta
        :description="'Five games set on Moor with one cast of eight Champions: a card duel, an auto-battler, tactics, a roguelike and a tower defence.'"
    />
    <SiteLayout>
        <div class="mx-auto max-w-6xl px-4 py-10">
            <p class="text-sm uppercase tracking-[0.3em] text-slate-400">Set on Moor</p>
            <h1 class="mt-2 text-4xl font-bold uppercase tracking-wide">The games</h1>
            <p class="mt-3 max-w-2xl text-lg text-slate-300">
                Five games, one board of hexes and one cast. No account needed for any of them; sign in to keep your record and unlock the Archive.
            </p>
            <div class="mt-4 flex flex-wrap gap-1" aria-hidden="true">
                <ChampionPortrait v-for="(c, i) in champions" :key="c.id" :id="c.id" :size="36" :colour="SEAT_COLOURS[i % SEAT_COLOURS.length]" />
            </div>

            <div class="mt-10 space-y-6">
                <article
                    v-for="g in GAMES"
                    :key="g.key"
                    class="grid gap-6 rounded-sm border border-l-4 border-slate-800 bg-slate-900/60 p-6 lg:grid-cols-[1fr_1.2fr]"
                    :class="g.accent.edge"
                    :data-testid="`play-${g.key}`"
                >
                    <div class="flex flex-col gap-3">
                        <p class="text-xs uppercase tracking-widest" :class="g.accent.text">{{ g.genre }} · {{ g.players }}</p>
                        <h2 class="text-3xl font-bold uppercase tracking-wide">{{ g.name }}</h2>
                        <p class="text-lg text-slate-200">{{ g.tagline }}</p>
                        <p class="text-sm text-slate-300"><b class="text-slate-100">The cast:</b> {{ g.cast }}</p>
                        <div class="mt-auto flex flex-wrap items-center gap-3 pt-2">
                            <Link
                                :href="route(g.landing)"
                                class="min-h-10 rounded-sm border px-5 py-2 font-semibold uppercase tracking-wide"
                                :class="g.accent.button"
                                >Play</Link
                            >
                            <Link
                                v-if="g.key === 'gauntlet' && lastRun"
                                :href="route('gauntlet.runs.show', lastRun)"
                                class="min-h-10 rounded-sm border border-slate-700 px-4 py-2 uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                                >Continue your run</Link
                            >
                            <Link
                                v-for="l in g.links"
                                :key="l.name"
                                :href="route(l.name)"
                                class="text-sm uppercase tracking-wide text-slate-300 underline-offset-4 hover:underline"
                                >{{ l.label }}</Link
                            >
                        </div>
                    </div>
                    <ol class="grid gap-3 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                        <li v-for="(s, i) in g.steps" :key="i" class="rounded-sm bg-slate-950/70 p-4">
                            <span class="text-2xl font-bold" :class="g.accent.text">{{ i + 1 }}</span>
                            <p class="mt-1 text-sm text-slate-300">{{ s }}</p>
                        </li>
                    </ol>
                </article>
            </div>
        </div>
    </SiteLayout>
</template>
