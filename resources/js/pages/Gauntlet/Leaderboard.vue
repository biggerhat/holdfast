<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { DIFFICULTY_TEXT } from '@/lib/gauntlet';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    /** every run, or the day's daily runs */
    board: 'all' | 'today';
    today: string;
    rows: {
        name: string;
        difficulty: 'easy' | 'normal' | 'hard';
        rounds: number;
        won: boolean;
        hp: number;
        userId: number | null;
        commander: string | null;
        coach: string | null;
        sponsor: string | null;
    }[];
}>();
</script>

<template>
    <Head title="Gauntlet: best runs" />
    <SiteLayout>
        <div class="mx-auto max-w-4xl space-y-6 px-4 py-10">
            <header>
                <h1 class="text-3xl font-bold uppercase tracking-wider">Best runs</h1>
                <p class="mt-2 text-slate-300">
                    <template v-if="board === 'today'">
                        Today's daily run ({{ today }}, UTC): everyone with the same team, shops and table. Signed-in players only, one try each.
                    </template>
                    <template v-else>
                        A run that won its table beats any that fell, and a win on a harder table beats one on an easier; then more rounds, then more
                        health left.
                    </template>
                </p>
            </header>
            <nav class="flex gap-1" aria-label="Which runs">
                <Link
                    v-for="b in [
                        { key: 'all', label: 'All time', href: route('gauntlet.leaderboard') },
                        { key: 'today', label: 'Today', href: route('gauntlet.leaderboard', { board: 'today' }) },
                    ]"
                    :key="b.key"
                    :href="b.href"
                    class="rounded-sm border px-3 py-1.5 text-sm uppercase tracking-wide"
                    :class="
                        board === b.key
                            ? 'border-fuchsia-400 bg-fuchsia-400/10 text-fuchsia-200'
                            : 'border-slate-600 text-slate-300 hover:bg-slate-800'
                    "
                    :aria-current="board === b.key ? 'page' : undefined"
                    :data-board="b.key"
                    >{{ b.label }}</Link
                >
            </nav>
            <p v-if="!rows.length" class="text-slate-300" data-testid="empty">
                {{ board === 'today' ? "Nobody has finished today's run yet." : 'No run has finished yet.' }}
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm" data-testid="runs">
                    <thead class="text-xs uppercase tracking-wide text-slate-400">
                        <tr>
                            <th class="py-2 pr-3">#</th>
                            <th class="pr-3">Player</th>
                            <th class="pr-3">Table</th>
                            <th class="pr-3">Result</th>
                            <th class="pr-3 text-right">Health left</th>
                            <th>Team</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in rows" :key="i" class="border-t border-slate-800">
                            <td class="hud-num py-2 pr-3 text-slate-400">{{ i + 1 }}</td>
                            <td class="pr-3 font-bold text-slate-100">
                                <Link
                                    v-if="r.userId"
                                    :href="route('players.show', r.userId)"
                                    class="underline decoration-slate-600 hover:text-fuchsia-300"
                                    >{{ r.name }}</Link
                                >
                                <template v-else>{{ r.name }}</template>
                            </td>
                            <td class="pr-3 capitalize" :class="DIFFICULTY_TEXT[r.difficulty]" data-testid="difficulty">{{ r.difficulty }}</td>
                            <td class="pr-3" :class="r.won ? 'text-emerald-300' : 'text-slate-300'">
                                {{ r.won ? 'Won all rounds' : `Out in round ${r.rounds}` }}
                            </td>
                            <td class="hud-num pr-3 text-right">{{ r.hp }}</td>
                            <td class="text-slate-400">{{ [r.commander, r.coach, r.sponsor].filter(Boolean).join(' · ') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Link :href="route('gauntlet.index')" class="text-sm text-slate-300 underline hover:text-fuchsia-300">Start a run</Link>
        </div>
    </SiteLayout>
</template>
