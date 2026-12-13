<script setup lang="ts">
import HexBoard from '@/components/game/HexBoard.vue';
import SeatMark from '@/components/game/SeatMark.vue';
import type { GameView, PlayerInfo } from '@/types/game';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ game: GameView }>();
const d = computed(() => props.game.deploy!);
const you = computed(() => props.game.you);
const name = (seat: number) => props.game.seats.find((s) => s.number === seat)?.name ?? `Seat ${seat}`;
const myTurn = computed(() => d.value.picker !== null && d.value.picker === you.value);
const error = ref('');
const busy = ref(false);

const legal = computed(() => new Set(myTurn.value ? d.value.legal : []));
const picked = computed(() => Object.entries(d.value.picks).map(([seat, hex]) => ({ seat: Number(seat), hex })));
/** a Champion token on every tile already chosen */
const tokens = computed(() =>
    picked.value.map(
        (p) => ({ seat: p.seat, hex: p.hex, health: 1, max_health: 1, eliminated: false, defeated: false, drones: [] }) as unknown as PlayerInfo,
    ),
);
const emblems = computed(() => Object.fromEntries(props.game.seats.map((s) => [s.number, s.champion])));

function choose(key: string) {
    if (!myTurn.value || busy.value) return;
    if (!legal.value.has(key)) {
        error.value = 'Pick one of the lit edge tiles: at least 3 tiles from every other Champion.';
        return;
    }
    error.value = '';
    busy.value = true;
    router.post(
        route('games.deploy', props.game.uuid),
        { hex: key },
        {
            preserveScroll: true,
            onFinish: () => (busy.value = false),
            onCancel: () => (busy.value = false),
            onError: (e) => (error.value = e.deploy ?? 'That tile is not allowed.'),
        },
    );
}
</script>

<template>
    <div class="mx-auto flex min-h-screen max-w-5xl flex-col gap-3 p-4" data-testid="deploy">
        <header class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-bold uppercase tracking-wide text-cyan-300">Choose where to deploy</h1>
            <span v-if="d.picker !== null" class="flex items-center gap-2 rounded bg-slate-800 px-3 py-1 text-sm" role="status">
                <SeatMark :seat="d.picker" :size="16" />
                {{ myTurn ? 'Your pick: click a lit tile on the edge' : `Waiting for ${name(d.picker)} to choose` }}
            </span>
        </header>
        <p class="text-sm text-slate-400">
            Each player picks one edge tile, one after another, at least {{ d.min_distance }} tiles from every other Champion. When everyone has
            chosen, the turn order is drawn at random: choosing first or last does not decide who moves first.
        </p>
        <ol class="flex flex-wrap gap-2 text-sm" aria-label="Order of choosing">
            <li
                v-for="(seat, i) in d.order"
                :key="seat"
                class="flex items-center gap-2 rounded border px-3 py-1"
                :class="seat === d.picker ? 'border-sky-500 bg-slate-900' : 'border-slate-800 text-slate-400'"
            >
                {{ i + 1 }}. <SeatMark :seat="seat" /> {{ name(seat) }}<span v-if="seat === you" class="text-xs text-slate-400">(you)</span>
                <span v-if="d.picks[seat]" class="text-emerald-300">✓ chosen</span>
            </li>
        </ol>
        <div class="h-[62vh] min-h-[22rem] rounded-lg border border-slate-800 bg-slate-900/60 p-2">
            <HexBoard
                :cells="d.cells"
                :walls="d.walls"
                :players="tokens"
                :active-seat="d.picker ?? 0"
                :reachable="legal"
                :path="[]"
                :targets="new Set()"
                :target-seats="new Set()"
                :you="you"
                :emblems="emblems"
                @hex="choose"
            />
        </div>
        <p class="min-h-5 text-sm" :class="error ? 'text-rose-400' : 'text-slate-400'" role="alert">
            {{ error || (myTurn ? 'Lit tiles are the ones you may take.' : '') }}
        </p>
    </div>
</template>
