<script setup lang="ts">
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import { unitPortrait } from '@/lib/art';
import { STAR_LABEL, STAR_TEXT, starText, TIER_BORDER, TIER_TEXT } from '@/lib/gauntlet';
import type { RunState, Spot, UnitInfo } from '@/types/gauntlet';
/** The bench as a row of portraits, each with its star level on a badge in the corner (bronze, silver, gold). */
const props = defineProps<{ run: RunState; units: Record<string, UnitInfo>; selected: Spot | null }>();
const emit = defineEmits<{ bench: [i: number]; quick: [i: number] }>();
const name = (id: string) => props.units[id]?.name ?? id;
</script>

<template>
    <div>
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Bench</h2>
        <div class="mt-1 grid grid-cols-5 gap-1.5 sm:grid-cols-9" data-testid="bench">
            <button
                v-for="(held, i) in run.bench"
                :key="i"
                type="button"
                class="relative aspect-[6/7] min-w-0 overflow-hidden rounded-md border-2 text-center text-[11px] leading-tight"
                :class="[
                    selected?.zone === 'bench' && selected.ref === i
                        ? 'border-white ring-2 ring-white'
                        : held
                          ? `${TIER_BORDER[units[held.unit].tier]} hover:brightness-125`
                          : 'border-dashed border-slate-700 text-slate-300',
                    held ? 'bg-slate-900' : '',
                ]"
                :aria-label="held ? `${name(held.unit)}, ${held.star} star, bench slot ${i + 1}` : `Empty bench slot ${i + 1}`"
                :data-bench="i"
                @click="emit('bench', i)"
                @dblclick="emit('quick', i)"
            >
                <template v-if="held">
                    <img
                        v-if="unitPortrait(held.unit)"
                        :src="unitPortrait(held.unit)"
                        alt=""
                        draggable="false"
                        class="pointer-events-none absolute inset-0 h-full w-full object-cover"
                    />
                    <UnitIcon
                        v-else
                        :id="held.unit"
                        :size="26"
                        class="absolute left-1/2 top-1/3 -translate-x-1/2 -translate-y-1/2"
                        :class="TIER_TEXT[units[held.unit].tier]"
                    />
                    <span
                        class="pointer-events-none absolute left-0.5 top-0.5 rounded-sm bg-slate-950/90 px-1 text-xs font-bold leading-4"
                        :class="STAR_TEXT[held.star]"
                        :title="`${held.star} star (${STAR_LABEL[held.star]})`"
                        data-testid="bench-stars"
                        >{{ starText(held.star) }}</span
                    >
                    <span
                        class="pointer-events-none absolute inset-x-0 bottom-0 truncate bg-slate-950/85 px-0.5 py-0.5 text-slate-100"
                        :title="name(held.unit)"
                        >{{ name(held.unit) }}</span
                    >
                </template>
            </button>
        </div>
    </div>
</template>
