<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { SEAT_COLOURS } from '@/types/game';
import { Head, Link, router } from '@inertiajs/vue3';

defineProps<{
    champions: { id: string; name: string; archetype: string | null; commander: string | null; units: number }[];
    lastRun: string | null;
}>();
</script>

<template>
    <Head title="Holdfast" />
    <SiteLayout>
        <section class="overflow-hidden border-b border-slate-800">
            <div class="mx-auto max-w-6xl px-4 py-16">
                <p class="text-sm uppercase tracking-[0.3em] text-cyan-300">Two games · one cast of eight Champions</p>
                <h1 class="mt-3 text-5xl font-bold uppercase tracking-[0.12em] sm:text-6xl md:text-7xl">Holdfast</h1>
                <p class="mt-5 max-w-2xl text-xl text-slate-300">
                    Duel friends for territory with cards, take on the Gauntlet alone (build a team and watch it fight), or hold the core against a
                    Siege.
                </p>
                <p class="mt-3 max-w-2xl text-slate-400" data-testid="setting">
                    On Moor, a broken world pinned together by machines nobody remembers building, the Gate home has been dark for twelve years. The
                    ground belongs to whoever walks it.
                    <Link :href="route('lore')" class="text-cyan-300 underline underline-offset-4 hover:text-cyan-200">Read the story</Link>
                </p>

                <div class="mt-10 grid gap-6 md:grid-cols-2">
                    <article class="flex flex-col gap-4 rounded-sm border border-slate-800 bg-slate-900/60 p-6" data-testid="game-holdfast">
                        <div>
                            <p class="text-xs uppercase tracking-widest text-cyan-300">Card duel · 2 to 6 players</p>
                            <h2 class="text-3xl font-bold uppercase tracking-wide">Holdfast</h2>
                        </div>
                        <p class="text-slate-300">
                            A fast, card-driven duel on a hex board. Pick a Champion, a Coach and a Sponsor, walk to claim ground, play cards and hold
                            51% of the board. Bots fill empty seats; no account needed.
                        </p>
                        <div class="mt-auto flex flex-wrap gap-3">
                            <Link
                                :href="route('games.create')"
                                class="rounded-sm border border-cyan-400 bg-cyan-400/15 px-5 py-2 font-semibold uppercase tracking-wide text-cyan-100 hover:bg-cyan-400/25"
                                >Start a game</Link
                            >
                            <button
                                type="button"
                                class="rounded-sm border border-slate-700 px-5 py-2 uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                                @click="router.post(route('games.practice'))"
                            >
                                Practice vs a bot
                            </button>
                            <Link
                                :href="route('holdfast.index')"
                                class="self-center text-sm uppercase tracking-wide text-slate-400 hover:text-cyan-300"
                                >About</Link
                            >
                        </div>
                    </article>

                    <article class="flex flex-col gap-4 rounded-sm border border-slate-800 bg-slate-900/60 p-6" data-testid="game-gauntlet">
                        <div>
                            <p class="text-xs uppercase tracking-widest text-fuchsia-300">Auto-battler · solo</p>
                            <h2 class="text-3xl font-bold uppercase tracking-wide">Gauntlet</h2>
                        </div>
                        <p class="text-slate-300">
                            Buy and merge units, place them on the board, then watch them fight for you. Thirty rounds against rising bot boards and
                            the ghosts of other players' teams. A Champion leads as your Commander.
                        </p>
                        <div class="mt-auto flex flex-wrap gap-3">
                            <Link
                                :href="route('gauntlet.index')"
                                class="rounded-sm border border-fuchsia-400 bg-fuchsia-400/15 px-5 py-2 font-semibold uppercase tracking-wide text-fuchsia-100 hover:bg-fuchsia-400/25"
                                >Start a run</Link
                            >
                            <Link
                                v-if="lastRun"
                                :href="route('gauntlet.runs.show', lastRun)"
                                class="rounded-sm border border-slate-700 px-5 py-2 uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                                >Continue your run</Link
                            >
                            <Link
                                :href="route('gauntlet.rules')"
                                class="self-center text-sm uppercase tracking-wide text-slate-400 hover:text-fuchsia-300"
                                >How it works</Link
                            >
                        </div>
                    </article>

                    <article
                        class="flex flex-col gap-4 rounded-sm border border-slate-800 bg-slate-900/60 p-6 md:col-span-2"
                        data-testid="game-siege"
                    >
                        <div>
                            <p class="text-xs uppercase tracking-widest text-amber-300">Tower defence · solo</p>
                            <h2 class="text-3xl font-bold uppercase tracking-wide">Siege</h2>
                        </div>
                        <p class="text-slate-300">
                            Hold the Reactor Core of the classic map against twenty waves coming down its six walled lanes. Build Towers, block the
                            way in with Barricades, and set your Champion where it hurts most.
                        </p>
                        <div class="mt-auto flex flex-wrap gap-3">
                            <Link
                                :href="route('siege.index')"
                                class="rounded-sm border border-amber-400 bg-amber-400/15 px-5 py-2 font-semibold uppercase tracking-wide text-amber-100 hover:bg-amber-400/25"
                                >Start a siege</Link
                            >
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="bg-slate-900/30">
            <div class="mx-auto max-w-6xl px-4 py-16">
                <div class="flex items-end justify-between gap-4">
                    <div>
                        <h2 class="text-3xl font-bold uppercase tracking-wide">One cast, two roles</h2>
                        <p class="mt-2 max-w-2xl text-slate-300">
                            In Holdfast a Champion is the piece you play. In the Gauntlet the same Champion is your Commander: it sets your team's
                            theme and buffs it.
                        </p>
                    </div>
                    <Link :href="route('characters')" class="shrink-0 text-sm uppercase tracking-wide text-cyan-300 hover:underline"
                        >All characters</Link
                    >
                </div>
                <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <li v-for="(c, i) in champions" :key="c.id">
                        <Link
                            :href="`${route('characters')}#${c.id}`"
                            class="flex h-full flex-col gap-3 rounded-sm border border-slate-800 bg-slate-900 p-5 hover:border-cyan-400/60"
                        >
                            <ChampionPortrait :id="c.id" :colour="SEAT_COLOURS[i % SEAT_COLOURS.length]" :size="80" class="rounded-sm" />
                            <h3 class="text-xl font-bold">{{ c.name }}</h3>
                            <p class="text-sm text-slate-300">
                                <span class="text-xs uppercase tracking-widest text-cyan-300">Holdfast</span><br />{{ c.archetype }}
                            </p>
                            <p v-if="c.commander" class="text-sm text-slate-300">
                                <span class="text-xs uppercase tracking-widest text-fuchsia-300">Gauntlet Commander</span><br />{{ c.commander }}
                            </p>
                        </Link>
                    </li>
                </ul>
            </div>
        </section>
    </SiteLayout>
</template>
