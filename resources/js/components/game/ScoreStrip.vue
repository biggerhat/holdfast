<script setup lang="ts">
import SeatMark from '@/components/game/SeatMark.vue';
import StatIcon from '@/components/game/StatIcon.vue';
import { seatColour, type MatchState, type SeatInfo } from '@/types/game';
import { ref, watch } from 'vue';

/** Everyone's Health, Energy, tiles and hand at a glance, always on screen (on a phone the player panels are far below the board). */
const props = defineProps<{ match: MatchState; seats: SeatInfo[]; you: number | null }>();

// a number floats up from a player's Health or Energy when it changes, so a hit or a heal is seen where it lands
type Float = { id: number; seat: number; kind: 'health' | 'energy'; delta: number };
const floats = ref<Float[]>([]);
let next = 0;
const last = new Map<string, number>();
watch(
    () => props.match.players.map((p) => [p.seat, p.health, p.energy] as const),
    (rows) => {
        for (const [seat, health, energy] of rows) {
            for (const [kind, now] of [
                ['health', health],
                ['energy', energy],
            ] as const) {
                const key = `${seat}:${kind}`;
                const before = last.get(key);
                last.set(key, now);
                if (before === undefined || before === now) continue;
                const f = { id: next++, seat, kind, delta: now - before };
                floats.value.push(f);
                setTimeout(() => (floats.value = floats.value.filter((x) => x.id !== f.id)), 1400);
            }
        }
    },
    { immediate: true },
);
const floatsFor = (seat: number, kind: Float['kind']) => floats.value.filter((f) => f.seat === seat && f.kind === kind);
const ratio = (n: number, max: number) => `${Math.max(0, Math.min(100, (n / Math.max(1, max)) * 100))}%`;
const healthColour = (r: number) => (r > 0.5 ? '#4ade80' : r > 0.25 ? '#fbbf24' : '#fb7185');
</script>

<template>
    <ul class="flex flex-wrap gap-2 border-b border-slate-800 px-4 py-1.5 text-sm" aria-label="Scoreboard" data-testid="scoreboard">
        <li
            v-for="p in match.players"
            :key="p.seat"
            class="flex min-w-[10.5rem] flex-1 items-center gap-3 rounded-md border bg-slate-900/70 px-3 py-1"
            :class="p.seat === match.turn.active ? 'border-sky-500' : 'border-slate-800'"
            :style="p.seat === match.turn.active ? { boxShadow: `0 0 0 1px ${seatColour(p.seat)}55` } : {}"
        >
            <SeatMark :seat="p.seat" :size="16" />
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-baseline gap-x-2 lg:flex-nowrap">
                    <span class="truncate font-semibold">{{ seats.find((s) => s.number === p.seat)?.name }}</span>
                    <span v-if="p.seat === you" class="text-xs text-slate-400">you</span>
                    <span v-if="p.eliminated" class="rounded bg-rose-900 px-1.5 text-xs">out</span>
                    <span v-else-if="p.defeated" class="rounded bg-amber-900 px-1.5 text-xs">defeated</span>
                    <div class="flex gap-3 text-xs text-slate-300 lg:ml-auto">
                        <span class="relative text-rose-300" title="Health"
                            ><StatIcon kind="heart" /> {{ p.health }}
                            <span
                                v-for="f in floatsFor(p.seat, 'health')"
                                :key="f.id"
                                class="float-up pointer-events-none absolute -top-1 left-4 text-sm font-bold"
                                :class="f.delta < 0 ? 'text-rose-400' : 'text-emerald-300'"
                                aria-hidden="true"
                                >{{ f.delta > 0 ? '+' : '' }}{{ f.delta }}</span
                            ></span
                        >
                        <span class="relative text-amber-300" title="Energy"
                            ><StatIcon kind="bolt" /> {{ p.energy }}
                            <span
                                v-for="f in floatsFor(p.seat, 'energy')"
                                :key="f.id"
                                class="float-up pointer-events-none absolute -top-1 left-4 text-sm font-bold"
                                :class="f.delta < 0 ? 'text-slate-300' : 'text-amber-300'"
                                aria-hidden="true"
                                >{{ f.delta > 0 ? '+' : '' }}{{ f.delta }}</span
                            ></span
                        >
                        <span class="text-cyan-300" :title="`Tiles: ${p.tiles} of ${match.turn.tiles_to_win} needed`"
                            ><StatIcon kind="tile" /> {{ p.tiles }}/{{ match.turn.tiles_to_win }}</span
                        >
                        <span class="text-slate-300" title="Cards in hand"><StatIcon kind="cards" /> {{ p.hand_count ?? '?' }}</span>
                    </div>
                </div>
                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-800" :title="`Health ${p.health}/${p.max_health}`">
                    <div
                        class="h-full rounded-full"
                        :style="{ width: ratio(p.health, p.max_health), background: healthColour(p.health / p.max_health) }"
                    />
                </div>
            </div>
        </li>
    </ul>
</template>
