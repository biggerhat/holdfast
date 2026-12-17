<script setup lang="ts">
import KeywordText from '@/components/game/KeywordText.vue';
import SeatMark from '@/components/game/SeatMark.vue';
import { Button } from '@/components/ui/button';
import { useCards } from '@/composables/useCards';
import { hint } from '@/lib/glossary';
import type { GameView, MatchState } from '@/types/game';
import { ref } from 'vue';

/** One card per player beside the board: health, tiles, statuses and (opened) equipment, with the equipment actions. */
const props = defineProps<{
    match: MatchState;
    seats: GameView['seats'];
    you: number | null;
    /** seats whose equipment the selected card could destroy or steal */
    destroyable: Set<number>;
    /** the card being played, for the "Destroy this" button */
    selectedInstance: number | null;
    canUseOwn: boolean;
    busy: boolean;
    energy: number;
}>();
const emit = defineEmits<{ send: [payload: Record<string, unknown>]; pile: [title: string, ids: string[]] }>();

const cards = useCards();
const seatOf = (seat: number) => props.seats.find((s) => s.number === seat);
const name = (seat: number) => seatOf(seat)?.name ?? `Player ${seat}`;
const teamOf = (seat: number) => seatOf(seat)?.team ?? null;
const canDestroy = (seat: number) => props.destroyable.has(seat);
const cashable = (item: { card: string; charge: number; cashed?: boolean }) => {
    const cash = cards.value[item.card].equipment?.cash_in;
    return !!cash && item.charge >= cash.cost && !item.cashed;
};

// which players' details are open (kept between visits)
const OPEN_KEY = 'holdfast.openSeats';
const openSeats = ref<number[]>(
    (() => {
        try {
            return JSON.parse((typeof localStorage !== 'undefined' && localStorage.getItem(OPEN_KEY)) || '[]');
        } catch {
            return [];
        }
    })(),
);
const isOpen = (seat: number) => openSeats.value.includes(seat) || canDestroy(seat);
const toggleSeat = (seat: number) => {
    openSeats.value = openSeats.value.includes(seat) ? openSeats.value.filter((x) => x !== seat) : [...openSeats.value, seat];
    localStorage.setItem(OPEN_KEY, JSON.stringify(openSeats.value));
};
</script>

