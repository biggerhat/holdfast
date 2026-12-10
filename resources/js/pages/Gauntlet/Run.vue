<script setup lang="ts">
import FightDialog from '@/components/gauntlet/FightDialog.vue';
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useReplay } from '@/composables/useReplay';
import { buffText, TIER_BORDER, TIER_TEXT } from '@/lib/gauntlet';
import { distance, edgeKey } from '@/lib/hex';
import type { BattleEvent, SetupUnit, UnitState } from '@/lib/replay';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface Held {
    unit: string;
    star: number;
}
type Spot = { zone: 'bench'; ref: number } | { zone: 'board'; ref: string };
interface UnitInfo {
    id: string;
    name: string;
    tier: number;
    theme: string;
    traits: string[];
    stats: { hp: number; attack: number; range: number; attack_interval: number; move_interval: number };
    mana: { max: number; start: number; per_attack: number } | null;
    ability: { name: string; text: string } | null;
}
interface RunState {
    status: 'shop' | 'won' | 'lost';
    round: number;
    maxRounds: number;
    hp: number;
    maxHp: number;
    gold: number;
    level: number;
    xp: number;
    xpToNext: number | null;
    streak: number;
    shop: (string | null)[];
    costs: (number | null)[];
    scouted: { unit: string; star: number }[] | null;
    picks: { commander: string; coach: string; sponsor: string } | null;
    commanderPercent: number;
    commanderRank: number;
    bench: (Held | null)[];
    board: Record<string, Held>;
    boardSize: number;
    walls: string[];
    wallsAllowed: number;
    opponent: string | null;
    history: { round: number; winner: 'a' | 'b' | 'draw'; damage: number }[];
    traits: { id: string; count: number; reached: number; next: number | null }[];
    rules: {
        rehearsals: number;
        rehearsalsLeft: number;
        freeRerolls: number;
        rerollCost: number;
        xpCost: number;
        xpBought: number;
        interest: number;
        maxInterest: number;
        income: number;
        winBonus: number;
        benchSize: number;
    };
}
interface PickInfo {
    id: string;
    name: string;
    text: string;
}
interface Fight {
    round: number;
    opponent: string;
    winner: 'a' | 'b' | 'draw';
    damage?: number;
    hp?: number;
    /** a test fight: nothing was at stake */
    rehearsal?: boolean;
    walls: string[];
    setup: SetupUnit[];
    events: BattleEvent[];
}

const props = defineProps<{
    uuid: string;
    /** when the round's clock runs out, for a paced run */
    deadline: string | null;
    /** how the boards you fought with did when other runs met them */
    ghostRecord: { round: number; fights: number; wins: number }[];
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, { id: string; name: string; kind: string; tiers: { count: number; buffs: Record<string, number> }[] }>;
    picks: { commanders: PickInfo[]; coaches: PickInfo[]; sponsors: PickInfo[] };
    cells: { key: string; q: number; r: number; terrain: string }[];
    lastFight?: Fight | null;
}>();

const page = usePage();
const error = computed(() => (page.props.errors as Record<string, string> | undefined)?.action ?? null);
const themes = computed(() => Object.fromEntries(Object.values(props.units).map((u) => [u.id, u.theme])));
const name = (id: string) => props.units[id]?.name ?? id;
/** A unit's theme is its Commander's id; players see the Commander's name. */
const commanderName = (theme: string) => props.picks.commanders.find((c) => c.id === theme)?.name ?? theme;
const over = computed(() => props.run.status !== 'shop');
const team = computed(() => {
    const p = props.run.picks;
    if (!p) return [];
    const find = (list: PickInfo[], id: string) => list.find((x) => x.id === id);
    return [
        { title: 'Commander', pick: find(props.picks.commanders, p.commander) },
        { title: 'Coach', pick: find(props.picks.coaches, p.coach) },
        { title: 'Sponsor', pick: find(props.picks.sponsors, p.sponsor) },
    ].filter((t) => t.pick);
});

// --- sending actions -----------------------------------------------------------------------------------------
const busy = ref(false);
type Payload = NonNullable<Parameters<typeof router.post>[1]>;
function send(action: Payload, options: { only?: string[]; after?: () => void } = {}) {
    if (busy.value) return;
    busy.value = true;
    router.post(route('gauntlet.runs.actions', props.uuid), action, {
        preserveScroll: true,
        preserveState: true,
        only: options.only ?? ['run'],
        onSuccess: () => options.after?.(),
        onFinish: () => (busy.value = false),
    });
}

