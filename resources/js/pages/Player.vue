<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps<{
    player: {
        id: number;
        name: string;
        since: string | null;
        rating: number;
        rated_games: number;
        rated_wins: number;
        rank: number | null;
        games: number;
        wins: number;
    };
    record: { champion: string; games: number; wins: number }[];
    matches: { uuid: string; result: 'won' | 'lost'; champion: string; when: string | null }[];
    gauntlet: {
        runs: number;
        won: number;
        best: { rounds: number; won: boolean; hp: number } | null;
        recent: { rounds: number; won: boolean; hp: number; team: string[] }[];
    };
    names: Record<string, string>;
    own: boolean;
}>();

const pct = (r: { games: number; wins: number }) => (r.games ? Math.round((r.wins / r.games) * 100) : 0);
const name = (id: string) => props.names[id] ?? id;
</script>

<template>
    <Head :title="player.name" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-8 px-4 py-10" data-testid="player-page">
            <header>
                <h1 class="text-4xl font-bold uppercase tracking-wider">{{ player.name }}</h1>
                <p class="mt-2 text-slate-400">
                    <span v-if="player.since">Playing since {{ player.since }}.</span>
                    <Link v-if="own" :href="route('dashboard')" class="ml-2 underline hover:text-slate-200">Your dashboard</Link>
                </p>
            </header>

            <section class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-lg border border-slate-800 p-3">
                    <div class="text-xs uppercase tracking-wide text-slate-400">Rating</div>
                    <div class="hud-num text-2xl text-cyan-300" data-testid="player-rating">{{ player.rating }}</div>
                </div>
                <div class="rounded-lg border border-slate-800 p-3">
                    <div class="text-xs uppercase tracking-wide text-slate-400">Rank</div>
                    <div class="hud-num text-2xl">{{ player.rank ? `#${player.rank}` : '–' }}</div>
                </div>
                <div class="rounded-lg border border-slate-800 p-3">
                    <div class="text-xs uppercase tracking-wide text-slate-400">Rated</div>
                    <div class="hud-num text-2xl">{{ player.rated_wins }}/{{ player.rated_games }}</div>
                </div>
                <div class="rounded-lg border border-slate-800 p-3">
                    <div class="text-xs uppercase tracking-wide text-slate-400">All matches</div>
                    <div class="hud-num text-2xl">{{ player.wins }}/{{ player.games }}</div>
                </div>
            </section>

            <section class="space-y-2">
                <h2 class="text-xl font-bold text-cyan-300">By Champion</h2>
                <p v-if="!record.length" class="text-sm text-slate-400">No finished matches yet.</p>
                <ul class="flex flex-wrap gap-2">
                    <li v-for="r in record" :key="r.champion" class="rounded border border-slate-700 px-3 py-1 text-sm">
                        <span class="font-medium">{{ name(r.champion) }}</span>
                        {{ r.wins }}/{{ r.games }}
                        <span class="text-slate-400">({{ pct(r) }}%)</span>
                    </li>
                </ul>
            </section>

            <section v-if="matches.length" class="space-y-2">
                <h2 class="text-xl font-bold text-cyan-300">Recent matches</h2>
                <ul class="divide-y divide-slate-800 rounded-lg border border-slate-800">
                    <li v-for="g in matches" :key="g.uuid" class="flex items-center gap-4 px-4 py-2 text-sm">
                        <span class="w-12 font-semibold" :class="g.result === 'won' ? 'text-emerald-400' : 'text-rose-400'">{{
                            g.result === 'won' ? 'Won' : 'Lost'
                        }}</span>
                        <span class="flex-1">{{ name(g.champion) }}</span>
                        <span class="text-slate-400">{{ g.when }}</span>
                        <Link :href="route('games.result', g.uuid)" class="underline hover:text-slate-200">Log</Link>
                    </li>
                </ul>
            </section>

            <section v-if="gauntlet.runs" class="space-y-2" data-testid="player-gauntlet">
                <h2 class="text-xl font-bold text-fuchsia-300">Gauntlet</h2>
                <p class="text-sm text-slate-300">
                    {{ gauntlet.runs }} runs finished, {{ gauntlet.won }} won. Best:
                    {{ gauntlet.best?.won ? 'won all rounds' : `out in round ${gauntlet.best?.rounds}` }}.
                    <Link :href="route('gauntlet.leaderboard')" class="underline hover:text-slate-100">Best runs</Link>
                </p>
                <ul class="divide-y divide-slate-800 rounded-lg border border-slate-800">
                    <li v-for="(r, i) in gauntlet.recent" :key="i" class="flex flex-wrap gap-x-4 px-4 py-2 text-sm">
                        <span class="font-semibold" :class="r.won ? 'text-emerald-400' : 'text-slate-300'">{{
                            r.won ? 'Won' : `Out in round ${r.rounds}`
                        }}</span>
                        <span class="text-slate-400">{{ r.hp }} health left</span>
                        <span class="text-slate-400">{{ r.team.join(' · ') }}</span>
                    </li>
                </ul>
            </section>
        </div>
    </SiteLayout>
</template>
