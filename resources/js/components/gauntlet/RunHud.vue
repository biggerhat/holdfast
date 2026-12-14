<script setup lang="ts">
import type { RunState } from '@/types/gauntlet';
import { computed } from 'vue';
const props = defineProps<{ run: RunState; deadline: string | null; over: boolean }>();
const hpPct = computed(() => Math.max(0, (100 * props.run.hp) / props.run.maxHp));
const xpPct = computed(() => (props.run.xpToNext ? (100 * props.run.xp) / props.run.xpToNext : 100));
const income = computed(() => props.run.rules.income + props.run.rules.interest);
const resultColour = (w: string) => (w === 'a' ? 'bg-emerald-400' : w === 'b' ? 'bg-rose-400' : 'bg-slate-400');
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
        <!-- the state of the run -->
        <section
            class="hidden gap-3 rounded-lg border border-slate-700 bg-slate-900/60 p-3 sm:grid sm:grid-cols-4"
            aria-label="Run"
            data-testid="hud"
        >
            <div>
                <div class="text-xs uppercase tracking-wide text-slate-400">Round</div>
                <div class="hud-num text-2xl" data-testid="round">
                    {{ run.round }}<span class="text-sm text-slate-400"> / {{ run.maxRounds }}</span>
                </div>
                <div v-if="run.opponent && !over" class="text-xs text-slate-400">Facing: {{ run.opponent }}</div>
                <div v-if="run.matchup && !over" class="text-xs text-slate-300" data-testid="matchup">
                    They look <strong>{{ matchupText }}</strong> your board (by unit tiers)
                </div>
            </div>
            <div>
                <div class="text-xs uppercase tracking-wide text-slate-400">Health</div>
                <div class="hud-num text-2xl" data-testid="hp">
                    {{ run.hp }}<span class="text-sm text-slate-400"> / {{ run.maxHp }}</span>
                </div>
                <div class="mt-1 h-1.5 bg-slate-800"><div class="h-full bg-emerald-400" :style="{ width: `${hpPct}%` }" /></div>
            </div>
            <div>
                <div class="text-xs uppercase tracking-wide text-slate-400">Gold</div>
                <div class="hud-num text-2xl text-amber-300" data-testid="gold">{{ run.gold }}</div>
                <div class="text-xs text-slate-400" data-testid="income">
                    Next round: +{{ income }}
                    <span class="text-slate-500"
                        >({{ run.rules.income }} + {{ run.rules.interest }} interest, up to {{ run.rules.maxInterest }}; +{{ run.rules.winBonus }} for
                        a win)</span
                    >
                </div>
            </div>
            <div>
                <div class="text-xs uppercase tracking-wide text-slate-400">Level</div>
                <div class="hud-num text-2xl" data-testid="level">
                    {{ run.level }}<span class="text-sm text-slate-400"> · {{ run.boardSize }} units</span>
                </div>
                <div v-if="run.xpToNext" class="mt-1 h-1.5 bg-slate-800"><div class="h-full bg-cyan-400" :style="{ width: `${xpPct}%` }" /></div>
                <div v-if="run.xpToNext" class="text-xs text-slate-400">{{ run.xp }} / {{ run.xpToNext }} experience</div>
            </div>
        </section>
        <p v-if="deadline && !over" class="text-sm text-amber-300" data-testid="deadline">
            Paced run: a computer player plays this round for you at {{ new Date(deadline).toLocaleString() }} if you have not.
        </p>
        <p v-if="run.modifier" class="text-xs text-slate-300" :title="run.modifier.flavor ?? undefined" data-testid="modifier">
            <span class="font-bold uppercase tracking-wider text-fuchsia-300">{{ run.modifier.name }}</span> · {{ run.modifier.text }}
        </p>
        <div v-if="run.history.length" class="flex flex-wrap items-center gap-1" aria-label="Results so far">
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
            <span v-if="run.streak > 1" class="ml-2 text-xs text-emerald-300">{{ run.streak }} wins in a row</span>
            <span v-else-if="run.streak < -1" class="ml-2 text-xs text-rose-300">{{ -run.streak }} losses in a row</span>
        </div>
    </div>
</template>
