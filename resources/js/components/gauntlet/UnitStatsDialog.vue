<script setup lang="ts">
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import { starText, TIER_TEXT } from '@/lib/gauntlet';
import type { UnitInfo, UnitStat } from '@/types/gauntlet';
import { computed, onMounted, ref } from 'vue';

/**
 * How each unit has done, a star level apart from another: damage, damage taken, healing, shields, kills, ultimates and falls, for the whole run or the
 * last fight. What a summoned unit does is counted for the unit that called it in. Esc, the backdrop and Close close it.
 */
const props = defineProps<{ stats: { run: Record<string, UnitStat>; last: Record<string, UnitStat> }; units: Record<string, UnitInfo> }>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement | null>(null);
onMounted(() => dialog.value?.showModal());
const onClick = (e: MouseEvent) => {
    if (e.target === dialog.value) emit('close');
};

type Column = { key: keyof UnitStat | 'impact'; label: string; title: string };
const COLUMNS: Column[] = [
    { key: 'damage', label: 'Damage', title: 'Damage dealt, summons included' },
    { key: 'taken', label: 'Taken', title: 'Damage taken' },
    { key: 'healing', label: 'Healing', title: 'Health restored to allies (and itself)' },
    { key: 'shielding', label: 'Shields', title: 'Shield given' },
    { key: 'kills', label: 'Kills', title: 'Last blows, summons included' },
    { key: 'casts', label: 'Ults', title: 'Ultimates cast' },
    { key: 'deaths', label: 'Falls', title: 'Times it fell' },
];

const scope = ref<'run' | 'last'>('run');
const sortBy = ref<Column['key']>('impact');
const rows = computed(() => {
    const data = props.stats[scope.value] ?? {};
    return Object.entries(data)
        .filter(([key]) => props.units[key.split(':')[0]])
        .map(([key, s]) => ({
            key,
            unit: key.split(':')[0],
            star: Number(key.split(':')[1] ?? 1),
            s,
            impact: (s.damage + s.healing + s.shielding) / Math.max(1, s.fights),
        }));
});
const sorted = computed(() => {
    const key = sortBy.value;
    const value = (r: (typeof rows.value)[number]) => (key === 'impact' ? r.impact : r.s[key]);
    return [...rows.value].sort((a, b) => value(b) - value(a));
});
/** With a few units to compare, the best and the weakest by what they did a fight (damage, healing and shields together). */
const best = computed(() => (rows.value.length >= 3 ? [...rows.value].sort((a, b) => b.impact - a.impact)[0].key : null));
const weakest = computed(() => (rows.value.length >= 3 ? [...rows.value].sort((a, b) => a.impact - b.impact)[0].key : null));
const fmt = (n: number) => Math.round(n).toLocaleString();
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[min(58rem,calc(100vw-1rem))] max-w-none rounded-lg border border-fuchsia-400/50 bg-slate-950 p-3 text-slate-100 backdrop:bg-black/70 sm:p-4"
        aria-label="Unit stats"
        data-testid="stats-dialog"
        @close="emit('close')"
        @click="onClick"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-bold uppercase tracking-wide text-fuchsia-300">Unit stats</h2>
            <div class="flex gap-1" role="group" aria-label="Show">
                <button
                    v-for="o in [
                        ['run', 'Whole run'],
                        ['last', 'Last fight'],
                    ] as const"
                    :key="o[0]"
                    type="button"
                    class="rounded-sm border px-3 py-1 text-xs uppercase"
                    :class="scope === o[0] ? 'border-fuchsia-300 bg-fuchsia-400/20 text-fuchsia-100' : 'border-slate-600 hover:bg-slate-800'"
                    :aria-pressed="scope === o[0]"
                    :data-testid="`stats-${o[0]}`"
                    @click="scope = o[0]"
                >
                    {{ o[1] }}
                </button>
            </div>
        </div>
        <p v-if="!sorted.length" class="mt-3 text-sm text-slate-300" data-testid="stats-empty">
            Nothing yet: stats are kept from your first fight on.
        </p>
        <div v-else class="mt-2 overflow-x-auto">
            <table class="w-full text-left text-sm" data-testid="stats-table">
                <thead class="text-xs uppercase text-slate-300">
                    <tr>
                        <th class="py-1 pr-2">Unit</th>
                        <th class="px-2 text-right" title="Fights it stood in (each copy on the board counts)">Fights</th>
                        <th v-for="c in COLUMNS" :key="c.key" class="px-2 text-right" :title="c.title">
                            <button
                                type="button"
                                class="uppercase underline-offset-2 hover:underline"
                                :class="sortBy === c.key ? 'text-fuchsia-300' : ''"
                                @click="sortBy = c.key"
                            >
                                {{ c.label }}
                            </button>
                        </th>
                        <th class="pl-2 text-right" title="Damage, healing and shields a fight">
                            <button
                                type="button"
                                class="uppercase underline-offset-2 hover:underline"
                                :class="sortBy === 'impact' ? 'text-fuchsia-300' : ''"
                                @click="sortBy = 'impact'"
                            >
                                Per fight
                            </button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in sorted" :key="r.key" class="border-t border-slate-800" :data-stats-row="r.key">
                        <td class="py-1 pr-2">
                            <span class="flex items-center gap-1.5" :class="TIER_TEXT[units[r.unit].tier]">
                                <UnitIcon :id="r.unit" :size="18" />{{ units[r.unit].name }}
                                <span class="text-amber-300">{{ starText(r.star) }}</span>
                                <span v-if="r.key === best" class="rounded-sm bg-emerald-400/20 px-1 text-[10px] font-bold uppercase text-emerald-200"
                                    >Top</span
                                >
                                <span
                                    v-else-if="r.key === weakest"
                                    class="rounded-sm bg-rose-400/20 px-1 text-[10px] font-bold uppercase text-rose-200"
                                    >Weakest</span
                                >
                            </span>
                        </td>
                        <td class="px-2 text-right tabular-nums">{{ r.s.fights }}</td>
                        <td v-for="c in COLUMNS" :key="c.key" class="px-2 text-right tabular-nums">{{ fmt(r.s[c.key as keyof UnitStat]) }}</td>
                        <td class="pl-2 text-right font-bold tabular-nums">{{ fmt(r.impact) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <form method="dialog" class="mt-2 flex items-center justify-between gap-3 border-t border-slate-700 pt-2">
            <span class="text-xs text-slate-300">Summons count for the unit that called them in · T opens this</span>
            <button class="rounded-sm bg-fuchsia-400 px-5 py-1.5 text-sm font-bold uppercase text-slate-950 hover:bg-fuchsia-300" autofocus>
                Close
            </button>
        </form>
    </dialog>
</template>
