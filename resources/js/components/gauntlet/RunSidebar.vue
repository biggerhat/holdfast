<script setup lang="ts">
import TraitIcon from '@/components/gauntlet/TraitIcon.vue';
import StandingsTable from '@/components/gauntlet/StandingsTable.vue';
import UnitCard from '@/components/gauntlet/UnitCard.vue';
import { ROLE_LABEL, starText, tierText } from '@/lib/gauntlet';
import type { Held, PickInfo, RunState, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { computed } from 'vue';
const props = defineProps<{
    selectedUnit: Held | null;
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    picks: { commanders: PickInfo[]; coaches: PickInfo[]; sponsors: PickInfo[] };
    team: { title: string; pick?: PickInfo }[];
    ghostRecord: { round: number; fights: number; wins: number; watch: boolean }[];
    over: boolean;
    /** a fight is on screen and has not shown its winner yet: the table must not give it away */
    hiddenResult?: boolean;
}>();
const emit = defineEmits<{ watchGhost: [round: number] }>();
const traitNames = computed(() => Object.fromEntries(Object.entries(props.traitInfo).map(([id, t]) => [id, t.name])));
const name = (id: string) => props.units[id]?.name ?? id;
/** the traits units on the board carry (the list also names those only the bench would bring) */
const fielded = computed(() => props.run.traits.filter((t) => t.count > 0));
/** A unit's theme is its Commander's id; players see the Commander's name. */
const commanderName = (theme: string) => props.picks.commanders.find((c) => c.id === theme)?.name ?? theme;
/** What a trait gives now, and at its next step. */
const traitBonus = (id: string, reached: number, next: number | null) => {
    const tiers = props.traitInfo[id]?.tiers ?? [];
    return {
        now: reached > 0 ? tierText(tiers[reached - 1]) : null,
        soon: next !== null ? `${next}: ${tierText(tiers.find((t) => t.count === next) ?? { buffs: {} })}` : null,
    };
};
</script>

<template>
    <aside class="space-y-4" aria-label="Details">
        <section v-if="run.lobby && !hiddenResult" aria-label="Standings">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">
                Standings <span class="normal-case tracking-normal text-slate-300">· {{ run.playersLeft }} left</span>
            </h2>
            <StandingsTable class="mt-1" :standings="run.standings" :max-hp="run.maxHp" :facing="run.opponent" :round="run.round" />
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
        <section v-if="team.length" aria-label="Your team">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Your team</h2>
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
        </section>
        <section v-if="ghostRecord.length" aria-label="Your boards against others">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Your boards against other runs</h2>
            <ul class="mt-1 space-y-0.5 text-sm text-slate-300" data-testid="ghost-record">
                <li v-for="g in ghostRecord" :key="g.round">
                    Round {{ g.round }}: met {{ g.fights }} {{ g.fights === 1 ? 'time' : 'times' }}, won {{ g.wins }}
                    <button
                        v-if="g.watch"
                        type="button"
                        class="ml-1 rounded-sm border border-slate-600 px-1.5 text-xs uppercase hover:bg-slate-800"
                        :data-ghost-watch="g.round"
                        @click="emit('watchGhost', g.round)"
                    >
                        Watch the latest
                    </button>
                </li>
            </ul>
        </section>
        <section v-if="run.scouted && !over" aria-label="The opponent">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Scouted: {{ run.opponent }}</h2>
            <p class="mt-1 text-sm text-slate-300" data-testid="scouted">
                {{ run.scouted.map((u) => `${name(u.unit)} ${starText(u.star)}${u.role ? ` (${ROLE_LABEL[u.role] ?? u.role})` : ''}`).join(', ') }}
            </p>
        </section>
        <section v-if="run.relics.length" aria-label="Relics">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Relics</h2>
            <ul class="mt-1 space-y-1 text-sm" data-testid="relics">
                <li v-for="r in run.relics" :key="r.id" class="rounded-sm border border-fuchsia-400/40 px-2 py-1">
                    <span class="font-bold text-slate-100">{{ r.name }}.</span> <span class="text-slate-300">{{ r.text }}</span>
                </li>
            </ul>
        </section>
        <section>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Traits on your board</h2>
            <p v-if="!fielded.length" class="mt-1 text-sm text-slate-400">Place units to see their traits.</p>
            <ul class="mt-1 space-y-1" data-testid="traits">
                <li
                    v-for="t in fielded"
                    :key="t.id"
                    class="flex items-center justify-between gap-2 rounded-sm border px-2 py-1 text-sm"
                    :class="t.reached ? 'border-cyan-400/60 text-cyan-200' : 'border-slate-700 text-slate-400'"
                >
                    <span class="min-w-0">
                        <span class="flex items-center gap-1.5"><TraitIcon :id="t.id" :size="15" />{{ traitInfo[t.id]?.name ?? t.id }}</span>
                        <span v-if="traitBonus(t.id, t.reached, t.next).now" class="block text-[11px] text-cyan-200">{{
                            traitBonus(t.id, t.reached, t.next).now
                        }}</span>
                        <span v-if="traitBonus(t.id, t.reached, t.next).soon" class="block text-[11px] text-slate-400"
                            >Next, at {{ traitBonus(t.id, t.reached, t.next).soon }}</span
                        >
                    </span>
                    <span class="hud-num shrink-0 text-right text-xs"
                        >{{ t.count }}{{ t.next ? ` / ${t.next}` : ''
                        }}<span v-if="t.bench" class="block text-[11px] text-slate-300">+{{ t.bench }} on bench</span></span
                    >
                </li>
            </ul>
        </section>
    </aside>
</template>
