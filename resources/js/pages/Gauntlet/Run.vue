<script setup lang="ts">
import BenchStrip from '@/components/gauntlet/BenchStrip.vue';
import EventDialog from '@/components/gauntlet/EventDialog.vue';
import GhostFightDialog from '@/components/gauntlet/GhostFightDialog.vue';
import FightStage from '@/components/gauntlet/FightStage.vue';
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import RunHud from '@/components/gauntlet/RunHud.vue';
import RunOver from '@/components/gauntlet/RunOver.vue';
import RunSidebar from '@/components/gauntlet/RunSidebar.vue';
import RelicDialog from '@/components/gauntlet/RelicDialog.vue';
import ShopDialog from '@/components/gauntlet/ShopDialog.vue';
import UnitStatsDialog from '@/components/gauntlet/UnitStatsDialog.vue';
import UnitDialog from '@/components/gauntlet/UnitDialog.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useReplay } from '@/composables/useReplay';
import { starText } from '@/lib/gauntlet';
import { distance, edgeKey, parseKey } from '@/lib/hex';
import type { BattleEvent, SetupUnit, UnitState } from '@/lib/replay';
import type { Fight, Held, PickInfo, RunState, Spot, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    uuid: string;
    /** when the round's clock runs out, for a paced run */
    deadline: string | null;
    /** how the boards you fought with did when other runs met them */
    ghostRecord: { round: number; fights: number; wins: number; watch: boolean }[];
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    picks: { commanders: PickInfo[]; coaches: PickInfo[]; sponsors: PickInfo[] };
    cells: { key: string; q: number; r: number; terrain: string }[];
    lastFight?: Fight | null;
    /** a fight another run had against one of your boards, when asked for */
    ghostFight?: { round: number; challenger: string; winner: 'a' | 'b' | 'draw'; walls: string[]; setup: SetupUnit[]; events: BattleEvent[] } | null;
}>();

const page = usePage();
const error = computed(() => (page.props.errors as Record<string, string> | undefined)?.action ?? null);
const themes = computed(() => Object.fromEntries(Object.values(props.units).map((u) => [u.id, u.theme])));
const name = (id: string) => props.units[id]?.name ?? id;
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

/** The unit whose whole card is open in a dialog. */
const inspecting = ref<string | null>(null);
/** A unit's theme is its Commander's id; players see the Commander's name. */
const commanderName = (theme: string) => props.picks.commanders.find((c) => c.id === theme)?.name ?? theme;
const traitNames = computed(() => Object.fromEntries(Object.entries(props.traitInfo).map(([id, t]) => [id, t.name])));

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
    if (over.value || dragged()) return;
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
    if (over.value || dragged() || !ownTiles.value.includes(key)) return;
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

/** Double-click a bench unit to put it on the first free tile of yours (not while another move is on its way). */
function quickPlace(i: number) {
    if (over.value || busy.value || !props.run.bench[i]) return;
    const tile = ownTiles.value.find((k) => !props.run.board[k]);
    if (tile && placed.value < props.run.boardRoom)
        send({ type: 'move', from: { zone: 'bench', ref: i }, to: { zone: 'board', ref: tile } }, { after: clear });
}

// --- dragging with a mouse: a bench unit or a placed unit onto a tile, a bench slot, or the shop to sell it ----------
const drag = ref<{ label: string; x: number; y: number } | null>(null);
let press: { x: number; y: number; from: Spot; moved: boolean } | null = null;
let justDragged = false;
/** True just after a drag ended, so the click the browser sends on release is not also taken as a pick. */
const dragged = () => justDragged;

