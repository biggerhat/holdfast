<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { gameByKey } from '@/lib/games';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

const user = (usePage().props.auth as { user: { id: number; name: string } }).user;

const props = defineProps<{
    names: Record<string, string>;
    record: { champion: string; games: number; wins: number }[];
    rating: { value: number; games: number; wins: number };
    gauntlet: {
        runs: number;
        won: number;
        best: { rounds: number; won: boolean; hp: number } | null;
        recent: { rounds: number; won: boolean; hp: number; team: string[] }[];
        active: string | null;
    };
    matches: {
        uuid: string;
        your_move: boolean;
        slow: boolean;
        status: string;
        practice: boolean;
        result: 'won' | 'lost' | null;
        champion: string;
        map: string;
        when: string | null;
    }[];
    others: {
        type: 'skirmish' | 'expedition' | 'siege';
        href: string;
        status: string;
        result: 'won' | 'lost' | 'draw' | null;
        score: number | null;
        champion: string | null;
        when: string | null;
    }[];
}>();

const practice = () => router.post(route('games.practice'));
const label = (s: string) =>
    ({ lobby: 'Waiting for players', drafting: 'Drafting', deploying: 'Choosing start tiles', active: 'In progress', finished: 'Finished' })[s] ?? s;
const champ = (id: string | null) => (id ? (props.names[id] ?? '') : '');
const RESULT: Record<string, string> = { won: 'text-emerald-300', lost: 'text-rose-300', draw: 'text-slate-300' };
const holdfast = gameByKey('holdfast')!;
const gauntletInfo = gameByKey('gauntlet')!;
const otherResult = (o: (typeof props.others)[number]) => {
    if (o.status !== 'finished') return label(o.status);
    if (o.type === 'siege') return o.result === 'won' ? 'Held to the end' : `Fell after ${o.score ?? 0} waves`;
    if (o.type === 'expedition') return o.result === 'won' ? 'Reached the top' : 'Fell on the way';
    return o.result === 'won' ? 'Won' : o.result === 'draw' ? 'Draw' : 'Lost';
};
</script>

