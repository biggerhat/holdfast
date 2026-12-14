<script setup lang="ts">
import ItemIcon from '@/components/gauntlet/ItemIcon.vue';
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import TraitIcon from '@/components/gauntlet/TraitIcon.vue';
import { starText, TRAIT_LEVEL_CLASS, traitLevel } from '@/lib/gauntlet';
import { parseKey } from '@/lib/hex';
import type { UnitState } from '@/lib/replay';
import type { Scouted, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { computed, onMounted, ref } from 'vue';

/**
 * A rival's board as it fought last round, as autobattlers let you scout the table: where its units stood (on the far
 * side, as they would face you), the traits it had on and what each unit wore. Never this round's board: that is what
 * the scouting Coach buys.
 */
const props = defineProps<{
    name: string;
    seen: Scouted;
    round: number;
    cells: { key: string; q: number; r: number; terrain: string }[];
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    themes: Record<string, string>;
    itemNames: Record<string, string>;
}>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement | null>(null);
onMounted(() => dialog.value?.showModal());
const onClick = (e: MouseEvent) => {
    if (e.target === dialog.value) emit('close');
};

const boardUnits = computed<UnitState[]>(() =>
    props.seen.units.map((u) => {
        const { q, r } = parseKey(u.hex);
        const hp = Math.round((props.units[u.unit]?.stats.hp ?? 1) * [1, 1.8, 3.2][u.star - 1]);
        return {
            id: (q + 10) * 100 + (r + 10),
            side: 'b',
            unit: u.unit,
            star: u.star,
            hex: u.hex,
            hp,
            maxHp: hp,
            ward: 0,
            energy: 0,
            maxEnergy: 0,
            alive: true,
            statuses: [],
        };
    }),
);
const list = computed(() =>
    [...props.seen.units]
        .sort((a, b) => b.star - a.star || (props.units[b.unit]?.tier ?? 0) - (props.units[a.unit]?.tier ?? 0))
        .map((u) => ({ ...u, name: props.units[u.unit]?.name ?? u.unit, tier: props.units[u.unit]?.tier ?? 1, items: Object.values(u.items ?? {}) })),
);
const traits = computed(() =>
    props.seen.traits.map((t) => ({
        ...t,
        name: props.traitInfo[t.id]?.name ?? t.id,
        level: traitLevel(t.reached, props.traitInfo[t.id]?.tiers.length ?? 1),
    })),
);
const age = computed(() => (props.round - props.seen.round <= 1 ? 'last round' : `in round ${props.seen.round}`));
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto max-h-[92vh] w-[min(40rem,calc(100vw-1.5rem))] rounded-lg border border-slate-600 bg-slate-950 p-0 text-slate-100 backdrop:bg-black/70"
        :aria-label="`${name}'s board`"
        data-testid="scout-dialog"
        @close="emit('close')"
        @click="onClick"
    >
        <div class="space-y-3 p-4">
            <header>
                <h2 class="text-lg font-bold">{{ name }}</h2>
                <p class="text-sm text-slate-300">The board they fought with {{ age }}. They shop between fights, so it may have changed since.</p>
            </header>
            <div class="mx-auto aspect-[8/9] w-full max-w-[min(22rem,48vh)]">
                <ReplayBoard
                    :cells="cells"
                    :walls="seen.walls"
                    :units="boardUnits"
                    :floaters="[]"
                    :strikes="[]"
                    :themes="themes"
                    :glide-ms="0"
                    :bars="false"
                />
            </div>
            <ul v-if="traits.length" class="flex flex-wrap gap-1" aria-label="Their traits" data-testid="scout-traits">
                <li
                    v-for="t in traits"
                    :key="t.id"
                    class="flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-xs font-bold"
                    :class="TRAIT_LEVEL_CLASS[t.level]"
                >
                    <TraitIcon :id="t.id" :size="14" />{{ t.name }} <span class="hud-num">{{ t.count }}</span>
                </li>
            </ul>
            <p v-else class="text-xs text-slate-300">No traits switched on.</p>
            <ul class="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2" aria-label="Their units" data-testid="scout-units">
                <li v-for="u in list" :key="u.hex" class="flex items-center gap-2">
                    <span class="w-9 shrink-0 text-amber-300" :aria-label="`${u.star} star`">{{ starText(u.star) }}</span>
                    <span class="min-w-0 flex-1 truncate">{{ u.name }}</span>
                    <span v-for="id in u.items" :key="id" :title="itemNames[id] ?? id" class="text-amber-200">
                        <ItemIcon :id="id" :size="16" /><span class="sr-only">{{ itemNames[id] ?? id }}</span>
                    </span>
                </li>
            </ul>
        </div>
        <form method="dialog" class="border-t border-slate-700 p-2 text-right">
            <button class="rounded-sm border border-slate-500 px-4 py-1 text-sm uppercase hover:bg-slate-800" autofocus>Close</button>
        </form>
    </dialog>
</template>