function onPointerDown(e: PointerEvent) {
    if (e.pointerType === 'touch' || e.button !== 0 || over.value || wallMode.value) return;
    const target = e.target as Element;
    const bench = target.closest<HTMLElement>('[data-bench]');
    const hex = target.closest<SVGElement>('[data-hex]');
    let from: Spot | null = null;
    if (bench && props.run.bench[Number(bench.dataset.bench)]) from = { zone: 'bench', ref: Number(bench.dataset.bench) };
    else if (hex && target.closest('[data-testid="arena"]') && props.run.board[hex.dataset.hex ?? ''])
        from = { zone: 'board', ref: hex.dataset.hex ?? '' };
    if (from) press = { x: e.clientX, y: e.clientY, from, moved: false };
}
function onPointerMove(e: PointerEvent) {
    if (!press) return;
    if (!press.moved && Math.hypot(e.clientX - press.x, e.clientY - press.y) < 8) return;
    press.moved = true;
    const held = heldAt(press.from);
    drag.value = { label: held ? `${name(held.unit)} ${starText(held.star)}` : '', x: e.clientX, y: e.clientY };
}
function onPointerUp(e: PointerEvent) {
    const was = press;
    press = null;
    if (!was?.moved) return;
    drag.value = null;
    justDragged = true;
    setTimeout(() => (justDragged = false), 120);
    const at = document.elementFromPoint(e.clientX, e.clientY);
    const bench = at?.closest<HTMLElement>('[data-bench]');
    const hex = at?.closest<SVGElement>('[data-hex]');
    const same = (a: Spot, b: Spot) => a.zone === b.zone && a.ref === b.ref;
    if (bench) {
        const to: Spot = { zone: 'bench', ref: Number(bench.dataset.bench) };
        if (!same(was.from, to)) send({ type: 'move', from: was.from, to }, { after: clear });
    } else if (hex && at?.closest('[data-testid="arena"]')) {
        const to: Spot = { zone: 'board', ref: hex.dataset.hex ?? '' };
        if (ownTiles.value.includes(to.ref) && !same(was.from, to)) send({ type: 'move', from: was.from, to }, { after: clear });
    } else if (at?.closest('[data-sell-zone]')) {
        send({ type: 'sell', from: was.from }, { after: clear });
    }
}
onMounted(() => {
    window.addEventListener('pointermove', onPointerMove);
    window.addEventListener('pointerup', onPointerUp);
});

// --- what the board shows ----------------------------------------------------------------------------------------
const boardUnits = computed<UnitState[]>(() =>
    Object.entries(props.run.board).map(([hex, held]) => {
        const hp = Math.round(props.units[held.unit].stats.hp * [1, 1.8, 3.2][held.star - 1]);
        const { q, r } = parseKey(hex);

        return {
            // named by its tile, never by its place in the list: placing or moving one unit must not renumber the others
            // (a renumbered token is a different element and glides across the board)
            id: (q + 10) * 100 + (r + 10),
            side: 'a',
            unit: held.unit,
            star: held.star,
            hex,
            hp,
            maxHp: hp,
            ward: 0,
            energy: 0,
            maxEnergy: 0,
            alive: true,
            statuses: [],
        };
    }),
);
/** The tiles that take a click: in wall mode, once a tile is picked, only it and its neighbours. */
const highlight = computed(() => {
    if (wallMode.value) {
        const first = wallFirst.value;
        return new Set(first ? ownTiles.value.filter((k) => distance(first, k) <= 1) : ownTiles.value);
    }
    return new Set(selected.value ? ownTiles.value : Object.keys(props.run.board));
});
const picked = computed(() => (wallMode.value ? wallFirst.value : selected.value?.zone === 'board' ? selected.value.ref : null));
const placed = computed(() => Object.keys(props.run.board).length);

// --- fights, played on the board you deployed on --------------------------------------------------------------------
/**
 * What the board shows instead of the plan: a real fight (paid out when it has been watched), a test fight, or the last fight again.
 * The server plays a fight and holds its result (`fight`); health, gold and the table only change when the replay has ended and
 * the screen asks for them (`collect`), so nothing is given away before the winner shows.
 */
const stage = ref<'off' | 'real' | 'test' | 'again'>('off');
const paid = ref(false);
const shopOpen = ref(false);
const statsOpen = ref(false);
const watchingGhost = ref(false);
function watchGhost(round: number) {
    router.reload({ only: ['ghostFight'], data: { ghost_round: round }, onSuccess: () => (watchingGhost.value = true) });
}
const fightSetup = computed(() => props.lastFight?.setup ?? []);
const fightEvents = computed(() => props.lastFight?.events ?? []);
const replay = useReplay(fightSetup, fightEvents);
/** The replay has ended (and, for a real fight, been paid out): only now does the screen say who won. */
const revealed = computed(() => stage.value !== 'off' && !!props.lastFight && replay.finished.value && (stage.value !== 'real' || paid.value));
const fighting = computed(() => stage.value !== 'off' || props.run.phase === 'fighting');
const startReal = () => {
    stage.value = 'real';
    paid.value = false;
    shopOpen.value = false;
    clear();
};
const testFight = () =>
    !props.run.offer &&
    !props.run.event &&
    send({ type: 'rehearse' }, { only: ['run', 'lastFight'], after: () => ((stage.value = 'test'), (shopOpen.value = false), clear()) });
