<script setup lang="ts">
import type { RunState } from '@/types/gauntlet';
import { computed } from 'vue';
const props = defineProps<{ run: RunState; deadline: string | null; over: boolean }>();
const hpPct = computed(() => Math.max(0, (100 * props.run.hp) / props.run.maxHp));
const xpPct = computed(() => (props.run.xpToNext ? (100 * props.run.xp) / props.run.xpToNext : 100));
const income = computed(() => props.run.rules.income + props.run.rules.interest);
const resultColour = (w: string) => (w === 'a' ? 'bg-emerald-400' : w === 'b' ? 'bg-rose-400' : 'bg-slate-400');
const incomeText = computed(
    () =>
        `${props.run.rules.income} + ${props.run.rules.interest} interest (up to ${props.run.rules.maxInterest}); +${props.run.rules.winBonus} for a win`,
);
const matchupText = computed(() => (props.run.matchup === 'about even' ? 'about even with' : `${props.run.matchup} than`));
</script>

<template>
    <div class="space-y-2 sm:space-y-4">
        <!-- phones: the run on one line, so the board starts near the top -->
        <section class="rounded-lg border border-slate-700 bg-slate-900/60 px-3 py-2 sm:hidden" aria-label="Run summary" data-testid="hud-compact">
            <div class="hud-num flex items-baseline justify-between gap-2 text-base">
                <span
                    ><span class="text-xs text-slate-400">R</span> {{ run.round
                    }}<span class="text-xs text-slate-400">/{{ run.maxRounds }}</span></span
                >
                <span class="text-emerald-300"><span class="text-xs text-slate-400">HP</span> {{ run.hp }}</span>
                <span class="text-amber-300"
                    >{{ run.gold }}g <span class="text-xs text-slate-300">+{{ income }}</span></span
                >
                <span
                    ><span class="text-xs text-slate-400">Lv</span> {{ run.level
                    }}<span class="text-xs text-slate-400"> · {{ run.boardSize }}u</span></span
                >
            </div>
            <div class="mt-1 grid grid-cols-2 gap-2">
                <div class="h-1 bg-slate-800"><div class="h-full bg-emerald-400" :style="{ width: `${hpPct}%` }" /></div>
                <div class="h-1 bg-slate-800"><div class="h-full bg-cyan-400" :style="{ width: `${xpPct}%` }" /></div>
            </div>
            <p v-if="run.opponent && !over" class="mt-1 truncate text-xs text-slate-300">
                vs {{ run.opponent }}<template v-if="run.matchup"> · {{ run.matchup }}</template>
            </p>
        </section>
        <!-- the state of the run, on one row (as autobattlers keep it: a slim bar, the board below) -->
        <section
            class="hidden flex-wrap items-center gap-x-6 gap-y-2 rounded-lg border border-slate-700 bg-slate-900/60 px-4 py-2 sm:flex"
            aria-label="Run"
            data-testid="hud"
        >
            <div class="hud-num text-xl">
                <span class="mr-1 text-xs uppercase tracking-wide text-slate-400">Round</span><span data-testid="round">{{ run.round }}</span
                ><span class="text-sm text-slate-400">/{{ run.maxRounds }}</span>
            </div>
            <div class="flex min-w-36 items-center gap-2">
                <span class="hud-num text-xl"
                    ><span class="mr-1 text-xs uppercase tracking-wide text-slate-400">Health</span><span data-testid="hp">{{ run.hp }}</span
                    ><span class="text-sm text-slate-400">/{{ run.maxHp }}</span></span
                >
                <div class="h-1.5 w-16 bg-slate-800" aria-hidden="true">
                    <div class="h-full" :class="hpPct > 30 ? 'bg-emerald-400' : 'bg-rose-400'" :style="{ width: `${hpPct}%` }" />
                </div>
            </div>
            <div class="hud-num text-xl text-amber-300" :title="incomeText">
                <span class="mr-1 text-xs uppercase tracking-wide text-slate-400">Gold</span><span data-testid="gold">{{ run.gold }}</span>
                <span class="ml-1 text-sm text-amber-200/90" data-testid="income"
                    >+{{ income }}<span class="sr-only"> next round: {{ incomeText }}</span></span
                >
            </div>
            <div class="flex min-w-40 items-center gap-2">
                <span class="hud-num text-xl"
                    ><span class="mr-1 text-xs uppercase tracking-wide text-slate-400">Level</span><span data-testid="level">{{ run.level }}</span
                    ><span class="text-sm text-slate-400"> · {{ run.boardSize }} units</span></span
                >
                <div v-if="run.xpToNext" class="w-16" :title="`${run.xp} / ${run.xpToNext} experience`">
                    <div class="h-1.5 bg-slate-800"><div class="h-full bg-cyan-400" :style="{ width: `${xpPct}%` }" /></div>
                    <div class="hud-num text-[10px] text-slate-400">{{ run.xp }}/{{ run.xpToNext }} xp</div>
                </div>
            </div>
            <div v-if="run.opponent && !over" class="ml-auto min-w-0 text-right text-sm">
                <div class="truncate text-slate-200">vs {{ run.opponent }}</div>
                <div v-if="run.matchup" class="text-xs text-slate-300" data-testid="matchup">
                    They look <strong>{{ matchupText }}</strong> your board
                </div>
            </div>
        </section>
        <p v-if="deadline && !over" class="text-sm text-amber-300" data-testid="deadline">
            Paced run: a computer player plays this round for you at {{ new Date(deadline).toLocaleString() }} if you have not.
        </p>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
            <span
                v-if="run.daily"
                class="rounded-sm border border-fuchsia-400/70 px-1.5 py-0.5 font-bold uppercase tracking-wider text-fuchsia-200"
                data-testid="daily-tag"
                >Daily run · {{ run.daily }}</span
            >
            <p v-if="run.modifier" class="text-slate-300" :title="run.modifier.flavor ?? undefined" data-testid="modifier">
                <span class="font-bold uppercase tracking-wider text-fuchsia-300">{{ run.modifier.name }}</span> · {{ run.modifier.text }}
            </p>
            <div v-if="run.history.length" class="flex flex-wrap items-center gap-0.5" aria-label="Results so far">
                <span
                    v-for="h in run.history"
                    :key="h.round"
                    class="flex h-4 w-4 items-center justify-center rounded-sm text-[10px] font-bold text-slate-950"
                    :class="resultColour(h.winner)"
                    role="img"
                    :aria-label="`Round ${h.round}: ${h.winner === 'a' ? 'won' : h.winner === 'b' ? `lost, ${h.damage} damage` : 'drawn'}`"
                    :title="`Round ${h.round}: ${h.winner === 'a' ? 'won' : h.winner === 'b' ? `lost, ${h.damage} damage` : 'drawn'}`"
                    >{{ h.winner === 'a' ? 'W' : h.winner === 'b' ? 'L' : 'D' }}</span
                >
                <span v-if="run.streak > 1" class="ml-1.5 text-emerald-300">{{ run.streak }} wins in a row</span>
                <span v-else-if="run.streak < -1" class="ml-1.5 text-rose-300">{{ -run.streak }} losses in a row</span>
            </div>
            <p v-if="!run.boss && !over && run.round < run.maxRounds" class="text-slate-300" data-testid="boss-hint">
                Next boss: round {{ Math.ceil(run.round / run.bossEvery) * run.bossEvery }}
            </p>
        </div>
    </div>
</template>
