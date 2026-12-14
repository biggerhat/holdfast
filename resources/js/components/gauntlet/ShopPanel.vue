<script setup lang="ts">
import UnitCard from '@/components/gauntlet/UnitCard.vue';
import { TIER_TEXT } from '@/lib/gauntlet';
import type { Held, RunState, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { computed } from 'vue';
const props = defineProps<{
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    over: boolean;
    compact?: boolean;
}>();
const emit = defineEmits<{ buy: [slot: number]; reroll: []; lock: []; xp: []; inspect: [unit: string] }>();

const name = (id: string) => props.units[id]?.name ?? id;
const traitNames = computed(() => Object.fromEntries(Object.entries(props.traitInfo).map(([id, t]) => [id, t.name])));
const heldUnits = computed<Held[]>(() => [...props.run.bench.filter((h): h is Held => h !== null), ...Object.values(props.run.board)]);
/** Single copies (no stars yet) of a unit you hold: two of them means the next one merges. */
const singles = (unit: string) => heldUnits.value.filter((h) => h.unit === unit && h.star === 1).length;
const ownedAny = (unit: string) => heldUnits.value.some((h) => h.unit === unit);
const onBoard = computed(() => new Set(Object.values(props.run.board).map((h) => h.unit)));
/** The traits this unit would take a step further if you put it on the board ("Hunter 2"). */
const traitHints = (unit: string): string[] => {
    if (onBoard.value.has(unit)) return [];
    return props.units[unit].traits.flatMap((t) => {
        const have = props.run.traits.find((x) => x.id === t)?.count ?? 0;
        return props.traitInfo[t]?.tiers.some((tier) => tier.count === have + 1) ? [`${props.traitInfo[t].name} ${have + 1}`] : [];
    });
};
/** What a shop slot may hold at this level (tiers it cannot hold are left out), and at the next level, for the tooltip. */
const odds = computed(() => props.run.rules.odds.map((chance, i) => ({ tier: i + 1, chance })).filter((o) => o.chance > 0));
const oddsTitle = computed(() => {
    const next = props.run.rules.nextOdds;
    if (!next) return 'The chance of each tier in a shop slot';
    const text = next.flatMap((c, i) => (c > 0 ? [`tier ${i + 1} ${c}%`] : [])).join(', ');
    return `The chance of each tier in a shop slot. At level ${props.run.level + 1}: ${text}.`;
});
const freeBench = computed(() => props.run.bench.filter((b) => b === null).length);
</script>

<template>
    <div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">
                Shop
                <span class="ml-2 normal-case tracking-normal text-slate-300"
                    >{{ freeBench }} bench {{ freeBench === 1 ? 'slot' : 'slots' }} free</span
                >
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="whitespace-nowrap rounded-sm border border-slate-600 px-3 py-1.5 text-xs uppercase hover:bg-slate-800 disabled:opacity-40"
                    :disabled="over || run.gold < run.rules.rerollCost"
                    data-testid="reroll"
                    @click="emit('reroll')"
                >
                    Reroll · {{ run.rules.rerollCost === 0 ? 'free' : run.rules.rerollCost }}
                </button>
                <button
                    type="button"
                    class="whitespace-nowrap rounded-sm border px-3 py-1.5 text-xs uppercase hover:bg-slate-800 disabled:opacity-40"
                    :class="run.shopLocked ? 'border-amber-300 text-amber-300' : 'border-slate-600'"
                    :disabled="over"
                    :aria-pressed="run.shopLocked"
                    data-testid="lock-shop"
                    @click="emit('lock')"
                >
                    {{ run.shopLocked ? 'Locked' : 'Lock' }}
                </button>
                <button
                    type="button"
                    class="whitespace-nowrap rounded-sm border border-slate-600 px-3 py-1.5 text-xs uppercase hover:bg-slate-800 disabled:opacity-40"
                    :disabled="over || !run.xpToNext || run.gold < run.rules.xpCost"
                    data-testid="buy-xp"
                    @click="emit('xp')"
                >
                    Experience · {{ run.rules.xpCost }}
                </button>
                <slot name="actions" />
                <span class="flex min-w-36 flex-1 flex-col gap-0.5 text-xs text-slate-300 sm:flex-none" data-testid="xp-progress">
                    <span v-if="run.xpToNext"
                        >Level {{ run.level }} · {{ run.xp }} / {{ run.xpToNext }} XP
                        <span class="text-cyan-300">(+{{ run.rules.xpBought }} per buy)</span></span
                    >
                    <span v-else>Level {{ run.level }} · max</span>
                    <span v-if="run.xpToNext" class="h-1.5 bg-slate-800" aria-hidden="true"
                        ><span class="block h-full bg-cyan-400" :style="{ width: `${Math.min(100, (100 * run.xp) / run.xpToNext)}%` }"
                    /></span>
                </span>
                <span class="hud-num flex flex-wrap items-baseline gap-x-2 text-xs" data-testid="shop-odds" :title="oddsTitle">
                    <span class="text-slate-400">Odds</span>
                    <span v-for="o in odds" :key="o.tier" :class="TIER_TEXT[o.tier]">T{{ o.tier }} {{ o.chance }}%</span>
                </span>
            </div>
        </div>
        <!-- one row that scrolls sideways on a phone, instead of the cards stacking -->
        <div class="mt-2 flex snap-x snap-mandatory gap-2 overflow-x-auto pb-2" data-testid="shop" tabindex="-1">
            <template v-for="(id, slot) in run.shop" :key="slot">
                <div v-if="id" class="relative w-48 shrink-0 snap-start sm:min-w-40 sm:flex-1">
                    <button
                        type="button"
                        class="block h-full w-full rounded-md text-left hover:brightness-125 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-fuchsia-300 disabled:opacity-40"
                        :disabled="over || run.gold < (run.costs[slot] ?? units[id].tier)"
                        :aria-label="`Buy ${name(id)} for ${run.costs[slot] ?? units[id].tier} gold${singles(id) === 2 ? ', completes a merge' : ''}`"
                        :data-shop="slot"
                        @click="emit('buy', slot)"
                    >
                        <UnitCard
                            :unit="units[id]"
                            :trait-names="traitNames"
                            :badge="`${run.costs[slot] ?? units[id].tier}g`"
                            :ring="singles(id) === 2"
                            brief
                            :compact="compact"
                        >
                            <div class="space-y-0.5 pr-8 text-xs" :class="compact ? 'min-h-6' : 'min-h-8'">
                                <div v-if="singles(id) === 2" class="font-bold text-amber-300" data-testid="merge-hint">Completes a merge!</div>
                                <div v-else-if="ownedAny(id)" class="text-amber-200" data-testid="owned-hint">You hold {{ singles(id) }} of 3</div>
                                <div v-if="traitHints(id).length" class="text-cyan-300" data-testid="trait-hint">
                                    <template v-if="compact">Reaches </template><template v-else>On your board it reaches </template
                                    >{{ traitHints(id).join(', ') }}
                                </div>
                            </div>
                        </UnitCard>
                    </button>
                    <button
                        type="button"
                        class="absolute bottom-2 right-2 flex h-6 w-6 items-center justify-center rounded-full border border-slate-400 text-xs font-bold text-slate-100 hover:bg-slate-700"
                        :aria-label="`Details of ${name(id)}`"
                        :data-info="slot"
                        @click="emit('inspect', id)"
                    >
                        i
                    </button>
                </div>
                <div
                    v-else
                    class="flex min-h-24 w-48 shrink-0 snap-start items-center justify-center rounded-md border border-dashed border-slate-700 p-2 text-center text-xs text-slate-300 sm:min-w-40 sm:flex-1"
                >
                    Sold
                </div>
            </template>
        </div>
    </div>
</template>