const ready = () =>
    !props.run.offer &&
    !props.run.event &&
    !fighting.value &&
    !surplus.value &&
    send({ type: 'fight' }, { only: ['run', 'lastFight'], after: startReal });
const watchAgain = () => router.reload({ only: ['lastFight'], onSuccess: () => ((stage.value = 'again'), (shopOpen.value = false)) });
/** Ask for the payout, once the replay has ended (a request already on its way finishes first). */
function collect() {
    if (busy.value) return void setTimeout(collect, 100);
    send({ type: 'collect' }, { only: ['run', 'lastFight'], after: () => (paid.value = true) });
}
watch(
    () => replay.finished.value,
    (done) => {
        if (done && stage.value === 'real' && !paid.value && props.run.phase === 'fighting' && props.lastFight) collect();
    },
);
/** Back to the board; after a real fight the shop opens for the next round. */
function leaveStage() {
    const was = stage.value;
    stage.value = 'off';
    if (was === 'real' && !over.value && !props.run.offer && !props.run.event) shopOpen.value = true;
}
// a reward is chosen before the shop opens
watch(
    () => props.run.offer,
    (now, was) => {
        if (was && !now && !over.value && !props.run.event) shopOpen.value = true;
    },
);
// and so is the camp's visitor
watch(
    () => props.run.event,
    (now, was) => {
        if (was && !now && !over.value) shopOpen.value = true;
    },
);
const verdict = computed(() => {
    const f = props.lastFight;
    if (!f) return '';
    if (f.rehearsal) return f.winner === 'a' ? 'Would win' : f.winner === 'b' ? 'Would lose' : 'Would draw';
    if (f.winner === 'a') return 'Won';
    return f.winner === 'b' ? `Lost: ${f.damage} damage` : 'Drawn';
});
onMounted(() => {
    if (props.run.phase === 'fighting') {
        // the page was left while a fight was waiting to be watched: bring it back
        router.reload({ only: ['lastFight'], onSuccess: () => ((stage.value = 'real'), (paid.value = false)) });
    } else if (!over.value && props.run.history.length === 0 && props.run.round === 1) {
        shopOpen.value = true;
    }
});

// --- saying what happened ---------------------------------------------------------------------------------------------
const heldUnits = computed<Held[]>(() => [...props.run.bench.filter((h): h is Held => h !== null), ...Object.values(props.run.board)]);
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
/** Units standing past the limit: allowed while you shop, but a fight needs them benched. */
const surplus = computed(() => Math.max(0, placed.value - props.run.boardSize));
const cheapest = computed(() =>
    Math.min(...props.run.shop.flatMap((id, slot) => (id ? [props.run.costs[slot] ?? props.units[id].tier] : [])), Infinity),
);
/** Only things worth a second look: saving gold on purpose is a plan, so it is mentioned only beside a board with room on it. */
const readyWarnings = computed(() => {
    if (empty.value <= 0) return [];
    const out: string[] = [];
    const waiting = props.run.bench.some((h) => h !== null);
    if (waiting || props.run.gold >= cheapest.value) out.push(`${empty.value} empty board ${empty.value === 1 ? 'slot' : 'slots'}`);
    if (out.length && props.run.gold >= 10) out.push(`${props.run.gold} gold unspent`);
    return out;
});

