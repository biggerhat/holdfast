<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { seatColour, type CardDef, type Prize, type StruggleState } from '@/types/game';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    /** 'contest': the target is deciding whether to start a struggle. 'bid': one is under way. */
    mode: 'contest' | 'bid';
    card: CardDef;
    attacker: number;
    defender: number;
    struggle: StruggleState | null;
    /** my seat, and whether it is my move */
    you: number | null;
    myTurn: boolean;
    myEnergy: number;
    names: Record<number, string>;
    busy: boolean;
    secondsLeft: number;
}>();

const emit = defineEmits<{ bid: [n: number]; concede: []; contest: [n: number]; skip: [] }>();

const standing = computed(() => (props.mode === 'contest' ? 0 : (props.struggle?.standing ?? 0)));
const min = computed(() => standing.value + 1);
const max = computed(() => props.myEnergy);
const amount = ref(min.value);
// keep the stepper inside what is legal as the standing bid and my Energy change
watch([min, max], () => (amount.value = Math.min(Math.max(amount.value, min.value), Math.max(max.value, min.value))), { immediate: true });
const canAfford = computed(() => max.value >= min.value);

function describe(p: Prize): string {
    const n = p.amount ?? 0;
    return (
        {
            extra_damage: `${n} extra damage`,
            reduce_damage: `${n} less damage`,
            cancel: 'the card is cancelled',
            draw: `draw ${n} card${n === 1 ? '' : 's'}`,
            gain_energy: `gain ${n} Energy`,
        } as Record<Prize['type'], string>
    )[p.type];
}
const prizes = (list: Prize[] | undefined) => (list ?? []).map(describe).join(', ') || 'nothing extra';
const bidOf = (seat: number) => (seat === props.attacker ? (props.struggle?.attacker_bid ?? 0) : (props.struggle?.defender_bid ?? 0));
</script>

<template>
    <section class="rounded-lg border-2 border-fuchsia-500/70 bg-fuchsia-950/40 p-3 text-sm text-slate-100" aria-label="Power Struggle">
        <h2 class="mb-2 text-xs font-semibold uppercase tracking-widest text-fuchsia-300">
            {{ mode === 'contest' ? 'Contest this card?' : 'Power Struggle' }} · {{ card.name }}
        </h2>

        <div v-if="mode === 'bid'" class="mb-3 grid grid-cols-2 gap-3">
            <div
                v-for="seat in [attacker, defender]"
                :key="seat"
                class="rounded-md border border-slate-700 bg-slate-900/70 p-2"
                :class="struggle?.turn === seat ? 'ring-2 ring-fuchsia-400' : ''"
            >
                <div class="flex items-center gap-2">
                    <span class="h-3 w-3 rounded-full" :style="{ background: seatColour(seat) }" />
                    <span class="font-semibold">{{ names[seat] }}</span>
                    <span class="text-xs text-slate-400">{{ seat === attacker ? 'attacker' : 'defender' }}</span>
                </div>
                <div class="mt-1 text-2xl font-bold tabular-nums">⚡ {{ bidOf(seat) }}</div>
            </div>
        </div>

        <ul class="mb-3 space-y-0.5 text-xs text-slate-300">
            <li>
                <strong>{{ names[attacker] }}</strong> wins: {{ prizes(card.struggle?.attacker_wins) }}
            </li>
            <li>
                <strong>{{ names[defender] }}</strong> wins: {{ prizes(card.struggle?.defender_wins) }}
            </li>
            <li class="text-slate-400">Everyone pays what they bid, win or lose. The card goes ahead either way.</li>
            <li v-if="mode === 'contest'" class="text-slate-400">Your bid opens the struggle. {{ names[attacker] }} can then raise it or give up.</li>
        </ul>

        <div v-if="(mode === 'bid' && myTurn) || mode === 'contest'" class="flex flex-wrap items-center gap-2">
            <template v-if="canAfford">
                <Button
                    size="icon"
                    variant="outline"
                    class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white disabled:opacity-30"
                    :disabled="amount <= min"
                    aria-label="Bid less"
                    @click="amount--"
                    >−</Button
                >
                <span class="w-10 text-center text-lg font-bold tabular-nums" aria-live="polite">{{ amount }}</span>
                <Button
                    size="icon"
                    variant="outline"
                    class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white disabled:opacity-30"
                    :disabled="amount >= max"
                    aria-label="Bid more"
                    @click="amount++"
                    >+</Button
                >
                <Button
                    class="bg-fuchsia-600 text-white hover:bg-fuchsia-500"
                    :disabled="busy"
                    @click="mode === 'contest' ? emit('contest', amount) : emit('bid', amount)"
                >
                    {{ mode === 'contest' ? `Contest with ${amount}` : `Bid ${amount}` }}
                </Button>
            </template>
            <span v-else class="text-xs text-slate-400">You cannot afford to raise.</span>
            <Button
                v-if="mode === 'bid'"
                variant="outline"
                class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                :disabled="busy"
                @click="emit('concede')"
            >
                Give up
            </Button>
            <span class="ml-auto text-xs text-slate-400">You have ⚡ {{ myEnergy }}</span>
        </div>
        <div v-else class="flex items-center gap-3 text-xs text-slate-300">
            <span>Waiting for {{ names[struggle?.turn ?? defender] }} to bid or give up…</span>
            <span class="tabular-nums opacity-70">{{ secondsLeft }}s</span>
            <Button
                v-if="secondsLeft === 0 && struggle?.turn !== you"
                size="sm"
                variant="outline"
                class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                :disabled="busy"
                @click="emit('skip')"
                >Skip</Button
            >
        </div>
    </section>
</template>