// --- picking things up and putting them down -------------------------------------------------------------------
const selected = ref<Spot | null>(null);
const wallMode = ref(false);
const wallFirst = ref<string | null>(null);
const ownTiles = computed(() => props.cells.filter((c) => c.r >= 1).map((c) => c.key));
const heldAt = (s: Spot): Held | null => (s.zone === 'bench' ? props.run.bench[s.ref] : (props.run.board[s.ref] ?? null));
const selectedUnit = computed(() => (selected.value ? heldAt(selected.value) : null));
const sellValue = computed(() => (selectedUnit.value ? props.units[selectedUnit.value.unit].tier * 3 ** (selectedUnit.value.star - 1) : 0));
const clear = () => {
    selected.value = null;
    wallFirst.value = null;
};

function onBench(i: number) {
    if (over.value) return;
    const here: Spot = { zone: 'bench', ref: i };
    if (!selected.value) {
        if (props.run.bench[i]) selected.value = here;
        return;
    }
    const from = selected.value;
    if (from.zone === 'bench' && from.ref === i) return clear();
    send({ type: 'move', from, to: here }, { after: clear });
}

function onHex(key: string) {
    if (over.value || !ownTiles.value.includes(key)) return;
    if (wallMode.value) return onWallTile(key);
    if (selected.value) {
        const from = selected.value;
        if (from.zone === 'board' && from.ref === key) return clear();
        return send({ type: 'move', from, to: { zone: 'board', ref: key } }, { after: clear });
    }
    if (props.run.board[key]) selected.value = { zone: 'board', ref: key };
}

function onWallTile(key: string) {
    const first = wallFirst.value;
    if (first === null || first === key || distance(first, key) !== 1) {
        wallFirst.value = first === key ? null : key;
        return;
    }
    const edge = edgeKey(first, key);
    const standing = props.run.walls.includes(edge);
    send({ type: standing ? 'remove_wall' : 'place_wall', edge }, { after: () => (wallFirst.value = null) });
}

const toggleWalls = () => {
    wallMode.value = !wallMode.value;
    clear();
};

// --- what the board shows ----------------------------------------------------------------------------------------
const boardUnits = computed<UnitState[]>(() =>
    Object.entries(props.run.board).map(([hex, held], i) => {
        const hp = Math.round(props.units[held.unit].stats.hp * [1, 1.8, 3.2][held.star - 1]);
        return { id: i + 1, side: 'a', unit: held.unit, star: held.star, hex, hp, maxHp: hp, ward: 0, mana: 0, maxMana: 0, alive: true };
    }),
);
const highlight = computed(() => new Set(wallMode.value || selected.value ? ownTiles.value : Object.keys(props.run.board)));
const picked = computed(() => (wallMode.value ? wallFirst.value : selected.value?.zone === 'board' ? selected.value.ref : null));
const placed = computed(() => Object.keys(props.run.board).length);

// --- watching a fight --------------------------------------------------------------------------------------------
const watching = ref(false);
const fightSetup = computed(() => props.lastFight?.setup ?? []);
const fightEvents = computed(() => props.lastFight?.events ?? []);
const replay = useReplay(fightSetup, fightEvents);
const showFight = () => {
    watching.value = true;
};
const testFight = () => send({ type: 'rehearse' }, { only: ['run', 'lastFight'], after: () => ((watching.value = true), clear()) });
const ready = () => send({ type: 'ready' }, { only: ['run', 'lastFight'], after: () => ((watching.value = true), clear()) });
const watchAgain = () => router.reload({ only: ['lastFight'], onSuccess: showFight });
const verdict = computed(() => {
    const f = props.lastFight;
    if (!f) return '';
    if (f.rehearsal) return f.winner === 'a' ? 'Would win' : f.winner === 'b' ? 'Would lose' : 'Would draw';
    if (f.winner === 'a') return 'Won';
    return f.winner === 'b' ? `Lost: ${f.damage} damage` : 'Drawn';
});
const resultColour = (w: string) => (w === 'a' ? 'bg-emerald-400' : w === 'b' ? 'bg-rose-400' : 'bg-slate-400');
const hpPct = computed(() => Math.max(0, (100 * props.run.hp) / props.run.maxHp));
const xpPct = computed(() => (props.run.xpToNext ? (100 * props.run.xp) / props.run.xpToNext : 100));
const starText = (n: number) => '★'.repeat(n);

