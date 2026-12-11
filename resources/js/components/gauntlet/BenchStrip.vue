<script setup lang="ts">
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import { starText, TIER_BORDER, TIER_TEXT } from '@/lib/gauntlet';
import type { RunState, Spot, UnitInfo } from '@/types/gauntlet';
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
                class="flex h-[4.5rem] min-w-0 flex-col items-center justify-center gap-0.5 rounded-md border px-1 text-center text-[11px] leading-tight"
                :class="[
                    selected?.zone === 'bench' && selected.ref === i
                        ? 'border-white bg-slate-800'
                        : held
                          ? `${TIER_BORDER[units[held.unit].tier]} bg-slate-900 hover:bg-slate-800`
                          : 'border-dashed border-slate-700 text-slate-300',
                ]"
                :aria-label="held ? `${name(held.unit)}, ${held.star} star, bench slot ${i + 1}` : `Empty bench slot ${i + 1}`"
                :data-bench="i"
                @click="emit('bench', i)"
                @dblclick="emit('quick', i)"
            >
                <template v-if="held">
                    <UnitIcon :id="held.unit" :size="20" :class="TIER_TEXT[units[held.unit].tier]" />
                    <span class="w-full truncate text-slate-100" :title="name(held.unit)">{{ name(held.unit) }}</span>
                    <span class="h-3 text-amber-300">{{ starText(held.star) }}</span>
                </template>
            </button>
        </div>
    </div>
</template>
