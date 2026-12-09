<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

type Row = { id: string; games: number; wins: number };
const props = defineProps<{
    champions: Row[];
    coaches: Row[];
    sponsors: Row[];
    matches: number;
    leaderboard: { id: number; name: string; rating: number; rated_games: number; rated_wins: number }[];
    mine: { name: string; rating: number; rated_games: number; rated_wins: number; games: number; wins: number } | null;
    names: Record<string, string>;
}>();

const pct = (r: { games: number; wins: number }) => (r.games ? Math.round((r.wins / r.games) * 100) : 0);
const groups = [
    { title: 'Champions', rows: props.champions },
    { title: 'Coaches', rows: props.coaches },
    { title: 'Sponsors', rows: props.sponsors },
];
</script>

<template>
    <Head title="Stats" />
    <SiteLayout>
        <div class="mx-auto max-w-5xl space-y-10 px-4 py-10">
            <header>
                <h1 class="text-4xl font-bold uppercase tracking-wider">Stats</h1>
                <p class="mt-3 text-lg text-slate-300">
                    From {{ matches }} finished match{{ matches === 1 ? '' : 'es' }} between people (practice and bots are not counted).
                </p>
            </header>

            <section v-if="mine" class="rounded-lg border border-cyan-400/40 bg-cyan-400/5 p-4" data-testid="my-stats">
                <h2 class="text-xl font-bold text-cyan-300">{{ mine.name }}</h2>
                <p class="mt-1 text-slate-200">
                    Rating <strong class="hud-num text-2xl">{{ mine.rating }}</strong>
                    <span class="ml-3 text-sm text-slate-400">{{ mine.rated_wins }} won of {{ mine.rated_games }} rated</span>
                </p>
                <p class="text-sm text-slate-400">{{ mine.wins }} won of {{ mine.games }} against people, all told.</p>
            </section>
            <p v-else class="text-sm text-slate-400">
                <Link :href="route('login')" class="text-cyan-300 underline">Sign in</Link> to keep a rating. It moves only when you beat or lose to
                another signed-in player.
            </p>

            <section class="space-y-2">
                <h2 class="text-2xl font-bold text-cyan-300">Leaderboard</h2>
                <p v-if="!leaderboard.length" class="text-sm text-slate-400">No rated matches yet: two signed-in players need to finish one.</p>
                <ol class="divide-y divide-slate-800 rounded-lg border border-slate-800">
                    <li v-for="(u, i) in leaderboard" :key="u.name + i" class="flex items-center gap-4 px-4 py-2 text-sm">
                        <span class="hud-num w-6 text-slate-500">{{ i + 1 }}</span>
                        <Link :href="route('players.show', u.id)" class="flex-1 font-semibold hover:underline">{{ u.name }}</Link>
                        <span class="text-slate-400">{{ u.rated_wins }}/{{ u.rated_games }}</span>
                        <span class="hud-num w-14 text-right text-cyan-300">{{ u.rating }}</span>
                    </li>
                </ol>
            </section>

            <section class="grid gap-6 md:grid-cols-3">
                <div v-for="g in groups" :key="g.title" class="space-y-2">
                    <h2 class="text-xl font-bold text-cyan-300">{{ g.title }}</h2>
                    <p v-if="!g.rows.length" class="text-sm text-slate-400">Nothing yet.</p>
                    <ul class="space-y-1.5">
                        <li v-for="r in g.rows" :key="r.id" class="text-sm">
                            <div class="flex justify-between">
                                <span>{{ names[r.id] ?? r.id }}</span>
                                <span class="hud-num text-slate-300"
                                    >{{ pct(r) }}% <span class="text-slate-500">· {{ r.games }}</span></span
                                >
                            </div>
                            <div class="mt-0.5 h-1.5 rounded-full bg-slate-800">
                                <div class="h-full rounded-full bg-cyan-400" :style="{ width: pct(r) + '%' }"></div>
                            </div>
                        </li>
                    </ul>
                </div>
            </section>
        </div>
    </SiteLayout>
</template>
