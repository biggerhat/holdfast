<script setup lang="ts">
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import { defenceText, ROLE_LABEL, starText, TIER_BORDER, TIER_TEXT } from '@/lib/gauntlet';
import type { Held, RunState, Spot, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { computed } from 'vue';
const props = defineProps<{
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    over: boolean;
    selected: Spot | null;
}>();
const emit = defineEmits<{ bench: [i: number]; quick: [i: number]; buy: [slot: number]; reroll: []; xp: [] }>();

const name = (id: string) => props.units[id]?.name ?? id;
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
</script>

<template>
    <div class="space-y-3">
        <div>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Bench</h2>
            <div class="mt-1 grid grid-cols-5 gap-1.5 sm:grid-cols-9" data-testid="bench">
                <button
                    v-for="(held, i) in run.bench"
                    :key="i"
                    type="button"
                    class="flex h-16 flex-col items-center justify-center rounded-sm border px-1 text-center text-[11px] leading-tight"
                    :class="[
                        selected?.zone === 'bench' && selected.ref === i
                            ? 'border-white bg-slate-800'
                            : held
                              ? `${TIER_BORDER[units[held.unit].tier]} bg-slate-900 hover:bg-slate-800`
                              : 'border-dashed border-slate-700 text-slate-500',
                    ]"
                    :aria-label="held ? `${name(held.unit)}, ${held.star} star, bench slot ${i + 1}` : `Empty bench slot ${i + 1}`"
                    :data-bench="i"
                    @click="emit('bench', i)"
                    @dblclick="emit('quick', i)"
                >
                    <template v-if="held">
                        <UnitIcon :id="held.unit" :size="20" :class="TIER_TEXT[units[held.unit].tier]" />
                        <span class="text-slate-100">{{ name(held.unit) }}</span>
                        <span class="text-amber-300">{{ starText(held.star) }}</span>
                    </template>
                </button>
            </div>
        </div>

        <div>
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Shop</h2>
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="rounded-sm border border-slate-600 px-3 py-1 text-xs uppercase hover:bg-slate-800 disabled:opacity-40"
                        :disabled="over || run.gold < run.rules.rerollCost"
                        data-testid="reroll"
                        @click="emit('reroll')"
                    >
                        Reroll · {{ run.rules.rerollCost === 0 ? 'free' : run.rules.rerollCost }}
                    </button>
                    <button
                        type="button"
                        class="rounded-sm border border-slate-600 px-3 py-1 text-xs uppercase hover:bg-slate-800 disabled:opacity-40"
                        :disabled="over || !run.xpToNext || run.gold < run.rules.xpCost"
                        data-testid="buy-xp"
                        @click="emit('xp')"
                    >
                        Experience · {{ run.rules.xpCost }}
                    </button>
                </div>
            </div>
            <div class="mt-1 grid grid-cols-2 gap-1.5 sm:grid-cols-5" data-testid="shop">
                <template v-for="(id, slot) in run.shop" :key="slot">
                    <button
                        v-if="id"
                        type="button"
                        class="relative rounded-sm border bg-slate-900 p-2 text-left hover:bg-slate-800 disabled:opacity-40"
                        :class="[TIER_BORDER[units[id].tier], singles(id) === 2 ? 'ring-2 ring-amber-300' : '']"
                        :disabled="over || run.gold < (run.costs[slot] ?? units[id].tier)"
                        :aria-label="`Buy ${name(id)} for ${run.costs[slot] ?? units[id].tier} gold${singles(id) === 2 ? ', completes a merge' : ''}`"
                        :data-shop="slot"
                        :title="units[id].ability ? `${units[id].ability?.name}: ${units[id].ability?.text}` : ''"
                        @click="emit('buy', slot)"
                    >
                        <div class="flex items-center gap-2 text-sm">
                            <UnitIcon :id="id" :size="28" class="shrink-0" :class="TIER_TEXT[units[id].tier]" />
                            <span class="min-w-0 flex-1 font-bold text-slate-100">{{ name(id) }}</span><span class="hud-num text-amber-300">{{
                                run.costs[slot] ?? units[id].tier
                            }}</span>
                        </div>
                        <div class="mt-0.5 text-[11px] text-slate-300">
                            {{ units[id].traits.map((t) => traitInfo[t]?.name ?? t).join(' · ') }}
                        </div>
                        <div class="mt-0.5 text-[11px] text-slate-400">
                            {{ units[id].stats.hp }} hp · {{ units[id].stats.attack }} atk · range {{ units[id].stats.range }}
                            <template v-if="defenceText(units[id].stats)"> · {{ defenceText(units[id].stats) }}</template>
                        </div>
                        <div v-if="units[id].attack" class="mt-0.5 text-[11px] text-slate-400">
                            <span class="text-slate-200">Attack.</span> {{ units[id].attack?.text }}
                        </div>
                        <div v-if="units[id].role" class="mt-0.5 text-[11px] text-slate-400">
                            <span class="text-slate-200">{{ ROLE_LABEL[units[id].role!] ?? units[id].role }}.</span>
                            <template v-if="units[id].passive">
                                <span class="text-slate-200">{{ units[id].passive?.name }}:</span> {{ units[id].passive?.text }}
                            </template>
                        </div>
                        <div v-if="units[id].ability" class="mt-0.5 text-[11px] text-slate-400">
                            <span class="text-slate-200">{{ units[id].ability?.name }}.</span> {{ units[id].ability?.text }}
                        </div>
                        <div v-if="singles(id) === 2" class="mt-1 text-[11px] font-bold text-amber-300" data-testid="merge-hint">
                            Completes a merge!
                        </div>
                        <div v-else-if="ownedAny(id)" class="mt-1 text-[11px] text-amber-200" data-testid="owned-hint">
                            You hold {{ singles(id) }} of 3
                        </div>
                        <div v-if="traitHints(id).length" class="mt-0.5 text-[11px] text-cyan-300" data-testid="trait-hint">
                            On your board it reaches {{ traitHints(id).join(', ') }}
                        </div>
                    </button>
                    <div v-else class="rounded-sm border border-dashed border-slate-800 p-2 text-center text-xs text-slate-500">Sold</div>
                </template>
            </div>
        </div>
    </div>
</template>
