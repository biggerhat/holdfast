<script setup lang="ts">
import GameLog from '@/components/game/GameLog.vue';
import type { CardDef, LogEntry, SeatInfo } from '@/types/game';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    uuid: string;
    status: string;
    winner_seat: number | null;
    seats: Pick<SeatInfo, 'number' | 'name' | 'champion'>[];
    cards: Record<string, Pick<CardDef, 'name'>>;
    log: LogEntry[];
}>();
const winner = computed(() => props.seats.find((s) => s.number === props.winner_seat)?.name ?? null);
</script>

<template>
    <Head title="Match log" />
    <div class="min-h-screen bg-slate-950 p-6 text-slate-100">
        <div class="mx-auto max-w-2xl space-y-4">
            <div class="flex items-center justify-between">
                <h1 class="text-xl font-bold">Match log</h1>
                <Link :href="route('games.show', uuid)" class="text-sm text-cyan-300 hover:underline">Back to the match</Link>
            </div>
            <p class="text-sm text-slate-400">
                {{ seats.map((s) => s.name).join(' vs ') }}
                <span v-if="winner"> · {{ winner }} won</span>
                <span v-else-if="status !== 'finished'"> · still being played</span>
            </p>
            <div class="rounded-lg border border-slate-800 bg-slate-900/60 p-4">
                <GameLog :log="log" :seats="seats as SeatInfo[]" :cards="cards as Record<string, CardDef>" :limit="100000" />
            </div>
        </div>
    </div>
</template>
