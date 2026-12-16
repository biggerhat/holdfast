<script setup lang="ts">
import CardFace from '@/components/game/CardFace.vue';
import SeatMark from '@/components/game/SeatMark.vue';
import type { CardDef } from '@/types/game';

/** A card someone else just played, shown in full for a moment so nobody has to find it in the log. */
defineProps<{ who: string; seat: number; verb: string; card: CardDef | null }>();
</script>

<template>
    <div
        class="pointer-events-none fixed left-1/2 top-52 z-40 w-40 -translate-x-1/2 animate-[flash-in_.25s_ease-out] sm:w-56"
        role="status"
        data-testid="card-flash"
    >
        <p class="mb-1 text-center text-sm font-semibold text-slate-100 drop-shadow"><SeatMark :seat="seat" /> {{ who }} {{ verb }}</p>
        <CardFace v-if="card" :card="card" as="div" class="shadow-[0_0_30px_rgba(34,211,238,0.35)]" />
        <div v-else class="rounded-sm border-2 border-slate-600 bg-slate-900 p-6 text-center text-sm text-slate-300">A card, face down</div>
    </div>
</template>