// --- keys and the first-round guide ----------------------------------------------------------------------------
function onKey(e: KeyboardEvent) {
    const el = e.target as HTMLElement | null;
    if (e.ctrlKey || e.metaKey || e.altKey || (el && ['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName))) return;
    if (stage.value !== 'off') {
        // Esc skips to the end of a fight, and leaves it once it has ended
        if (e.key === 'Escape') {
            if (revealed.value) leaveStage();
            else replay.skipToEnd();
        }
        return;
    }
    if (inspecting.value || statsOpen.value) return;
    if (e.key === 'Escape') return clear();
    const k = e.key.toLowerCase();
    if (k === 't' && !shopOpen.value && !e.ctrlKey && !e.metaKey) return void (statsOpen.value = true);
    if (over.value || fighting.value) return;
    if (k === 'b') shopOpen.value = !shopOpen.value;
    // a fight cannot be taken back, so it takes Shift as well
    else if (k === 'f' && e.shiftKey) ready();
    else if (k === 's' && selected.value) send({ type: 'sell', from: selected.value }, { after: clear });
    else if (!shopOpen.value) return;
    else if (k === 'r' && props.run.gold >= props.run.rules.rerollCost) send({ type: 'reroll' });
    else if (k === 'l' && props.run.xpToNext && props.run.gold >= props.run.rules.xpCost) send({ type: 'buy_xp' });
    else if (/^[1-5]$/.test(k) && props.run.shop[Number(k) - 1] && props.run.gold >= (props.run.costs[Number(k) - 1] ?? 0))
        send({ type: 'buy', slot: Number(k) - 1 });
}
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    window.removeEventListener('pointermove', onPointerMove);
    window.removeEventListener('pointerup', onPointerUp);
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
</script>

<template>
    <Head title="Gauntlet run" />
    <SiteLayout>
        <div
            class="mx-auto max-w-6xl space-y-4 px-3 py-4 pb-28 sm:px-4 lg:pb-4"
            :class="[busy ? 'cursor-wait' : '', drag ? 'select-none' : '']"
            :aria-busy="busy"
            @pointerdown="onPointerDown"
        >
            <RunHud :run="run" :deadline="deadline" :over="over" />
            <RunOver v-if="over" :run="run" :units="units" :team="team" @watch-again="watchAgain" @stats="statsOpen = true" />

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
                    <p
                        v-if="run.boss && !over"
                        class="rounded-sm border border-fuchsia-400/60 bg-fuchsia-400/10 px-3 py-2 text-sm text-fuchsia-100"
                        data-testid="boss-banner"
                    >
                        <strong>{{ run.opponent }}.</strong> {{ run.boss.text }} Beat it for a relic.
                    </p>
                    <p v-else-if="!over && run.round < run.maxRounds" class="text-xs text-slate-300" data-testid="boss-hint">
                        Next boss in round {{ Math.ceil(run.round / run.bossEvery) * run.bossEvery }}.
                    </p>
                    <FightStage
                        v-if="stage !== 'off' && lastFight"
                        :fight="lastFight"
                        :verdict="verdict"
                        :revealed="revealed"
                        :cells="cells"
                        :themes="themes"
                        :replay="replay"
                        @continue="leaveStage"
                        @stats="statsOpen = true"
                    />
                    <p v-else-if="fighting" class="text-sm text-slate-300" data-testid="fight-loading">Setting up the fight…</p>
                    <div
                        v-if="stage === 'off' && !fighting"
                        class="mx-auto aspect-[4/3] max-h-[32rem] w-full rounded-lg border border-slate-800 bg-slate-950"
                        data-testid="arena"
                    >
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
                    <p v-if="stage === 'off' && !fighting" class="flex flex-wrap items-center gap-x-4 text-xs text-slate-400" aria-hidden="true">
                        <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-cyan-400/60" />Your side (lower half)</span>
                        <span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-rose-400/60" />Their side (upper half)</span>
                    </p>
                    <p v-if="stage === 'off' && !fighting" class="text-sm text-slate-400">
                        {{ placed }} of {{ run.boardSize }} units placed.
                        <span v-if="surplus" class="text-amber-200" data-testid="surplus"
                            >{{ surplus }} over the limit: bench {{ surplus === 1 ? 'one' : surplus }} to fight.</span
                        >
                        <template v-if="wallMode"
                            >Wall mode: pick one of your tiles, then a lit neighbour, to put a wall on the edge between them (again to take it
                            down).</template
                        >
                        <template v-else>Drag a unit, or pick it up and then choose a tile or bench slot. Drop one on the shop to sell it.</template>
                    </p>
                    <p
                        v-if="error"
                        class="rounded-sm border border-rose-500/50 bg-rose-500/10 px-3 py-2 text-rose-200"
                        role="alert"
                        data-testid="error"
                    >
                        {{ error }}
                    </p>

                    <div v-if="stage === 'off' && !fighting" data-sell-zone>
                        <BenchStrip :run="run" :units="units" :selected="selected" @bench="onBench" @quick="quickPlace" />
                    </div>

                    <div v-if="stage === 'off' && !fighting" class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="rounded-sm border border-amber-300 px-4 py-2 text-sm font-bold uppercase text-amber-200 hover:bg-slate-800 disabled:opacity-40"
                            :disabled="over || !!run.offer || !!run.event"
                            data-testid="open-shop"
                            @click="shopOpen = true"
                        >
                            Shop · {{ run.gold }}g
                        </button>
                        <button
                            type="button"
                            class="rounded-sm border border-slate-600 px-3 py-2 text-sm uppercase hover:bg-slate-800"
                            data-testid="open-stats"
                            @click="statsOpen = true"
                        >
                            Stats
                        </button>
                        <button
                            type="button"
                            class="rounded-sm bg-fuchsia-400 px-6 py-2 font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300 disabled:opacity-40"
                            :disabled="over || busy || !!run.offer || !!run.event || fighting || surplus > 0"
                            :title="surplus ? `Bench ${surplus} unit${surplus === 1 ? '' : 's'} first` : undefined"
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
                    <p v-if="readyWarnings.length && !over && stage === 'off'" class="text-sm text-amber-200" data-testid="ready-warnings">
                        Before you fight: {{ readyWarnings.join('; ') }}.
                    </p>
                    <p v-if="!over" class="hidden text-xs text-slate-400 lg:block">
                        Keys: B shop · 1-5 buy · R reroll · L level up · Shift+F fight · S sell · Esc let go · double-click a bench unit to place it.
                    </p>
                </section>

                <RunSidebar
                    :selected-unit="selectedUnit"
                    :run="run"
                    :units="units"
                    :trait-info="traitInfo"
                    :picks="picks"
                    :team="team"
                    :ghost-record="ghostRecord"
                    @watch-ghost="watchGhost"
                    :over="over"
                    :hidden-result="fighting && !revealed"
                />
            </div>
        </div>

        <RelicDialog
            v-if="run.offer && !over && stage === 'off' && !fighting"
            :offer="run.offer"
            :skip-gold="run.skipGold"
            :busy="busy"
            @take="(index) => send({ type: 'relic', index })"
            @skip="send({ type: 'skip_relic' })"
        />

        <EventDialog
            v-if="run.event && !run.offer && !over && stage === 'off' && !fighting"
            :event="run.event"
            :busy="busy"
            @choose="(index) => send({ type: 'event', index })"
        />
        <GhostFightDialog v-if="watchingGhost && ghostFight" :fight="ghostFight" :cells="cells" :themes="themes" @close="watchingGhost = false" />

        <UnitStatsDialog v-if="statsOpen" :stats="run.unitStats" :units="units" @close="statsOpen = false" />

        <UnitDialog
            v-if="inspecting && units[inspecting]"
            :unit="units[inspecting]"
            :trait-names="traitNames"
            :badge="`Tier ${units[inspecting].tier}`"
            :commander="commanderName(units[inspecting].theme)"
            @close="inspecting = null"
        />

        <ShopDialog
            v-if="shopOpen && !over && !run.offer && !run.event && stage === 'off' && !fighting"
            :run="run"
            :units="units"
            :trait-info="traitInfo"
            :over="over"
            @close="shopOpen = false"
            @inspect="(unit) => (inspecting = unit)"
            @buy="(slot) => send({ type: 'buy', slot })"
            @reroll="send({ type: 'reroll' })"
            @xp="send({ type: 'buy_xp' })"
        />

        <div
            v-if="drag"
            class="pointer-events-none fixed z-40 rounded-sm border border-white bg-slate-900/90 px-2 py-1 text-xs text-slate-100"
            :style="{ left: `${drag.x + 12}px`, top: `${drag.y + 12}px` }"
            aria-hidden="true"
        >
            {{ drag.label }}
        </div>

        <!-- phones: the things you reach for stay at the bottom of the screen -->
        <div
            v-if="!over && stage === 'off' && !fighting"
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
                    class="rounded-sm border border-amber-300 px-3 py-2 text-xs font-bold uppercase text-amber-200 disabled:opacity-40"
                    :disabled="busy || fighting || !!run.offer || !!run.event"
                    @click="shopOpen = true"
                >
                    Shop
                </button>
                <button
                    type="button"
                    class="rounded-sm border border-slate-600 px-3 py-2 text-xs font-bold uppercase text-slate-200"
                    data-testid="mobile-stats"
                    @click="statsOpen = true"
                >
                    Stats
                </button>
                <button
                    type="button"
                    class="ml-auto rounded-sm bg-fuchsia-400 px-5 py-2 text-sm font-bold uppercase text-slate-950 disabled:opacity-40"
                    :disabled="busy || fighting || !!run.offer || !!run.event || surplus > 0"
                    @click="ready"
                >
                    {{ surplus > 0 ? `Bench ${surplus}` : 'Fight' }}
                </button>
            </div>
        </div>
    </SiteLayout>
</template>
