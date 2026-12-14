<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import SkirmishBoard from '@/components/skirmish/SkirmishBoard.vue';
import TeamPicker from '@/components/skirmish/TeamPicker.vue';
import { seatColour } from '@/types/game';
import type { SkirmishChampion, SkirmishLog, SkirmishPiece, SkirmishState } from '@/types/skirmish';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{ skirmish: SkirmishState; joinable: boolean; champions: SkirmishChampion[] }>();
const page = usePage();
const errors = computed(() => (page.props.errors ?? {}) as Record<string, string>);

const m = computed(() => props.skirmish.match);
const pieces = computed<SkirmishPiece[]>(() => m.value?.pieces ?? []);
const myTurn = computed(() => !!m.value && !m.value.finished && m.value.active === props.skirmish.you);
const name = (seat: number) => props.skirmish.names[seat] ?? `Player ${seat}`;

// choosing: the Champion already acting this turn is chosen for you
const selected = ref<number | null>(null);
const aiming = ref(false);
watch(
    () => [m.value?.activation?.piece, m.value?.active, props.skirmish.version],
    () => {
        selected.value = myTurn.value ? (m.value?.activation?.piece ?? null) : null;
        aiming.value = false;
    },
    { immediate: true },
);
const chosen = computed(() => (selected.value === null ? null : (pieces.value[selected.value] ?? null)));
const opts = computed(() => chosen.value?.options ?? null);
const reach = computed(() => (opts.value && !aiming.value ? opts.value.reach : []));
const targets = computed(() => (!opts.value ? [] : aiming.value ? (opts.value.ability ?? []) : opts.value.attack));

const busy = ref(false);
const send = (action: Record<string, string | number | null>) => {
    if (busy.value) return;
    busy.value = true;
    router.post(route('skirmish.actions', props.skirmish.uuid), action, { preserveScroll: true, onFinish: () => (busy.value = false) });
};
const onTile = (hex: string) => {
    if (!myTurn.value) return;
    const here = pieces.value.find((p) => p.hex === hex);
    if (chosen.value && targets.value.includes(hex)) {
        send({ type: aiming.value ? 'ability' : 'attack', piece: chosen.value.i, target: hex });
        return;
    }
    if (chosen.value && reach.value.includes(hex)) {
        send({ type: 'move', piece: chosen.value.i, to: hex });
        return;
    }
    if (here && here.seat === props.skirmish.you && here.options && !here.options.cannot) {
        selected.value = here.i;
        aiming.value = false;
        return;
    }
    if (!m.value?.activation) selected.value = null;
};
const useAbility = () => {
    if (!chosen.value || !opts.value?.ability) return;
    if (chosen.value.ability.target === 'self') send({ type: 'ability', piece: chosen.value.i });
    else aiming.value = !aiming.value;
};
const endTurn = () => send({ type: 'end_turn' });

// waiting on someone else: look again every few seconds
let timer: ReturnType<typeof setInterval> | undefined;
const waiting = computed(() => props.skirmish.status === 'lobby' || (!!m.value && !m.value.finished && !myTurn.value && props.skirmish.you !== null));
watch(
    waiting,
    (w) => {
        clearInterval(timer);
        if (w) timer = setInterval(() => router.reload({ only: ['skirmish'] }), 2500);
    },
    { immediate: true },
);
const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape') {
        aiming.value = false;
        if (!m.value?.activation) selected.value = null;
    }
    if (e.key.toLowerCase() === 'e' && myTurn.value && !busy.value) endTurn();
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    clearInterval(timer);
    window.removeEventListener('keydown', onKey);
});

// the log in words
const pieceName = (i?: number) => (i === undefined ? '' : (pieces.value[i]?.name ?? ''));
const line = (l: SkirmishLog): string => {
    switch (l.kind) {
        case 'move':
            return `${pieceName(l.piece)} walks.`;
        case 'hit':
            return l.how === 'overload'
                ? `${pieceName(l.victim)} takes ${l.amount} from the overload.`
                : `${pieceName(l.piece)} hits ${pieceName(l.victim)} for ${l.amount}.`;
        case 'fall':
            return `${pieceName(l.piece)} falls.`;
        case 'ability':
            return `${pieceName(l.piece)} uses ${l.name}.`;
        case 'heal':
            return `${pieceName(l.piece)} heals ${l.amount} on the core.`;
        default:
            return `${name(l.seat)} passes.`;
    }
};
const log = computed(() => [...(m.value?.log ?? [])].reverse());
const lastMove = computed(() => {
    const mv = [...(m.value?.log ?? [])].reverse().find((l) => l.kind === 'move');
    return mv?.from && mv.to ? { from: mv.from, to: mv.to } : null;
});
const result = computed(() => {
    if (!m.value?.finished) return null;
    if (m.value.winner === null) return 'A draw.';
    if (props.skirmish.you === null) return `${name(m.value.winner)} wins.`;
    return m.value.winner === props.skirmish.you ? 'You win!' : `${name(m.value.winner)} wins.`;
});

