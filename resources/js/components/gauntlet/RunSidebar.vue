<script setup lang="ts">
import { defenceText, ROLE_LABEL, ruleText, tierText } from '@/lib/gauntlet';
import type { Held, PickInfo, RunState, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { starText } from '@/lib/gauntlet';
const props = defineProps<{
    selectedUnit: Held | null;
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    picks: { commanders: PickInfo[]; coaches: PickInfo[]; sponsors: PickInfo[] };
    team: { title: string; pick?: PickInfo }[];
    ghostRecord: { round: number; fights: number; wins: number }[];
    over: boolean;
}>();
const name = (id: string) => props.units[id]?.name ?? id;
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
        <section v-if="selectedUnit" class="rounded-lg border border-slate-600 bg-slate-900/70 p-3 text-sm" data-testid="unit-card">
            <h2 class="text-lg font-bold text-slate-100">
                {{ name(selectedUnit.unit) }} <span class="text-amber-300">{{ starText(selectedUnit.star) }}</span>
            </h2>
            <p class="text-xs text-slate-400">Tier {{ units[selectedUnit.unit].tier }} · {{ commanderName(units[selectedUnit.unit].theme) }}</p>
            <p class="mt-2 text-slate-300">
                {{ units[selectedUnit.unit].stats.hp }} health, {{ units[selectedUnit.unit].stats.attack }} attack, range
                {{ units[selectedUnit.unit].stats.range }}.
                <span v-if="defenceText(units[selectedUnit.unit].stats)">{{ defenceText(units[selectedUnit.unit].stats) }}.</span>
                <span class="text-slate-400">(Stars multiply health and attack: ×1.8 and ×3.2.)</span>
            </p>
            <p v-if="units[selectedUnit.unit].attack" class="mt-2 text-slate-300">
                <strong class="text-slate-100">Attack:</strong> {{ units[selectedUnit.unit].attack?.text }}
            </p>
            <p v-if="units[selectedUnit.unit].role" class="mt-2 text-slate-300">
                <strong class="text-slate-100">{{ ROLE_LABEL[units[selectedUnit.unit].role!] ?? units[selectedUnit.unit].role }}.</strong>
                <template v-if="units[selectedUnit.unit].passive">
                    <strong class="text-slate-100"> {{ units[selectedUnit.unit].passive?.name }}:</strong>
                    {{ units[selectedUnit.unit].passive?.text }}
                </template>
            </p>
            <p v-if="units[selectedUnit.unit].ability" class="mt-2 text-slate-300">
                <strong class="text-slate-100">Ultimate: {{ units[selectedUnit.unit].ability?.name }}</strong
                >:
                {{ units[selectedUnit.unit].ability?.text }}
            </p>
            <ul class="mt-2 space-y-0.5 text-xs text-amber-200" data-testid="star-perks">
                <li v-for="(rules, star) in units[selectedUnit.unit].star_perks" :key="star">
                    <span :class="selectedUnit.star >= Number(star) ? 'font-bold' : 'text-slate-400'">{{ '★'.repeat(Number(star)) }}</span>
                    <span :class="selectedUnit.star >= Number(star) ? '' : 'text-slate-400'"> {{ ruleText(rules) }}</span>
                </li>
            </ul>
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
                </li>
            </ul>
        </section>
        <section v-if="run.scouted && !over" aria-label="The opponent">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Scouted: {{ run.opponent }}</h2>
            <p class="mt-1 text-sm text-slate-300" data-testid="scouted">
                {{ run.scouted.map((u) => `${name(u.unit)} ${starText(u.star)}`).join(', ') }}
            </p>
        </section>
        <section>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Traits on your board</h2>
            <p v-if="!run.traits.length" class="mt-1 text-sm text-slate-400">Place units to see their traits.</p>
            <ul class="mt-1 space-y-1" data-testid="traits">
                <li
                    v-for="t in run.traits"
                    :key="t.id"
                    class="flex items-center justify-between gap-2 rounded-sm border px-2 py-1 text-sm"
                    :class="t.reached ? 'border-cyan-400/60 text-cyan-200' : 'border-slate-700 text-slate-400'"
                >
                    <span class="min-w-0">
                        <span class="block">{{ traitInfo[t.id]?.name ?? t.id }}</span>
                        <span v-if="traitBonus(t.id, t.reached, t.next).now" class="block text-[11px] text-cyan-200">{{
                            traitBonus(t.id, t.reached, t.next).now
                        }}</span>
                        <span v-if="traitBonus(t.id, t.reached, t.next).soon" class="block text-[11px] text-slate-400"
                            >Next, at {{ traitBonus(t.id, t.reached, t.next).soon }}</span
                        >
                    </span>
                    <span class="hud-num shrink-0 text-xs">{{ t.count }}{{ t.next ? ` / ${t.next}` : '' }}</span>
                </li>
            </ul>
        </section>
    </aside>
</template>