// --- helping the player read the shop --------------------------------------------------------------------------
const heldUnits = computed<Held[]>(() => [...props.run.bench.filter((h): h is Held => h !== null), ...Object.values(props.run.board)]);
/** Single copies (no stars yet) of a unit you hold: two of them means the next one merges. */
const singles = (unit: string) => heldUnits.value.filter((h) => h.unit === unit && h.star === 1).length;
const ownedAny = (unit: string) => heldUnits.value.some((h) => h.unit === unit);
const onBoard = computed(() => new Set(Object.values(props.run.board).map((h) => h.unit)));
/** "Hunter 2" when fielding this unit would reach a trait's next step. */
const traitHints = (unit: string): string[] => {
    if (onBoard.value.has(unit)) return [];
    return unitOf(unit).traits.flatMap((t) => {
        const have = props.run.traits.find((x) => x.id === t)?.count ?? 0;
        const reaches = props.traitInfo[t]?.tiers.some((tier) => tier.count === have + 1);
        return reaches ? [`${props.traitInfo[t].name} ${have + 1}`] : [];
    });
};
const unitOf = (id: string): UnitInfo => props.units[id];
/** What a trait gives now, and at its next step. */
const traitBonus = (id: string, reached: number, next: number | null) => {
    const tiers = props.traitInfo[id]?.tiers ?? [];
    return {
        now: reached > 0 ? buffText(tiers[reached - 1].buffs) : null,
        soon: next !== null ? `${next}: ${buffText(tiers.find((t) => t.count === next)?.buffs ?? {})}` : null,
    };
};

// --- saying what happened ---------------------------------------------------------------------------------------------
const notice = ref<string | null>(null);
let noticeTimer: ReturnType<typeof setTimeout> | undefined;
const tell = (text: string) => {
    notice.value = text;
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => (notice.value = null), 4000);
};
/** Units of two stars or more, counted: a rise means a merge just happened. */
const starred = computed(() => {
    const out: Record<string, number> = {};
    for (const h of heldUnits.value) if (h.star >= 2) out[`${h.unit}:${h.star}`] = (out[`${h.unit}:${h.star}`] ?? 0) + 1;
    return out;
});
watch(starred, (now, was) => {
    for (const [key, n] of Object.entries(now)) {
        if (n > (was[key] ?? 0)) {
            const [unit, star] = key.split(':');
            tell(`Merged: ${name(unit)} ${starText(Number(star))}`);
            return;
        }
    }
});
watch(
    () => props.run.round,
    (round, was) => {
        if (round > was && !over.value) tell(`Round ${round}: shop restocked`);
    },
);

// --- before you fight ------------------------------------------------------------------------------------------------
const empty = computed(() => props.run.boardSize - placed.value);
const cheapest = computed(() => Math.min(...props.run.shop.flatMap((id, slot) => (id ? [props.run.costs[slot] ?? unitOf(id).tier] : [])), Infinity));
const readyWarnings = computed(() => {
    const out: string[] = [];
    const waiting = props.run.bench.some((h) => h !== null);
    if (empty.value > 0 && (waiting || props.run.gold >= cheapest.value))
        out.push(`${empty.value} empty board ${empty.value === 1 ? 'slot' : 'slots'}`);
    if (props.run.gold >= 10) out.push(`${props.run.gold} gold unspent (interest +${props.run.rules.interest})`);
    return out;
});
const income = computed(() => props.run.rules.income + props.run.rules.interest);

// --- quick placing, keys and the first-round guide ----------------------------------------------------------
/** Double-click a bench unit to put it on the first free tile of yours. */
function quickPlace(i: number) {
    if (over.value || !props.run.bench[i]) return;
    const tile = ownTiles.value.find((k) => !props.run.board[k]);
    if (tile) send({ type: 'move', from: { zone: 'bench', ref: i }, to: { zone: 'board', ref: tile } }, { after: clear });
}
const watchingFight = computed(() => watching.value && !!props.lastFight);
function onKey(e: KeyboardEvent) {
    const el = e.target as HTMLElement | null;
    if (watchingFight.value || e.ctrlKey || e.metaKey || e.altKey || (el && ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName))) return;
    if (e.key === 'Escape') return clear();
    if (over.value) return;
    const k = e.key.toLowerCase();
    if (k === 'r' && props.run.gold >= props.run.rules.rerollCost) send({ type: 'reroll' });
    else if (k === 'l' && props.run.xpToNext && props.run.gold >= props.run.rules.xpCost) send({ type: 'buy_xp' });
    else if (k === 'f') ready();
    else if (k === 's' && selected.value) send({ type: 'sell', from: selected.value }, { after: clear });
    else if (/^[1-5]$/.test(k) && props.run.shop[Number(k) - 1] && props.run.gold >= (props.run.costs[Number(k) - 1] ?? 0))
        send({ type: 'buy', slot: Number(k) - 1 });
}
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    clearTimeout(noticeTimer);
});

const GUIDE_KEY = 'gauntlet.guide.hidden';
// storage can be blocked (private windows, embedded frames): the guide then just shows every time
const read = () => {
    try {
        return window.localStorage.getItem(GUIDE_KEY) === '1';
    } catch {
        return false;
    }
};
const guideHidden = ref(typeof window === 'undefined' ? true : read());
const hideGuide = () => {
    guideHidden.value = true;
    try {
        window.localStorage.setItem(GUIDE_KEY, '1');
    } catch {
        /* nothing to keep it in */
    }
};
const showGuide = computed(() => !guideHidden.value && !over.value && props.run.round === 1 && props.run.history.length === 0);