<template>
    <section class="space-y-2" aria-label="Players">
        <article
            v-for="p in match.players"
            :key="p.seat"
            class="rounded-lg border bg-slate-900 p-3 text-sm"
            :class="p.seat === match.turn.active ? 'border-sky-500' : 'border-slate-800'"
        >
            <button
                type="button"
                class="flex w-full flex-col gap-1.5 text-left"
                :aria-expanded="isOpen(p.seat)"
                :data-testid="`player-toggle-${p.seat}`"
                @click="toggleSeat(p.seat)"
            >
                <span class="flex items-center gap-2">
                    <SeatMark :seat="p.seat" :size="16" />
                    <span class="font-semibold">{{ name(p.seat) }}</span>
                    <span v-if="teamOf(p.seat) !== null" class="rounded bg-slate-800 px-1.5 text-xs text-cyan-200" data-testid="team-badge"
                        >Team {{ teamOf(p.seat) === 1 ? 'A' : 'B' }}</span
                    >
                    <span v-if="p.seat === you" class="text-xs text-slate-400">(you)</span>
                    <span v-if="p.eliminated" class="rounded bg-rose-900 px-2 text-xs">out</span>
                    <span v-else-if="p.defeated" class="rounded bg-amber-900 px-2 text-xs">defeated</span>
                    <span class="ml-auto text-xs text-slate-400" aria-hidden="true">{{ isOpen(p.seat) ? '▾' : '▸' }}</span>
                </span>
                <span class="text-xs text-slate-400" data-testid="loadout-line"
                    >{{ seatOf(p.seat)?.champion_name }} · {{ seatOf(p.seat)?.coach_name }} · {{ seatOf(p.seat)?.sponsor_name }}</span
                >
                <span class="h-1.5 w-full overflow-hidden rounded-full bg-slate-800" aria-hidden="true">
                    <span
                        class="block h-full bg-emerald-400"
                        :style="{ width: `${Math.max(0, Math.min(100, (p.health / p.max_health) * 100))}%` }"
                    ></span>
                </span>
                <span class="flex flex-wrap gap-x-3 text-xs text-slate-300">
                    <span>❤ {{ p.health }}/{{ p.max_health }}</span>
                    <span :title="`${p.tiles} of ${match.turn.tiles_to_win} tiles needed to win`"
                        >▣ {{ Math.round((p.tiles / match.turn.tiles_to_win) * 100) }}%</span
                    >
                    <span :title="`Energy now${p.energy_income ? `; +${p.energy_income} at the start of each of their turns` : ''}`"
                        >⚡ {{ p.energy }}<template v-if="p.energy_income"> (+{{ p.energy_income }})</template></span
                    >
                    <span title="Speed: movement points each turn">➤ {{ p.speed }}</span>
                    <span>🂠 {{ p.hand_count ?? '?' }}</span>
                    <span v-if="p.equipment.length">⚙ {{ p.equipment.length }}</span>
                </span>
            </button>
            <p
                v-if="p.rooted || p.silenced || p.ward || p.flies || p.cloaked || p.veiled || p.renown || p.forecast || p.bounty || p.incoming"
                class="mt-2 flex flex-wrap gap-1 text-xs"
                data-testid="statuses"
            >
                <span v-if="p.rooted" class="rounded-sm border border-lime-400/40 px-1.5 py-0.5 text-lime-300" title="Rooted: cannot walk this turn"
                    >Rooted</span
                >
                <span v-if="p.silenced" class="rounded-sm border border-orange-400/40 px-1.5 py-0.5 text-orange-300" :title="hint('Silenced')"
                    >Silenced</span
                >
                <span v-if="p.ward" class="rounded-sm border border-sky-400/40 px-1.5 py-0.5 text-sky-300" :title="hint('Ward')"
                    >Ward {{ p.ward }}</span
                >
                <span v-if="p.flies" class="rounded-sm border border-slate-400/40 px-1.5 py-0.5 text-slate-200" :title="hint('Flies')">Flies</span>
                <span v-if="p.cloaked" class="rounded-sm border border-violet-400/40 px-1.5 py-0.5 text-violet-300" :title="hint('Cloaked')"
                    >Cloaked</span
                >
                <span v-if="p.veiled" class="rounded-sm border border-slate-500 px-1.5 py-0.5 text-slate-300" :title="hint('Veiled')">Veiled</span>
                <span v-if="p.renown" class="rounded-sm border border-amber-400/40 px-1.5 py-0.5 text-amber-300" :title="hint('Renown')"
                    >★ Renown {{ p.renown }}</span
                >
                <span v-if="p.bounty" class="rounded-sm border border-rose-400/40 px-1.5 py-0.5 text-rose-300" :title="hint('Bounty')"
                    >Bounty {{ p.bounty }}</span
                >
                <span
                    v-if="p.incoming"
                    class="rounded-sm border border-emerald-400/40 px-1.5 py-0.5 text-emerald-300"
                    :title="hint('Incoming Energy')"
                    >+{{ p.incoming }} Energy incoming</span
                >
                <span v-if="p.forecast" class="rounded-sm border border-cyan-400/40 px-1.5 py-0.5 text-cyan-300" :title="hint('Forecast')"
                    >Forecast: {{ p.forecast }}</span
                >
            </p>
            <div v-show="isOpen(p.seat)" data-testid="player-detail">
                <div class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-xs text-slate-300">
                    <span
                        >⚡ {{ p.energy }}/{{ p.energy_cap ?? match.turn.energy_cap
                        }}<template v-if="p.energy_income"> · +{{ p.energy_income }} a turn</template></span
                    >
                    <span>▣ {{ p.tiles }}/{{ match.turn.tiles_to_win }} tiles</span>
                    <span>🂠 {{ p.hand_count ?? '?' }}/{{ p.max_hand }} in hand</span>
                    <span>Speed {{ p.speed }}</span>
                    <span>Range {{ p.range }}</span>
                </div>
                <details v-if="p.signature.passive" class="mt-2 text-xs text-slate-300" data-testid="passive">
                    <summary class="cursor-pointer select-none">
                        <span class="font-semibold text-slate-100">{{ p.signature.passive.name }}.</span>
                        <span class="text-cyan-300">details</span>
                    </summary>
                    <p class="mt-1 text-slate-300">{{ p.signature.passive.text }}</p>
                </details>
                <button
                    v-if="p.seat !== you && p.discard.length"
                    type="button"
                    class="mt-2 text-xs text-slate-300 underline decoration-dotted hover:text-slate-100"
                    @click="emit('pile', `${name(p.seat)}'s discard pile`, p.discard)"
                >
                    Their discard pile ({{ p.discard.length }})
                </button>
                <p v-if="p.drones?.length" class="mt-2 text-xs text-slate-300" data-testid="drone-slots">
                    ◆ {{ p.drones.length }} drone{{ p.drones.length > 1 ? 's' : '' }} (each fills an item slot)
                </p>
                <ul v-if="p.equipment.length" class="mt-2 space-y-1" :aria-label="`${name(p.seat)} equipment`">
                    <li
                        v-for="item in p.equipment"
                        :key="item.instance"
                        data-testid="equipment"
                        class="rounded border border-slate-700 bg-slate-800/60 p-2 text-xs"
                        :class="canDestroy(p.seat) ? 'border-amber-500 ring-1 ring-amber-500' : ''"
                    >
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-slate-100">{{ cards[item.card].name }}</span>
                            <span v-if="cards[item.card].equipment?.cash_in" class="ml-auto text-amber-300" title="Charge">
                                ⚡ {{ item.charge
                                }}<template v-if="cards[item.card].equipment?.cash_in">/{{ cards[item.card].equipment?.cash_in?.cost }}</template>
                            </span>
                        </div>
                        <p class="mt-1 text-slate-300"><KeywordText :text="cards[item.card].text" /></p>
                        <div v-if="p.seat === you && canUseOwn && cards[item.card].equipment?.cash_in" class="mt-2 flex flex-wrap gap-1">
                            <Button
                                size="sm"
                                variant="secondary"
                                :disabled="busy || energy < 1"
                                @click="emit('send', { type: 'charge', instance: item.instance, amount: 1 })"
                                >Charge +1</Button
                            >
                            <Button size="sm" :disabled="busy || !cashable(item)" @click="emit('send', { type: 'cash_in', instance: item.instance })"
                                >Cash in</Button
                            >
                        </div>
                        <Button
                            v-if="canDestroy(p.seat)"
                            size="sm"
                            class="mt-2"
                            :disabled="busy"
                            @click="
                                emit('send', {
                                    type: 'play_card',
                                    instance: selectedInstance!,
                                    target_player: p.seat,
                                    target_item: item.instance,
                                })
                            "
                            >Destroy this</Button
                        >
                    </li>
                </ul>
            </div>
        </article>
    </section>
</template>
