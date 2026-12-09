<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { clock } from '@/lib/clock';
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
    /** cards in my hand that can be pitched into the bid, how many more I may, and the value I have already pitched in */
    pitchable: { instance: number; name: string; pitch: number; win: { type: string; amount: number } | null }[];
    cardsLeft: number;
    myCredit: number;
    names: Record<number, string>;
    busy: boolean;
    secondsLeft: number;
    /** folded down to its title bar, so the board can be used */
    collapsed?: boolean;
}>();

const emit = defineEmits<{ bid: [n: number, pitch: number[]]; concede: []; contest: [n: number, pitch: number[]]; skip: []; toggle: [] }>();

const chosen = ref<number[]>([]);
const extra = computed(() => props.pitchable.filter((c) => chosen.value.includes(c.instance)).reduce((t, c) => t + c.pitch, 0));
function toggle(instance: number) {
    if (chosen.value.includes(instance)) chosen.value = chosen.value.filter((i) => i !== instance);
    else if (chosen.value.length < props.cardsLeft) chosen.value = [...chosen.value, instance];
}
// a card that left the hand (or a new bid round) clears the selection
watch(
    () => props.pitchable.map((c) => c.instance).join(),
    () => (chosen.value = chosen.value.filter((i) => props.pitchable.some((c) => c.instance === i))),
);

const standing = computed(() => (props.mode === 'contest' ? 0 : (props.struggle?.standing ?? 0)));
const min = computed(() => standing.value + 1);
const max = computed(() => props.myEnergy + props.myCredit + extra.value);
const amount = ref(min.value);
// keep the stepper inside what is legal as the standing bid and my Energy change
watch([min, max], () => (amount.value = Math.min(Math.max(amount.value, min.value), Math.max(max.value, min.value))), { immediate: true });
const canAfford = computed(() => max.value >= min.value);
function send() {
    const pitch = chosen.value;
    chosen.value = [];
    if (props.mode === 'contest') emit('contest', amount.value, pitch);
    else emit('bid', amount.value, pitch);
}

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
const WIN_LABEL: Record<string, string> = { draw: 'draw', gain_energy: '+⚡', heal: 'heal' };
const winText = (w: { type: string; amount: number }) => `${WIN_LABEL[w.type] ?? w.type} ${w.amount}`;
const creditOf = (seat: number) => (seat === props.attacker ? (props.struggle?.attacker_credit ?? 0) : (props.struggle?.defender_credit ?? 0));
const bidOf = (seat: number) => (seat === props.attacker ? (props.struggle?.attacker_bid ?? 0) : (props.struggle?.defender_bid ?? 0));
</script>

<template>
    <section
        class="max-h-[60vh] overflow-y-auto rounded-lg border-2 border-fuchsia-500 bg-slate-950 p-3 text-sm text-slate-100 shadow-2xl shadow-black/60"
        aria-label="Power Struggle"
    >
        <div class="flex items-center gap-2" :class="collapsed ? '' : 'mb-2'">
            <h2 class="min-w-0 flex-1 truncate text-xs font-semibold uppercase tracking-widest text-fuchsia-300">
                {{ mode === 'contest' ? 'Contest this card?' : 'Power Struggle' }} · {{ card.name }}
            </h2>
            <span v-if="collapsed && ((mode === 'bid' && myTurn) || mode === 'contest')" class="text-xs text-amber-300">Your move</span>
            <button
                type="button"
                class="shrink-0 rounded-sm border border-fuchsia-400/60 px-2 py-0.5 text-xs uppercase tracking-wide text-fuchsia-200 hover:bg-fuchsia-900/50"
                :aria-expanded="!collapsed"
                data-testid="struggle-toggle"
                @click="emit('toggle')"
            >
                {{ collapsed ? 'Open' : 'Hide' }}
            </button>
        </div>

        <div v-show="!collapsed">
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
                    <div class="mt-1 text-2xl font-bold tabular-nums">
                        ⚡ {{ bidOf(seat) }}
                        <span v-if="creditOf(seat) > 0" class="text-xs font-normal text-fuchsia-300">({{ creditOf(seat) }} from cards)</span>
                    </div>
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
                <li v-if="mode === 'contest'" class="text-slate-400">
                    Your bid opens the struggle. {{ names[attacker] }} can then raise it or give up.
                </li>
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
                    <Button class="bg-fuchsia-600 text-white hover:bg-fuchsia-500" :disabled="busy" @click="send()">
                        {{ mode === 'contest' ? `Contest with ${amount}` : `Bid ${amount}` }}
                    </Button>
                </template>
                <span v-else class="text-xs text-slate-400"
                    >You cannot afford to raise yet{{ pitchable.length && cardsLeft ? ': pitch a card below' : '' }}.</span
                >
                <Button
                    v-if="mode === 'bid'"
                    variant="outline"
                    class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                    :disabled="busy"
                    @click="emit('concede')"
                >
                    Give up
                </Button>
                <span class="ml-auto text-xs text-slate-400"
                    >You have ⚡ {{ myEnergy }}<template v-if="myCredit > 0"> + {{ myCredit }} pitched</template
                    ><template v-if="extra > 0"> + {{ extra }} from cards</template></span
                >
            </div>
            <div
                v-if="((mode === 'bid' && myTurn) || mode === 'contest') && pitchable.length && cardsLeft > 0"
                class="mt-2"
                data-testid="struggle-pitch"
            >
                <div class="mb-1 text-xs text-slate-400">
                    Pitch up to {{ cardsLeft }} card{{ cardsLeft === 1 ? '' : 's' }} into your bid. They count toward it and are lost, win or lose.
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="c in pitchable"
                        :key="c.instance"
                        type="button"
                        class="rounded border px-2 py-1 text-xs"
                        :class="
                            chosen.includes(c.instance)
                                ? 'border-fuchsia-300 bg-fuchsia-600/40 text-white'
                                : 'border-slate-600 bg-slate-900/70 text-slate-200 hover:bg-slate-800'
                        "
                        :disabled="!chosen.includes(c.instance) && chosen.length >= cardsLeft"
                        :aria-pressed="chosen.includes(c.instance)"
                        @click="toggle(c.instance)"
                    >
                        {{ c.name }} <span class="font-bold text-fuchsia-300">+{{ c.pitch }}</span
                        ><span v-if="c.win" class="ml-1 text-emerald-300" title="If you win the struggle">★ {{ winText(c.win) }}</span>
                    </button>
                </div>
            </div>
            <div v-else class="flex items-center gap-3 text-xs text-slate-300">
                <span>Waiting for {{ names[struggle?.turn ?? defender] }} to bid or give up…</span>
                <span class="tabular-nums opacity-70">{{ clock(secondsLeft) }}</span>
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
        </div>
    </section>
</template>
