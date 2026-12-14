<script setup lang="ts">
import StandingsTable from '@/components/gauntlet/StandingsTable.vue';
import UnitCard from '@/components/gauntlet/UnitCard.vue';
import { DIFFICULTY_TEXT, ROLE_LABEL, starText } from '@/lib/gauntlet';
import type { Held, PickInfo, RunState, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { useMediaQuery } from '@vueuse/core';
import { computed } from 'vue';
const props = defineProps<{
    selectedUnit: Held | null;
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    picks: { commanders: PickInfo[]; coaches: PickInfo[]; sponsors: PickInfo[] };
    team: { title: string; pick?: PickInfo }[];
    over: boolean;
    /** a fight is on screen and has not shown its winner yet: the table must not give it away */
    hiddenResult?: boolean;
}>();
const emit = defineEmits<{ scout: [id: number] }>();
const scoutable = computed(() => Object.keys(props.run.scout ?? {}).map(Number));
/** team and relics stay open beside the board on a wide screen, and fold on a phone (the page is long there) */
const wide = useMediaQuery('(min-width: 1024px)');
const traitNames = computed(() => Object.fromEntries(Object.entries(props.traitInfo).map(([id, t]) => [id, t.name])));
const name = (id: string) => props.units[id]?.name ?? id;
/** A unit's theme is its Commander's id; players see the Commander's name. */
const commanderName = (theme: string) => props.picks.commanders.find((c) => c.id === theme)?.name ?? theme;
</script>

<template>
    <aside class="space-y-4" aria-label="Details">
        <section v-if="run.lobby && !hiddenResult" aria-label="Standings">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">
                Standings <span class="normal-case tracking-normal text-slate-300">· {{ run.playersLeft }} left</span>
                <span
                    v-if="run.difficulty"
                    class="ml-1 normal-case tracking-normal"
                    :class="DIFFICULTY_TEXT[run.difficulty]"
                    data-testid="run-difficulty"
                    >· {{ run.difficulty[0].toUpperCase() + run.difficulty.slice(1) }} table</span
                >
            </h2>
            <StandingsTable
                class="mt-1"
                :standings="run.standings"
                :max-hp="run.maxHp"
                :facing="run.opponent"
                :round="run.round"
                :scoutable="scoutable"
                @scout="emit('scout', $event)"
            />
            <p v-if="scoutable.length && !over" class="mt-1 text-xs text-slate-400">Tap a name to see the board they fought with last round.</p>
            <ul v-if="run.recent.length" class="mt-2 space-y-0.5 text-xs text-slate-300" data-testid="recent">
                <li v-for="(r, i) in run.recent" :key="i">
                    {{ r.winner === 'a' ? r.a : r.winner === 'b' ? r.b : 'Draw' }} beat {{ r.winner === 'a' ? r.b : r.a }}
                </li>
            </ul>
        </section>
        <section v-if="selectedUnit" aria-label="Selected unit" data-testid="unit-card">
            <UnitCard
                :unit="units[selectedUnit.unit]"
                :trait-names="traitNames"
                :badge="`Tier ${units[selectedUnit.unit].tier}`"
                :commander="commanderName(units[selectedUnit.unit].theme)"
                :star="selectedUnit.star"
                roomy
                perks
            >
                <p class="text-xs text-slate-300">Each star multiplies health and attack: ×1.8 at two, ×3.2 at three.</p>
            </UnitCard>
        </section>
        <details v-if="team.length" :open="wide" class="group" aria-label="Your team">
            <summary class="cursor-pointer list-none text-xs font-bold uppercase tracking-wider text-slate-400 lg:cursor-default">
                Your team
                <span class="ml-1 normal-case tracking-normal text-slate-300 group-open:hidden lg:hidden"
                    >· {{ team.map((t) => t.pick?.name).join(' · ') }}</span
                >
            </summary>
            <ul class="mt-1 space-y-1 text-sm" data-testid="team">
                <li v-for="t in team" :key="t.title" class="rounded-sm border border-slate-700 px-2 py-1">
                    <span class="text-xs uppercase text-slate-400">{{ t.title }}</span>
                    <span class="block font-bold text-slate-100">
                        {{ t.pick?.name }}
                        <span v-if="t.title === 'Commander' && run.commanderRank > 0" class="text-xs font-normal text-amber-300" data-testid="rank"
                            >veteran {{ '★'.repeat(run.commanderRank) }} · buffs at {{ run.commanderPercent }}%</span
                        >
                    </span>
                    <span class="block text-slate-400">{{ t.pick?.text }}</span>
                    <span v-if="t.title === 'Commander' && run.commanderRank < 2" class="block text-xs text-slate-400"
                        >Buffs grow by half at round 10 and double at round 20.</span
                    >
                </li>
            </ul>
        </details>
        <section v-if="run.scouted && !over" aria-label="The opponent">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Scouted: {{ run.opponent }}</h2>
            <p class="mt-1 text-sm text-slate-300" data-testid="scouted">
                {{ run.scouted.map((u) => `${name(u.unit)} ${starText(u.star)}${u.role ? ` (${ROLE_LABEL[u.role] ?? u.role})` : ''}`).join(', ') }}
            </p>
        </section>
        <details v-if="run.relics.length" :open="wide" class="group" aria-label="Relics">
            <summary class="cursor-pointer list-none text-xs font-bold uppercase tracking-wider text-slate-400 lg:cursor-default">
                Relics <span class="ml-1 normal-case tracking-normal text-slate-300">· {{ run.relics.length }}</span>
            </summary>
            <ul class="mt-1 space-y-1 text-sm" data-testid="relics">
                <li v-for="r in run.relics" :key="r.id" class="rounded-sm border border-fuchsia-400/40 px-2 py-1">
                    <span class="font-bold text-slate-100">{{ r.name }}.</span> <span class="text-slate-300">{{ r.text }}</span>
                </li>
            </ul>
        </details>
    </aside>
</template>
