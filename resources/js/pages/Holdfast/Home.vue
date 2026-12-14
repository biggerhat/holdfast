<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { hexCenter, hexPoints } from '@/lib/hex';
import { SEAT_COLOURS } from '@/types/game';
import { Head, Link, router } from '@inertiajs/vue3';

defineProps<{
    champions: {
        id: string;
        name: string;
        archetype: string | null;
        blurb: string | null;
        quote?: string | null;
        stats: { health: number; speed: number; range: number } | null;
    }[];
}>();

// a decorative patch of hexes behind the title
const SIZE = 30;
const ring = [
    [0, 0],
    [1, 0],
    [0, 1],
    [-1, 1],
    [-1, 0],
    [0, -1],
    [1, -1],
    [2, -1],
    [2, 0],
    [1, 1],
    [0, 2],
    [-1, 2],
    [-2, 2],
    [-2, 1],
    [-2, 0],
    [-1, -1],
    [0, -2],
    [1, -2],
    [2, -2],
].map(([q, r], i) => ({ ...hexCenter(q, r, SIZE), i, owner: i === 0 ? 0 : [1, 2, 3, 4, 5, 6].includes(i) ? 0 : [7, 8, 9].includes(i) ? 1 : -1 }));
const outline = hexPoints(SIZE - 1.5);

const steps = [
    {
        n: '1',
        title: 'Build',
        text: 'Pick a Champion (the board), a Coach (decisions) and a Sponsor (resources), or draft them against your friends. Each brings 20 cards to your deck.',
    },
    { n: '2', title: 'Move & claim', text: 'Walk the hex board whenever you like, even between cards. Every tile you step on becomes yours.' },
    {
        n: '3',
        title: 'Play cards',
        text: 'Spend Energy on attacks, traps and tricks. Your rivals can answer with Reactions or bid Energy in a Power Struggle.',
    },
    { n: '4', title: 'Hold the ground', text: 'Own 51% of the board at the end of your turn and you win.' },
];
</script>

<template>
    <Head title="Holdfast" />
    <SiteLayout>
        <section class="relative overflow-hidden border-b border-slate-800">
            <svg
                class="hud-glow absolute right-0 top-1/2 hidden h-[28rem] -translate-y-1/2 opacity-70 md:block"
                viewBox="-110 -110 220 220"
                aria-hidden="true"
            >
                <g v-for="h in ring" :key="h.i" :transform="`translate(${h.x} ${h.y})`">
                    <polygon
                        :points="outline"
                        :fill="h.owner >= 0 ? SEAT_COLOURS[h.owner] : '#09121f'"
                        :fill-opacity="h.owner >= 0 ? 0.22 : 1"
                        :stroke="h.owner >= 0 ? SEAT_COLOURS[h.owner] : '#17485c'"
                        stroke-width="1.5"
                    />
                </g>
            </svg>
            <div class="relative mx-auto max-w-6xl px-4 py-24">
                <p class="text-sm uppercase tracking-[0.3em] text-cyan-300">Hex territory · Card combat</p>
                <h1 class="mt-3 text-6xl font-bold uppercase tracking-[0.12em] md:text-7xl">Holdfast</h1>
                <p class="mt-5 max-w-xl text-xl text-slate-300">
                    A fast, card-driven duel for territory. Pick a Champion, move to claim ground, and hold it against everyone else at the table.
                </p>
                <p class="mt-3 max-w-xl text-slate-400">
                    Under the old Charter, every cell of Moor belongs to whoever walks it, and a majority of a sector wins its title. Since the Gate
                    went dark, the claims are settled on the board.
                    <Link :href="route('lore')" class="text-cyan-300 underline underline-offset-4 hover:text-cyan-200">The world</Link>
                </p>
                <div class="mt-8 flex flex-wrap items-center gap-4">
                    <Link
                        :href="route('games.create')"
                        class="rounded-sm border border-cyan-400 bg-cyan-400/15 px-6 py-3 text-lg font-semibold uppercase tracking-wide text-cyan-100 hover:bg-cyan-400/25"
                        >Start a game</Link
                    >
                    <button
                        type="button"
                        class="rounded-sm border border-slate-700 px-6 py-3 text-lg uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                        @click="router.post(route('games.practice'))"
                    >
                        Practice vs a bot
                    </button>
                    <Link
                        :href="route('skirmish.index')"
                        class="rounded-sm border border-slate-700 px-6 py-3 text-lg uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                        data-testid="home-skirmish"
                        >Skirmish (no cards)</Link
                    >
                    <Link
                        :href="route('expedition.index')"
                        class="rounded-sm border border-slate-700 px-6 py-3 text-lg uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                        data-testid="home-expedition"
                        >Expedition (a run)</Link
                    >
                    <Link
                        :href="route('puzzles.index')"
                        class="rounded-sm border border-slate-700 px-6 py-3 text-lg uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                        data-testid="home-puzzles"
                        >Puzzles</Link
                    >
                    <Link
                        :href="route('rules')"
                        class="rounded-sm border border-slate-700 px-6 py-3 text-lg uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                        >How to play</Link
                    >
                </div>
                <p class="mt-4 text-sm text-slate-400">2 to 6 players, with bots to fill empty seats. No account needed: share an invite link.</p>
            </div>
        </section>

        <section class="mx-auto max-w-6xl px-4 py-16">
            <h2 class="text-3xl font-bold uppercase tracking-wide">A turn in four steps</h2>
            <ol class="mt-8 grid gap-4 md:grid-cols-4">
                <li v-for="s in steps" :key="s.n" class="rounded-sm border border-slate-800 bg-slate-900/60 p-5">
                    <span class="hud-num text-3xl text-cyan-300">{{ s.n }}</span>
                    <h3 class="mt-2 text-lg font-bold uppercase tracking-wide">{{ s.title }}</h3>
                    <p class="mt-1 text-slate-300">{{ s.text }}</p>
                </li>
            </ol>
        </section>

        <section class="border-t border-slate-800 bg-slate-900/30">
            <div class="mx-auto max-w-6xl px-4 py-16">
                <div class="flex items-end justify-between gap-4">
                    <h2 class="text-3xl font-bold uppercase tracking-wide">Choose your Champion</h2>
                    <Link :href="route('characters')" class="text-sm uppercase tracking-wide text-cyan-300 hover:underline">All characters</Link>
                </div>
                <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <li v-for="(c, i) in champions" :key="c.id">
                        <Link
                            :href="`${route('characters')}#${c.id}`"
                            class="flex h-full flex-col gap-3 rounded-sm border border-slate-800 bg-slate-900 p-5 hover:border-cyan-400/60"
                        >
                            <ChampionPortrait :id="c.id" :colour="SEAT_COLOURS[i % SEAT_COLOURS.length]" :size="96" class="rounded-sm" />
                            <div>
                                <p class="text-xs uppercase tracking-widest text-slate-400">{{ c.archetype }}</p>
                                <h3 class="text-xl font-bold">{{ c.name }}</h3>
                            </div>
                            <p class="text-sm text-slate-300">{{ c.blurb }}</p>
                            <p v-if="c.quote" class="text-sm italic text-cyan-200/80">{{ c.quote }}</p>
                            <p v-if="c.stats" class="hud-num mt-auto text-sm text-slate-400">
                                HP {{ c.stats.health }} · SPD {{ c.stats.speed }} · RNG {{ c.stats.range }}
                            </p>
                        </Link>
                    </li>
                </ul>
            </div>
        </section>
    </SiteLayout>
</template>