/** The team this run started with, to play again. */
const again = () => props.run.picks && router.post(route('gauntlet.runs.start'), { ...props.run.picks });
const finalBoard = computed(() => Object.values(props.run.board));
</script>

<template>
    <Head title="Gauntlet run" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl space-y-4 px-3 py-4 pb-28 sm:px-4 lg:pb-4" :class="busy ? 'cursor-wait' : ''" :aria-busy="busy">
            <!-- the state of the run -->
            <section class="grid gap-3 rounded-lg border border-slate-700 bg-slate-900/60 p-3 sm:grid-cols-4" aria-label="Run" data-testid="hud">
                <div>
                    <div class="text-xs uppercase tracking-wide text-slate-400">Round</div>
                    <div class="hud-num text-2xl" data-testid="round">
                        {{ run.round }}<span class="text-sm text-slate-400"> / {{ run.maxRounds }}</span>
                    </div>
                    <div v-if="run.opponent && !over" class="text-xs text-slate-400">Facing: {{ run.opponent }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wide text-slate-400">Health</div>
                    <div class="hud-num text-2xl" data-testid="hp">
                        {{ run.hp }}<span class="text-sm text-slate-400"> / {{ run.maxHp }}</span>
                    </div>
                    <div class="mt-1 h-1.5 bg-slate-800"><div class="h-full bg-emerald-400" :style="{ width: `${hpPct}%` }" /></div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wide text-slate-400">Gold</div>
                    <div class="hud-num text-2xl text-amber-300" data-testid="gold">{{ run.gold }}</div>
                    <div class="text-xs text-slate-400" data-testid="income">
                        Next round: +{{ income }}
                        <span class="text-slate-500"
                            >({{ run.rules.income }} + {{ run.rules.interest }} interest, up to {{ run.rules.maxInterest }}; +{{
                                run.rules.winBonus
                            }}
                            for a win)</span
                        >
                    </div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wide text-slate-400">Level</div>
                    <div class="hud-num text-2xl" data-testid="level">
                        {{ run.level }}<span class="text-sm text-slate-400"> · {{ run.boardSize }} units</span>
                    </div>
                    <div v-if="run.xpToNext" class="mt-1 h-1.5 bg-slate-800"><div class="h-full bg-cyan-400" :style="{ width: `${xpPct}%` }" /></div>
                    <div v-if="run.xpToNext" class="text-xs text-slate-400">{{ run.xp }} / {{ run.xpToNext }} experience</div>
                </div>
            </section>
            <p v-if="deadline && !over" class="text-sm text-amber-300" data-testid="deadline">
                Paced run: a computer player plays this round for you at {{ new Date(deadline).toLocaleString() }} if you have not.
            </p>
            <div v-if="run.history.length" class="flex flex-wrap items-center gap-1" aria-label="Results so far">
                <span
                    v-for="h in run.history"
                    :key="h.round"
                    class="flex h-4 w-4 items-center justify-center rounded-sm text-[10px] font-bold text-slate-950"
                    :class="resultColour(h.winner)"
                    role="img"
                    :aria-label="`Round ${h.round}: ${h.winner === 'a' ? 'won' : h.winner === 'b' ? `lost, ${h.damage} damage` : 'drawn'}`"
                    :title="`Round ${h.round}: ${h.winner === 'a' ? 'won' : h.winner === 'b' ? `lost, ${h.damage} damage` : 'drawn'}`"
                    >{{ h.winner === 'a' ? 'W' : h.winner === 'b' ? 'L' : 'D' }}</span
                >
                <span v-if="run.streak > 1" class="ml-2 text-xs text-emerald-300">{{ run.streak }} wins in a row</span>
                <span v-else-if="run.streak < -1" class="ml-2 text-xs text-rose-300">{{ -run.streak }} losses in a row</span>
            </div>

            <div
                v-if="over"
                class="rounded-lg border p-4"
                :class="run.status === 'won' ? 'border-emerald-400/60 bg-emerald-400/10' : 'border-rose-400/60 bg-rose-400/10'"
                data-testid="run-over"
            >
                <h2 class="text-2xl font-bold">{{ run.status === 'won' ? 'The Gauntlet is yours' : 'Your run is over' }}</h2>
                <p class="mt-1 text-slate-200">
                    {{
                        run.status === 'won'
                            ? `You lasted all ${run.maxRounds} rounds with ${run.hp} health left.`
                            : `You fell in round ${run.round}.`
                    }}
                </p>
                <p v-if="team.length" class="mt-2 text-sm text-slate-300" data-testid="over-team">
                    Your team: {{ team.map((t) => t.pick?.name).join(' · ') }}
                </p>
                <ul v-if="finalBoard.length" class="mt-2 flex flex-wrap gap-2" aria-label="Your last board">
                    <li
                        v-for="(h, i) in finalBoard"
                        :key="i"
                        class="flex items-center gap-1 rounded-sm border bg-slate-900/70 px-2 py-0.5 text-xs"
                        :class="TIER_BORDER[units[h.unit].tier]"
                    >
                        <UnitIcon :id="h.unit" :size="16" :class="TIER_TEXT[units[h.unit].tier]" />{{ name(h.unit) }}
                        <span class="text-amber-300">{{ starText(h.star) }}</span>
                    </li>
                </ul>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('gauntlet.index')"
                        class="rounded-sm bg-fuchsia-400 px-4 py-1.5 font-bold uppercase text-slate-950 hover:bg-fuchsia-300"
                        data-testid="new-run"
                    >
                        New run
                    </Link>
                    <button
                        v-if="run.picks"
                        type="button"
                        class="rounded-sm border border-slate-600 px-4 py-1.5 text-sm uppercase hover:bg-slate-800"
                        data-testid="same-team"
                        @click="again"
                    >
                        Same team again
                    </button>
                    <button
                        v-if="run.history.length"
                        type="button"
                        class="rounded-sm border border-slate-600 px-4 py-1.5 text-sm uppercase hover:bg-slate-800"
                        @click="watchAgain"
                    >
                        Watch the last fight
                    </button>
                    <Link :href="route('gauntlet.leaderboard')" class="text-sm text-slate-300 underline hover:text-fuchsia-300">Best runs</Link>
                </div>
            </div>

            <section v-if="showGuide" class="rounded-lg border border-fuchsia-400/50 bg-fuchsia-400/10 p-3 text-sm" data-testid="guide">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-bold text-fuchsia-200">Your first round</h2>
                    <button
                        type="button"
                        class="text-xs uppercase text-slate-300 underline hover:text-white"
                        data-testid="hide-guide"
                        @click="hideGuide"
                    >
                        Got it
                    </button>
                </div>
                <ol class="mt-1 list-decimal space-y-0.5 pl-5 text-slate-200">
                    <li><strong>Buy</strong> units from the shop (the number is their cost in gold).</li>
                    <li><strong>Place</strong> them: click a bench unit, then a lit tile on your side (double-click to place it at once).</li>
                    <li>
                        Press <strong>Fight</strong>. The fight plays itself; lose and you lose health. Three copies of a unit merge into a stronger
                        one.
                    </li>
                </ol>
            </section>
            <p
                v-if="notice"
                class="rounded-sm border border-amber-300/60 bg-amber-300/10 px-3 py-2 text-sm text-amber-100"
                role="status"
                aria-live="polite"
                data-testid="notice"
            >
                {{ notice }}
            </p>

            <div class="grid gap-4 lg:grid-cols-[1fr_17rem]">
                <section class="space-y-3">
                    <div class="mx-auto aspect-[4/3] max-h-[32rem] w-full rounded-lg border border-slate-800 bg-slate-950" data-testid="arena">
                        <ReplayBoard
                            :cells="cells"
                            :walls="run.walls"
                            :units="boardUnits"
                            :floaters="[]"
                            :strikes="[]"
                            :themes="themes"
                            :glide-ms="200"
                            :highlight="over ? new Set() : highlight"
                            :selected="picked"
                            :bars="false"
                            @hex="onHex"
                        />
                    </div>
                    <p class="flex flex-wrap items-center gap-x-4 text-xs text-slate-400" aria-hidden="true">
                        <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-cyan-400/60" />Your side (lower half)</span>
                        <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-rose-400/60" />Their side (upper half)</span>
                    </p>
                    <p class="text-sm text-slate-400">
                        {{ placed }} of {{ run.boardSize }} units placed.
                        <template v-if="wallMode"
                            >Wall mode: pick two neighbouring tiles of yours to put a wall on the edge between them (again to take it down).</template
                        >
                        <template v-else>Pick a unit up, then a tile or a bench slot to put it down.</template>
                    </p>
                    <p
                        v-if="error"
                        class="rounded-sm border border-rose-500/50 bg-rose-500/10 px-3 py-2 text-rose-200"
                        role="alert"
                        data-testid="error"
                    >
                        {{ error }}
                    </p>

                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Bench</h2>
                        <div class="mt-1 grid grid-cols-5 gap-1.5 sm:grid-cols-9" data-testid="bench">
                            <button
                                v-for="(held, i) in run.bench"
                                :key="i"
                                type="button"
                                class="flex h-16 flex-col items-center justify-center rounded-sm border px-1 text-center text-[11px] leading-tight"
                                :class="[
                                    selected?.zone === 'bench' && selected.ref === i
                                        ? 'border-white bg-slate-800'
                                        : held
                                          ? `${TIER_BORDER[units[held.unit].tier]} bg-slate-900 hover:bg-slate-800`
                                          : 'border-dashed border-slate-700 text-slate-500',
                                ]"
                                :aria-label="held ? `${name(held.unit)}, ${held.star} star, bench slot ${i + 1}` : `Empty bench slot ${i + 1}`"
                                :data-bench="i"
                                @click="onBench(i)"
                                @dblclick="quickPlace(i)"
                            >
                                <template v-if="held">
                                    <UnitIcon :id="held.unit" :size="20" :class="TIER_TEXT[units[held.unit].tier]" />
                                    <span class="text-slate-100">{{ name(held.unit) }}</span>
                                    <span class="text-amber-300">{{ starText(held.star) }}</span>
                                </template>
                            </button>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Shop</h2>
                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    class="rounded-sm border border-slate-600 px-3 py-1 text-xs uppercase hover:bg-slate-800 disabled:opacity-40"
                                    :disabled="over || run.gold < run.rules.rerollCost"
                                    data-testid="reroll"
                                    @click="send({ type: 'reroll' })"
                                >
                                    Reroll · {{ run.rules.rerollCost === 0 ? 'free' : run.rules.rerollCost }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-sm border border-slate-600 px-3 py-1 text-xs uppercase hover:bg-slate-800 disabled:opacity-40"
                                    :disabled="over || !run.xpToNext || run.gold < run.rules.xpCost"
                                    data-testid="buy-xp"
                                    @click="send({ type: 'buy_xp' })"
                                >
                                    Experience · {{ run.rules.xpCost }}
                                </button>
                            </div>
                        </div>
                        <div class="mt-1 grid grid-cols-2 gap-1.5 sm:grid-cols-5" data-testid="shop">
                            <template v-for="(id, slot) in run.shop" :key="slot">
                                <button
                                    v-if="id"
                                    type="button"
                                    class="relative rounded-sm border bg-slate-900 p-2 text-left hover:bg-slate-800 disabled:opacity-40"
                                    :class="[TIER_BORDER[units[id].tier], singles(id) === 2 ? 'ring-2 ring-amber-300' : '']"
                                    :disabled="over || run.gold < (run.costs[slot] ?? units[id].tier)"
                                    :aria-label="`Buy ${name(id)} for ${run.costs[slot] ?? units[id].tier} gold${singles(id) === 2 ? ', completes a merge' : ''}`"
                                    :data-shop="slot"
                                    :title="units[id].ability ? `${units[id].ability?.name}: ${units[id].ability?.text}` : ''"
                                    @click="send({ type: 'buy', slot })"
                                >
                                    <div class="flex items-center gap-2 text-sm">
                                        <UnitIcon :id="id" :size="28" class="shrink-0" :class="TIER_TEXT[units[id].tier]" />
                                        <span class="min-w-0 flex-1 font-bold text-slate-100">{{ name(id) }}</span><span
                                            class="hud-num text-amber-300"
                                            >{{ run.costs[slot] ?? units[id].tier }}</span
                                        >
                                    </div>
                                    <div class="mt-0.5 text-[11px] text-slate-300">
                                        {{ units[id].traits.map((t) => traitInfo[t]?.name ?? t).join(' · ') }}
                                    </div>
                                    <div class="mt-0.5 text-[11px] text-slate-400">
                                        {{ units[id].stats.hp }} hp · {{ units[id].stats.attack }} atk · range {{ units[id].stats.range }}
                                    </div>
                                    <div v-if="units[id].ability" class="mt-0.5 text-[11px] text-slate-400">
                                        <span class="text-slate-200">{{ units[id].ability?.name }}.</span> {{ units[id].ability?.text }}
                                    </div>
                                    <div v-if="singles(id) === 2" class="mt-1 text-[11px] font-bold text-amber-300" data-testid="merge-hint">
                                        Completes a merge!
                                    </div>
                                    <div v-else-if="ownedAny(id)" class="mt-1 text-[11px] text-amber-200" data-testid="owned-hint">
                                        You hold {{ singles(id) }} of 3
                                    </div>
                                    <div v-if="traitHints(id).length" class="mt-0.5 text-[11px] text-cyan-300" data-testid="trait-hint">
                                        Fielded: {{ traitHints(id).join(', ') }}
                                    </div>
                                </button>
                                <div v-else class="rounded-sm border border-dashed border-slate-800 p-2 text-center text-xs text-slate-500">Sold</div>
                            </template>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="rounded-sm bg-fuchsia-400 px-6 py-2 font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300 disabled:opacity-40"
                            :disabled="over || busy"
                            data-testid="ready"
                            @click="ready"
                        >
                            Fight
                        </button>
                        <button
                            type="button"
                            class="rounded-sm border border-slate-600 px-3 py-2 text-sm uppercase hover:bg-slate-800 disabled:opacity-40"
                            :disabled="!selectedUnit || over"
                            data-testid="sell"
                            @click="selected && send({ type: 'sell', from: selected }, { after: clear })"
                        >
                            Sell{{ selectedUnit ? ` · ${sellValue}` : '' }}
                        </button>
                        <button
                            v-if="run.rules.rehearsals > 0"
                            type="button"
                            class="rounded-sm border border-slate-600 px-3 py-2 text-sm uppercase hover:bg-slate-800 disabled:opacity-40"
                            :disabled="over || busy || run.rules.rehearsalsLeft === 0 || placed === 0"
                            data-testid="test-fight"
                            @click="testFight"
                        >
                            Test fight · {{ run.rules.rehearsalsLeft }} left
                        </button>
                        <button
                            type="button"
                            class="rounded-sm border px-3 py-2 text-sm uppercase hover:bg-slate-800 disabled:opacity-40"
                            :class="wallMode ? 'border-amber-300 text-amber-300' : 'border-slate-600'"
                            :disabled="over || run.wallsAllowed === 0"
                            :title="run.wallsAllowed === 0 ? 'Walls come in from round 3' : ''"
                            data-testid="walls"
                            @click="toggleWalls"
                        >
                            Walls {{ run.walls.length }}/{{ run.wallsAllowed }}
                        </button>
                        <button
                            v-if="run.history.length && !over"
                            type="button"
                            class="ml-auto text-sm text-slate-300 underline hover:text-cyan-300"
                            @click="watchAgain"
                        >
                            Watch last fight
                        </button>
                    </div>
                    <p v-if="readyWarnings.length && !over" class="text-sm text-amber-200" data-testid="ready-warnings">
                        Before you fight: {{ readyWarnings.join('; ') }}.
                    </p>
                    <p v-if="!over" class="hidden text-xs text-slate-400 lg:block">
                        Keys: 1-5 buy · R reroll · L level up · F fight · S sell · Esc let go · double-click a bench unit to place it.
                    </p>
                </section>

                <aside class="space-y-4" aria-label="Details">
                    <section v-if="selectedUnit" class="rounded-lg border border-slate-600 bg-slate-900/70 p-3 text-sm" data-testid="unit-card">
                        <h2 class="text-lg font-bold text-slate-100">
                            {{ name(selectedUnit.unit) }} <span class="text-amber-300">{{ starText(selectedUnit.star) }}</span>
                        </h2>
                        <p class="text-xs text-slate-400">
                            Tier {{ units[selectedUnit.unit].tier }} · {{ commanderName(units[selectedUnit.unit].theme) }}
                        </p>
                        <p class="mt-2 text-slate-300">
                            {{ units[selectedUnit.unit].stats.hp }} health, {{ units[selectedUnit.unit].stats.attack }} attack, range
                            {{ units[selectedUnit.unit].stats.range }}.
                            <span class="text-slate-400">(Stars multiply health and attack: ×1.8 and ×3.2.)</span>
                        </p>
                        <p v-if="units[selectedUnit.unit].ability" class="mt-2 text-slate-300">
                            <strong class="text-slate-100">{{ units[selectedUnit.unit].ability?.name }}</strong>:
                            {{ units[selectedUnit.unit].ability?.text }}
                        </p>
                    </section>
                    <section v-if="team.length" aria-label="Your team">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Your team</h2>
                        <ul class="mt-1 space-y-1 text-sm" data-testid="team">
                            <li v-for="t in team" :key="t.title" class="rounded-sm border border-slate-700 px-2 py-1">
                                <span class="text-xs uppercase text-slate-400">{{ t.title }}</span>
                                <span class="block font-bold text-slate-100">
                                    {{ t.pick?.name }}
                                    <span
                                        v-if="t.title === 'Commander' && run.commanderRank > 0"
                                        class="text-xs font-normal text-amber-300"
                                        data-testid="rank"
                                        >veteran {{ '★'.repeat(run.commanderRank) }} · buffs at {{ run.commanderPercent }}%</span
                                    >
                                </span>
                                <span class="block text-slate-400">{{ t.pick?.text }}</span>
                                <span v-if="t.title === 'Commander' && run.commanderRank < 2" class="block text-xs text-slate-400"
                                    >Buffs grow by half at round 10 and double at round 20.</span
                                >
                            </li>
                        </ul>
                    </section>
                    <section v-if="ghostRecord.length" aria-label="Your boards against others">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Your boards against other runs</h2>
                        <ul class="mt-1 space-y-0.5 text-sm text-slate-300" data-testid="ghost-record">
                            <li v-for="g in ghostRecord" :key="g.round">
                                Round {{ g.round }}: met {{ g.fights }} {{ g.fights === 1 ? 'time' : 'times' }}, won {{ g.wins }}
                            </li>
                        </ul>
                    </section>
                    <section v-if="run.scouted && !over" aria-label="The opponent">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Scouted: {{ run.opponent }}</h2>
                        <p class="mt-1 text-sm text-slate-300" data-testid="scouted">
                            {{ run.scouted.map((u) => `${name(u.unit)} ${starText(u.star)}`).join(', ') }}
                        </p>
                    </section>
                    <section>
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Traits on your board</h2>
                        <p v-if="!run.traits.length" class="mt-1 text-sm text-slate-400">Place units to see their traits.</p>
                        <ul class="mt-1 space-y-1" data-testid="traits">
                            <li
                                v-for="t in run.traits"
                                :key="t.id"
                                class="flex items-center justify-between gap-2 rounded-sm border px-2 py-1 text-sm"
                                :class="t.reached ? 'border-cyan-400/60 text-cyan-200' : 'border-slate-700 text-slate-400'"
                            >
                                <span class="min-w-0">
                                    <span class="block">{{ traitInfo[t.id]?.name ?? t.id }}</span>
                                    <span v-if="traitBonus(t.id, t.reached, t.next).now" class="block text-[11px] text-cyan-200">{{
                                        traitBonus(t.id, t.reached, t.next).now
                                    }}</span>
                                    <span v-if="traitBonus(t.id, t.reached, t.next).soon" class="block text-[11px] text-slate-400"
                                        >Next, at {{ traitBonus(t.id, t.reached, t.next).soon }}</span
                                    >
                                </span>
                                <span class="hud-num shrink-0 text-xs">{{ t.count }}{{ t.next ? ` / ${t.next}` : '' }}</span>
                            </li>
                        </ul>
                    </section>
                </aside>
            </div>
        </div>

        <!-- a fight, played back -->
        <FightDialog
            v-if="watching && lastFight"
            :fight="lastFight"
            :verdict="verdict"
            :cells="cells"
            :themes="themes"
            :replay="replay"
            @close="watching = false"
        />

        <!-- phones: the things you reach for stay at the bottom of the screen -->
        <div
            v-if="!over"
            class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-700 bg-slate-950/95 px-3 py-2 backdrop-blur lg:hidden"
            data-testid="mobile-bar"
        >
            <p v-if="selectedUnit" class="mb-1 flex items-center justify-between gap-2 text-xs text-slate-200">
                <span class="min-w-0 truncate"
                    ><strong>{{ name(selectedUnit.unit) }}</strong> <span class="text-amber-300">{{ starText(selectedUnit.star) }}</span> ·
                    {{ units[selectedUnit.unit].stats.hp }} hp · {{ units[selectedUnit.unit].stats.attack }} atk</span
                >
                <button
                    type="button"
                    class="shrink-0 rounded-sm border border-slate-600 px-2 py-0.5 uppercase"
                    @click="selected && send({ type: 'sell', from: selected }, { after: clear })"
                >
                    Sell · {{ sellValue }}
                </button>
            </p>
            <div class="flex items-center gap-2">
                <span class="hud-num text-lg text-amber-300" aria-label="Gold">{{ run.gold }}g</span>
                <button
                    type="button"
                    class="rounded-sm border border-slate-600 px-3 py-2 text-xs uppercase disabled:opacity-40"
                    :disabled="busy || run.gold < run.rules.rerollCost"
                    @click="send({ type: 'reroll' })"
                >
                    Reroll · {{ run.rules.rerollCost === 0 ? 'free' : run.rules.rerollCost }}
                </button>
                <button
                    v-if="run.xpToNext"
                    type="button"
                    class="rounded-sm border border-slate-600 px-3 py-2 text-xs uppercase disabled:opacity-40"
                    :disabled="busy || run.gold < run.rules.xpCost"
                    @click="send({ type: 'buy_xp' })"
                >
                    Level · {{ run.rules.xpCost }}
                </button>
                <button
                    type="button"
                    class="ml-auto rounded-sm bg-fuchsia-400 px-5 py-2 text-sm font-bold uppercase text-slate-950 disabled:opacity-40"
                    :disabled="busy"
                    @click="ready"
                >
                    Fight
                </button>
            </div>
        </div>
    </SiteLayout>
</template>
