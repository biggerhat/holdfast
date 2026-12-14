<script setup lang="ts">
import type { Standing } from '@/types/gauntlet';
/** `scoutable`: the rivals whose last board can be looked at; their names are buttons */
defineProps<{ standings: Standing[]; maxHp: number; facing?: string | null; round: number; scoutable?: number[] }>();
const emit = defineEmits<{ scout: [id: number] }>();
</script>

<template>
    <ol class="space-y-1 text-sm" data-testid="standings">
        <li
            v-for="(s, i) in standings"
            :key="s.id"
            class="grid grid-cols-[1.25rem_1fr_auto] items-center gap-x-2 rounded-sm border px-2 py-1"
            :class="[s.you ? 'border-fuchsia-400/70 bg-fuchsia-400/10' : 'border-slate-700', s.out !== null ? 'opacity-60' : '']"
            :data-standing="s.id"
        >
            <span class="hud-num text-xs text-slate-300">{{ i + 1 }}</span>
            <span class="min-w-0">
                <button
                    v-if="scoutable?.includes(s.id)"
                    type="button"
                    class="block w-full truncate text-left font-bold text-slate-100 underline decoration-slate-500 underline-offset-2 hover:text-fuchsia-200 hover:decoration-fuchsia-300"
                    :title="`See ${s.name}'s board`"
                    :data-scout="s.id"
                    @click="emit('scout', s.id)"
                >
                    {{ s.name }}<span v-if="facing && s.name === facing" class="ml-1 text-xs font-normal text-amber-300">(facing)</span>
                </button>
                <span v-else class="block truncate font-bold text-slate-100">
                    {{ s.name }}<span v-if="facing && s.name === facing" class="ml-1 text-xs font-normal text-amber-300">(facing)</span>
                </span>
                <span class="mt-0.5 block h-1 bg-slate-800"
                    ><span class="block h-full bg-emerald-400" :style="{ width: `${Math.max(0, (100 * s.hp) / maxHp)}%` }"
                /></span>
            </span>
            <span class="hud-num text-right text-xs text-slate-300">
                <template v-if="s.out !== null">out, round {{ s.out }}</template>
                <template v-else>{{ s.hp }} · {{ s.wins }}-{{ s.losses }}</template>
            </span>
        </li>
    </ol>
</template>