<template>
    <Head title="Your games" />

    <AppLayout>
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm uppercase tracking-[0.3em] text-slate-400">Signed in as {{ user.name }}</p>
                <h1 class="mt-1 text-4xl font-bold uppercase tracking-wide">Your games</h1>
            </div>
            <Link
                :href="route('players.show', user.id)"
                class="min-h-10 rounded-sm border border-slate-600 px-4 py-2 text-sm uppercase tracking-wide text-slate-200 hover:bg-slate-800"
                data-testid="public-profile"
                >Your public profile</Link
            >
        </header>

        <div class="mt-8 grid gap-6 lg:grid-cols-[1fr_22rem]">
            <!-- the card duel -->
            <section class="rounded-sm border border-l-4 border-slate-800 bg-slate-900/60 p-5" :class="holdfast.accent.edge" data-testid="my-record">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-2xl font-bold uppercase tracking-wide" :class="holdfast.accent.text">Holdfast</h2>
                    <div class="flex flex-wrap gap-2">
                        <Link
                            :href="route('games.create')"
                            class="min-h-10 rounded-sm border px-4 py-2 text-sm font-semibold uppercase"
                            :class="holdfast.accent.button"
                            >New game</Link
                        >
                        <button
                            type="button"
                            class="min-h-10 rounded-sm border border-slate-600 px-4 py-2 text-sm uppercase text-slate-200 hover:bg-slate-800"
                            @click="practice"
                        >
                            Practice against a bot
                        </button>
                    </div>
                </div>
                <p class="mt-3 text-slate-300">
                    Rating <b class="text-slate-50">{{ rating.value }}</b> · {{ rating.wins }} won of {{ rating.games }} rated.
                    <Link :href="route('stats')" class="ml-1 underline underline-offset-4">Leaderboard and win rates</Link>
                </p>
                <ul v-if="record.length" class="mt-3 flex flex-wrap gap-2">
                    <li v-for="r in record" :key="r.champion" class="rounded-sm border border-slate-700 px-3 py-1 text-sm">
                        <span class="font-semibold">{{ champ(r.champion) }}</span> {{ r.wins }}/{{ r.games }}
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-slate-400">Finish a match against people and your record by Champion shows here.</p>

                <h3 class="mt-6 text-sm uppercase tracking-widest text-slate-400">Your matches</h3>
                <p v-if="!matches.length" class="mt-2 text-sm text-slate-300">
                    Nothing yet. Start a game, or try a practice match: it teaches as you play.
                </p>
                <ul v-else class="mt-2 divide-y divide-slate-800 rounded-sm border border-slate-800">
                    <li v-for="g in matches" :key="g.uuid" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-sm">
                        <span v-if="g.your_move" class="rounded-sm bg-amber-400 px-2 py-0.5 text-xs font-bold text-slate-950" data-testid="your-move"
                            >Your move</span
                        >
                        <span class="font-semibold">{{ champ(g.champion) }}</span>
                        <span class="text-slate-400">{{ g.practice ? 'Practice' : g.map }}</span>
                        <span :class="g.result ? RESULT[g.result] : 'text-slate-300'">{{
                            g.result ? (g.result === 'won' ? 'Won' : 'Lost') : label(g.status)
                        }}</span>
                        <span class="text-slate-400">{{ g.when }}</span>
                        <span class="ml-auto flex gap-4">
                            <Link :href="route('games.show', g.uuid)" class="underline underline-offset-4">{{
                                g.status === 'finished' ? 'Open' : 'Resume'
                            }}</Link>
                            <Link v-if="g.status !== 'lobby'" :href="route('games.log', g.uuid)" class="underline underline-offset-4">Log</Link>
                        </span>
                    </li>
                </ul>
            </section>

            <div class="flex flex-col gap-6">
                <!-- the Gauntlet -->
                <section
                    class="rounded-sm border border-l-4 border-slate-800 bg-slate-900/60 p-5"
                    :class="gauntletInfo.accent.edge"
                    data-testid="my-gauntlet"
                >
                    <h2 class="text-2xl font-bold uppercase tracking-wide" :class="gauntletInfo.accent.text">Gauntlet</h2>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <Link
                            v-if="gauntlet.active"
                            :href="route('gauntlet.runs.show', gauntlet.active)"
                            class="min-h-10 rounded-sm border px-4 py-2 text-sm font-semibold uppercase"
                            :class="gauntletInfo.accent.button"
                            data-testid="resume-run"
                            >Resume your run</Link
                        >
                        <Link
                            :href="route('gauntlet.index')"
                            class="min-h-10 rounded-sm border px-4 py-2 text-sm uppercase"
                            :class="gauntlet.active ? 'border-slate-600 text-slate-200 hover:bg-slate-800' : gauntletInfo.accent.button"
                            >New run</Link
                        >
                        <Link :href="route('gauntlet.leaderboard')" class="text-sm underline underline-offset-4">Best runs</Link>
                    </div>
                    <p v-if="!gauntlet.runs" class="mt-3 text-sm text-slate-300">No finished run yet.</p>
                    <template v-else>
                        <p class="mt-3 text-sm text-slate-300">
                            {{ gauntlet.runs }} finished, {{ gauntlet.won }} won. Best:
                            <b class="text-slate-50">{{ gauntlet.best?.won ? 'won every round' : `out in round ${gauntlet.best?.rounds}` }}</b>
                        </p>
                        <ul class="mt-2 space-y-1 text-sm">
                            <li v-for="(r, i) in gauntlet.recent" :key="i">
                                <span :class="r.won ? 'text-emerald-300' : 'text-slate-200'">{{ r.won ? 'Won' : `Out in round ${r.rounds}` }}</span>
                                <span class="text-slate-400"> · {{ r.hp }} health left · {{ r.team.join(', ') }}</span>
                            </li>
                        </ul>
                    </template>
                </section>

                <!-- Skirmish, Expedition, Siege -->
                <section class="rounded-sm border border-slate-800 bg-slate-900/60 p-5" data-testid="my-others">
                    <h2 class="text-2xl font-bold uppercase tracking-wide">And the rest</h2>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <Link
                            v-for="k in ['skirmish', 'expedition', 'siege']"
                            :key="k"
                            :href="route(gameByKey(k)!.landing)"
                            class="min-h-10 rounded-sm border px-3 py-2 text-sm uppercase"
                            :class="gameByKey(k)!.accent.button"
                            >{{ gameByKey(k)!.name }}</Link
                        >
                    </div>
                    <p v-if="!others.length" class="mt-3 text-sm text-slate-300">Your Skirmishes, Expeditions and Sieges will show here.</p>
                    <ul v-else class="mt-3 space-y-2 text-sm">
                        <li v-for="(o, i) in others" :key="i" class="flex flex-wrap items-baseline gap-x-2">
                            <Link :href="o.href" class="font-semibold underline-offset-4 hover:underline" :class="gameByKey(o.type)!.accent.text">{{
                                gameByKey(o.type)!.name
                            }}</Link>
                            <span v-if="o.champion" class="text-slate-200">{{ champ(o.champion) }}</span>
                            <span :class="o.result ? RESULT[o.result] : 'text-slate-300'">{{ otherResult(o) }}</span>
                            <span class="text-slate-400">{{ o.when }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
