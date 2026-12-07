<script setup lang="ts">
import SeatMark from '@/components/game/SeatMark.vue';
import StatIcon from '@/components/game/StatIcon.vue';
import { seatColour, type MatchState, type SeatInfo } from '@/types/game';

/** Everyone's Health, Energy, tiles and hand at a glance, always on screen (on a phone the player panels are far below the board). */
defineProps<{ match: MatchState; seats: SeatInfo[]; you: number | null }>();
const ratio = (n: number, max: number) => `${Math.max(0, Math.min(100, (n / Math.max(1, max)) * 100))}%`;
const healthColour = (r: number) => (r > 0.5 ? '#4ade80' : r > 0.25 ? '#fbbf24' : '#fb7185');
</script>

<template>
    <ul class="flex flex-wrap gap-2 border-b border-slate-800 px-4 py-2 text-sm" aria-label="Scoreboard" data-testid="scoreboard">
        <li
            v-for="p in match.players"
            :key="p.seat"
            class="flex min-w-[10.5rem] flex-1 items-center gap-3 rounded-md border bg-slate-900/70 px-3 py-1.5"
            :class="p.seat === match.turn.active ? 'border-sky-500' : 'border-slate-800'"
            :style="p.seat === match.turn.active ? { boxShadow: `0 0 0 1px ${seatColour(p.seat)}55` } : {}"
        >
            <SeatMark :seat="p.seat" :size="16" />
            <div class="min-w-0 flex-1">
                <div class="flex items-baseline gap-2">
                    <span class="truncate font-semibold">{{ seats.find((s) => s.number === p.seat)?.name }}</span>
                    <span v-if="p.seat === you" class="text-xs text-slate-400">you</span>
                    <span v-if="p.eliminated" class="rounded bg-rose-900 px-1.5 text-xs">out</span>
                    <span v-else-if="p.defeated" class="rounded bg-amber-900 px-1.5 text-xs">defeated</span>
                </div>
                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-800" :title="`Health ${p.health}/${p.max_health}`">
                    <div
                        class="h-full rounded-full"
                        :style="{ width: ratio(p.health, p.max_health), background: healthColour(p.health / p.max_health) }"
                    />
                </div>
                <div class="mt-1 flex gap-3 text-xs text-slate-300">
                    <span class="text-rose-300" title="Health"><StatIcon kind="heart" /> {{ p.health }}</span>
                    <span class="text-amber-300" title="Energy"><StatIcon kind="bolt" /> {{ p.energy }}</span>
                    <span class="text-cyan-300" :title="`Tiles: ${p.tiles} of ${match.turn.tiles_to_win} needed`"
                        ><StatIcon kind="tile" /> {{ p.tiles }}/{{ match.turn.tiles_to_win }}</span
                    >
                    <span class="text-slate-300" title="Cards in hand"><StatIcon kind="cards" /> {{ p.hand_count ?? '?' }}</span>
                </div>
            </div>
        </li>
    </ul>
</template>