// joining a friend's skirmish
const team = ref<string[]>([]);
const joinName = ref('');
const join = () => router.post(route('skirmish.join', props.skirmish.uuid), { team: team.value, name: joinName.value });
const copied = ref(false);
const copyInvite = async () => {
    await navigator.clipboard?.writeText(props.skirmish.invite ?? '');
    copied.value = true;
};
const status = computed(() => {
    if (!m.value) return '';
    if (m.value.finished) return result.value ?? '';
    if (myTurn.value) return m.value.activation ? 'Your turn: attack, use its ability, or end the turn.' : 'Your turn: pick one of your Champions.';
    return `${name(m.value.active)} is thinking…`;
});
</script>

<template>
    <Head :title="myTurn ? '● Your move · Skirmish' : 'Skirmish'" />
    <SiteLayout>
        <div v-if="joinable" class="mx-auto max-w-6xl px-4 py-10" data-testid="skirmish-join">
            <h1 class="text-3xl font-bold uppercase tracking-wide">{{ name(1) }} wants a skirmish</h1>
            <p class="mt-2 text-slate-300">Pick your three Champions and take the other side.</p>
            <label class="mt-6 block max-w-sm text-sm text-slate-300"
                >Your name
                <input
                    v-model="joinName"
                    maxlength="40"
                    class="mt-1 block w-full rounded-sm border border-slate-700 bg-slate-900 px-3 py-2 text-slate-100"
                    data-testid="skirmish-join-name"
                />
            </label>
            <div class="mt-6"><TeamPicker v-model="team" :champions="champions" :size="3" /></div>
            <p v-if="errors.team" class="mt-3 text-rose-300" role="alert">{{ errors.team }}</p>
            <button
                type="button"
                class="mt-6 min-h-11 rounded-sm border border-cyan-400 bg-cyan-400/15 px-6 py-2 font-semibold uppercase tracking-wide text-cyan-100 disabled:opacity-50"
                :disabled="team.length !== 3"
                data-testid="skirmish-join-go"
                @click="join"
            >
                Join
            </button>
        </div>

        <div v-else-if="skirmish.status === 'lobby'" class="mx-auto max-w-2xl px-4 py-16 text-center" data-testid="skirmish-lobby">
            <h1 class="text-3xl font-bold uppercase tracking-wide">Waiting for your friend</h1>
            <p class="mt-3 text-slate-300">Send them this link. The skirmish begins as soon as they pick their three.</p>
            <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                <code class="max-w-full truncate rounded-sm bg-slate-900 px-3 py-2 text-sm text-cyan-200" data-testid="skirmish-invite">{{
                    skirmish.invite
                }}</code>
                <button type="button" class="min-h-10 rounded-sm border border-slate-600 px-3 text-slate-200" @click="copyInvite">
                    {{ copied ? 'Copied' : 'Copy' }}
                </button>
            </div>
        </div>

        <div v-else-if="m" class="mx-auto grid max-w-6xl gap-4 px-3 py-4 lg:grid-cols-[1fr_20rem]">
            <section class="min-w-0">
                <div class="mb-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                    <span
                        >Round <b class="text-lg text-cyan-200" data-testid="skirmish-round">{{ m.round }}</b> / {{ skirmish.round_limit }}</span
                    >
                    <span
                        v-if="m.round >= skirmish.overload_from"
                        class="rounded bg-rose-900 px-2 py-0.5 text-xs uppercase tracking-wide text-rose-100"
                        >Overload: more than {{ skirmish.overload_radius }} from the core hurts</span
                    >
                    <span class="font-semibold" :class="myTurn ? 'text-cyan-200' : 'text-slate-300'" data-testid="skirmish-status" role="status">{{
                        status
                    }}</span>
                </div>
                <div class="rounded-sm border border-slate-800 bg-slate-950 p-1">
                    <SkirmishBoard
                        :skirmish="skirmish"
                        :pieces="pieces"
                        :selected="selected"
                        :reach="reach"
                        :targets="targets"
                        :last-move="lastMove"
                        @tile="onTile"
                    />
                </div>
                <div v-if="myTurn" class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <button
                        v-if="chosen && opts"
                        type="button"
                        class="min-h-10 rounded-sm border px-3 disabled:opacity-50"
                        :class="aiming ? 'border-amber-400 bg-amber-400/15 text-amber-100' : 'border-slate-600 text-slate-100'"
                        :disabled="busy || opts.ability === null"
                        :title="chosen.ability.text"
                        data-testid="skirmish-ability"
                        @click="useAbility"
                    >
                        {{ chosen.ability.name
                        }}{{ chosen.cd > 0 ? ` (rests ${chosen.cd})` : chosen.ability.target === 'self' ? '' : aiming ? ': pick a target' : '' }}
                    </button>
                    <button
                        type="button"
                        class="min-h-10 rounded-sm border border-slate-600 px-3 text-slate-100"
                        :disabled="busy"
                        data-testid="skirmish-end"
                        @click="endTurn"
                    >
                        End turn (E)
                    </button>
                    <span class="text-slate-400">Cyan tiles: walk there. Red rings: {{ aiming ? 'aim the ability' : 'attack' }}.</span>
                </div>
                <p v-if="errors.action" class="mt-2 text-rose-300" role="alert" data-testid="skirmish-error">{{ errors.action }}</p>
            </section>

            <aside class="flex min-w-0 flex-col gap-3 text-sm">
                <section v-if="result" class="rounded-sm border border-cyan-600 bg-cyan-950/40 p-3" data-testid="skirmish-result">
                    <h2 class="text-lg font-bold">{{ result }}</h2>
                    <Link :href="route('skirmish.index')" class="text-cyan-300 underline underline-offset-4">Another skirmish</Link>
                </section>
                <section
                    v-for="seat in [1, 2]"
                    :key="seat"
                    class="rounded-sm border bg-slate-900/60 p-3"
                    :class="m.active === seat && !m.finished ? 'border-sky-500' : 'border-slate-800'"
                >
                    <h2 class="flex items-center gap-2 font-semibold">
                        <span class="inline-block size-3 rounded-full" :style="{ background: seatColour(seat) }" aria-hidden="true" />
                        {{ name(seat) }}<span v-if="seat === skirmish.you" class="text-slate-400">(you)</span>
                    </h2>
                    <ul class="mt-2 space-y-2">
                        <li
                            v-for="p in pieces.filter((x) => x.seat === seat)"
                            :key="p.i"
                            :class="p.hex === null ? 'opacity-50' : ''"
                            :data-testid="`skirmish-piece-${p.i}`"
                        >
                            <div class="flex justify-between gap-2">
                                <span class="font-medium" :class="selected === p.i ? 'text-yellow-200' : ''">{{ p.name }}</span>
                                <span>{{ p.hex === null ? 'fallen' : `${p.hp} / ${p.max}` }}</span>
                            </div>
                            <p class="text-xs text-slate-400">
                                {{ p.ability.name }}: {{ p.cd > 0 ? `rests ${p.cd} more turn${p.cd === 1 ? '' : 's'}` : 'ready' }}
                                <template v-if="p.used_last && p.hex !== null"> · acted last turn</template>
                                <template v-if="p.rooted"> · held by roots</template>
                            </p>
                        </li>
                    </ul>
                </section>
                <section class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                    <h2 class="font-semibold">What happened</h2>
                    <ol class="mt-1 max-h-60 space-y-0.5 overflow-y-auto text-slate-300" data-testid="skirmish-log">
                        <li v-for="(l, i) in log" :key="i">
                            <span class="text-slate-400">R{{ l.round }}</span> {{ line(l) }}
                        </li>
                    </ol>
                </section>
                <details class="rounded-sm border border-slate-800 p-3 text-slate-300">
                    <summary class="cursor-pointer text-slate-200">Rules</summary>
                    <p class="mt-1">
                        On your turn use one Champion, not the one you used last turn (unless it is your last). It may walk up to its Speed (Forest
                        costs 2, walls and Mountains stop it), then attack an enemy in range and in sight, or use its ability, which then rests. A
                        Champion that ends its turn on the Reactor Core heals {{ skirmish.core_heal }}. From round {{ skirmish.overload_from }},
                        Champions more than {{ skirmish.overload_radius }} tiles from the core take 1 damage at the start of their side's turn. After
                        round {{ skirmish.round_limit }}, more Champions standing wins, then more Health.
                    </p>
                </details>
            </aside>
        </div>
    </SiteLayout>
</template>
