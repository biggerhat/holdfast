<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

type PuzzleRow = {
    id: string;
    title: string;
    difficulty: number;
    text: string;
    goal: string;
    you: string;
    you_name: string;
    them_name: string;
    solved: boolean;
};

const props = defineProps<{ puzzles: PuzzleRow[]; daily: string; signed_in: boolean }>();

const today = computed(() => props.puzzles.find((p) => p.id === props.daily) ?? null);
const solvedCount = computed(() => props.puzzles.filter((p) => p.solved).length);
const LEVELS: Record<number, string> = { 1: 'Easy', 2: 'Medium', 3: 'Hard' };
const play = (id: string) => router.post(route('puzzles.start', id));
</script>

<template>
    <Head title="Puzzles" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl px-4 py-10">
            <p class="text-sm uppercase tracking-[0.3em] text-cyan-300">Holdfast</p>
            <h1 class="mt-2 text-4xl font-bold uppercase tracking-wide">Puzzles</h1>
            <p class="mt-3 max-w-2xl text-slate-300">
                One turn, a set position and a goal. Every puzzle can be solved with the cards in your hand, and the other side never answers back.
                When your turn ends without the goal met, try again.
            </p>
            <p class="mt-2 text-sm text-slate-400" data-testid="puzzles-solved">
                <template v-if="signed_in">Solved {{ solvedCount }} of {{ puzzles.length }}.</template>
                <template v-else>
                    <Link :href="route('login')" class="text-cyan-300 underline underline-offset-4">Sign in</Link> to keep track of the ones you
                    solve.
                </template>
            </p>

            <section v-if="today" class="mt-8 rounded-sm border border-cyan-700 bg-cyan-950/30 p-5" data-testid="puzzle-daily">
                <p class="text-xs uppercase tracking-[0.25em] text-cyan-300">Today's puzzle</p>
                <div class="mt-2 flex flex-wrap items-center gap-4">
                    <ChampionPortrait :id="today.you" :size="56" />
                    <div class="min-w-0 flex-1">
                        <h2 class="text-2xl font-bold">{{ today.title }}</h2>
                        <p class="text-slate-300">{{ today.text }}</p>
                    </div>
                    <button
                        type="button"
                        class="min-h-10 rounded-sm border border-cyan-400 bg-cyan-400/15 px-5 py-2 font-semibold uppercase tracking-wide text-cyan-100 hover:bg-cyan-400/25"
                        data-testid="puzzle-daily-play"
                        @click="play(today.id)"
                    >
                        {{ today.solved ? 'Play again' : 'Play' }}
                    </button>
                </div>
            </section>

            <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="(p, i) in puzzles"
                    :key="p.id"
                    class="flex flex-col rounded-sm border bg-slate-900/60 p-4"
                    :class="p.solved ? 'border-emerald-700' : 'border-slate-800'"
                    :data-testid="`puzzle-${p.id}`"
                >
                    <div class="flex items-center gap-3">
                        <ChampionPortrait :id="p.you" :size="44" />
                        <div class="min-w-0">
                            <p class="text-xs uppercase tracking-wide text-slate-400">
                                {{ i + 1 }} · {{ LEVELS[p.difficulty] ?? '' }} · {{ p.you_name }} against the {{ p.them_name }}
                            </p>
                            <h2 class="truncate text-lg font-bold">{{ p.title }}</h2>
                        </div>
                    </div>
                    <p class="mt-2 flex-1 text-sm text-slate-300">{{ p.text }}</p>
                    <p class="mt-2 text-sm text-slate-400">{{ p.goal }}</p>
                    <div class="mt-3 flex items-center justify-between gap-2">
                        <span v-if="p.solved" class="text-sm font-semibold text-emerald-300" data-testid="puzzle-solved">✓ Solved</span>
                        <span v-else />
                        <button
                            type="button"
                            class="min-h-10 rounded-sm border border-slate-600 px-4 py-2 text-sm uppercase tracking-wide text-slate-100 hover:bg-slate-800"
                            :data-testid="`puzzle-play-${p.id}`"
                            @click="play(p.id)"
                        >
                            {{ p.solved ? 'Play again' : 'Play' }}
                        </button>
                    </div>
                </li>
            </ul>
        </div>
    </SiteLayout>
</template>
