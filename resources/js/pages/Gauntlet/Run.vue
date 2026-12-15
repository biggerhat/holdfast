<script setup lang="ts">
import QuitButton from '@/components/game/QuitButton.vue';
import TableBar from '@/components/gauntlet/TableBar.vue';
import TraitStrip from '@/components/gauntlet/TraitStrip.vue';
import BenchStrip from '@/components/gauntlet/BenchStrip.vue';
import ItemTray from '@/components/gauntlet/ItemTray.vue';
import EventDialog from '@/components/gauntlet/EventDialog.vue';
import FightStage from '@/components/gauntlet/FightStage.vue';
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import RunHud from '@/components/gauntlet/RunHud.vue';
import RunOver from '@/components/gauntlet/RunOver.vue';
import RunSidebar from '@/components/gauntlet/RunSidebar.vue';
import RelicDialog from '@/components/gauntlet/RelicDialog.vue';
import ShopDialog from '@/components/gauntlet/ShopDialog.vue';
import ScoutDialog from '@/components/gauntlet/ScoutDialog.vue';
import UnitStatsDialog from '@/components/gauntlet/UnitStatsDialog.vue';
import UnitDialog from '@/components/gauntlet/UnitDialog.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useGameSync } from '@/composables/useGameSync';
import { useReplay } from '@/composables/useReplay';
import { starText } from '@/lib/gauntlet';
import { play, soundOn } from '@/lib/sound';
import { parseKey } from '@/lib/hex';
import type { UnitState } from '@/lib/replay';
import type { Fight, Held, PickInfo, RunState, Spot, TableInfo, TraitInfo, UnitInfo } from '@/types/gauntlet';
import { Head, router, usePage } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    uuid: string;
    /** when the round's clock runs out, for a paced run */
    deadline: string | null;
    /** how the boards you fought with did when other runs met them */
    run: RunState;
    units: Record<string, UnitInfo>;
    traitInfo: Record<string, TraitInfo>;
    picks: { commanders: PickInfo[]; coaches: PickInfo[]; sponsors: PickInfo[] };
    cells: { key: string; q: number; r: number; terrain: string }[];
    lastFight?: Fight | null;
    /** at a Gauntlet table: the table's own state and the version to refresh by (a solo run has neither) */
    table?: TableInfo | null;
    version?: number;
    /** a fight another run had against one of your boards, when asked for */
}>();

const page = usePage();
// at a table other people change the game under us: Reverb says when, and the page fetches its own view
if (props.table) useGameSync(props.uuid, () => props.version ?? 0, ['run', 'table', 'deadline', 'version']);
const error = computed(() => (page.props.errors as Record<string, string> | undefined)?.action ?? null);
const themes = computed(() => Object.fromEntries(Object.values(props.units).map((u) => [u.id, u.theme])));
const name = (id: string) => props.units[id]?.name ?? id;
const over = computed(() => props.run.status !== 'shop');
/** at a table: you are ready, and your shop waits for the others (take it back to change it) */
const waiting = computed(() => props.run.phase === 'waiting');
const frozen = computed(() => over.value || waiting.value);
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
    const before = { level: props.run.level, stars: starCount(), relics: props.run.relics.length };
    router.post(props.table ? route('gauntlet.tables.actions', props.uuid) : route('gauntlet.runs.actions', props.uuid), action, {
        preserveScroll: true,
        preserveState: true,
        only: [...(options.only ?? ['run']), ...(props.table ? ['table', 'deadline', 'version'] : [])],
        onSuccess: () => {
            soundAfter(String((action as { type?: string }).type ?? ''), before);
            options.after?.();
        },
        // Inertia 3 skips onFinish for a cancelled visit, so both clear the flag
        onFinish: () => (busy.value = false),
        onCancel: () => (busy.value = false),
    });
}

// --- sound --------------------------------------------------------------------------------------------------------
/** Stars held, all told: a buy that raises it more than by one copy merged. */
function starCount(): number {
    return [...props.run.bench, ...Object.values(props.run.board)].reduce((n, h) => n + (h && h.star > 1 ? h.star : 0), 0);
}
function soundAfter(type: string, before: { level: number; stars: number; relics: number }) {
    if (starCount() > before.stars && (type === 'buy' || type === 'move' || type === 'event')) play('merge');
    else if (props.run.level > before.level) play('level');
    else if (props.run.relics.length > before.relics) play('relic');
    else if (type === 'buy') play('buy');
    else if (type === 'sell' || type === 'sell_item') play('sell');
    else if (type === 'reroll') play('reroll');
    else if (type === 'move' || type === 'equip') play('place');
    else if (type === 'fight') play('fight');
}

// --- picking things up and putting them down -------------------------------------------------------------------
const selected = ref<Spot | null>(null);
/** A stashed item picked up, waiting for the unit that will wear it. */
const selectedItem = ref<number | null>(null);
const ownTiles = computed(() => props.cells.filter((c) => c.r >= 1).map((c) => c.key));
const heldAt = (s: Spot): Held | null => (s.zone === 'bench' ? props.run.bench[s.ref] : (props.run.board[s.ref] ?? null));
const selectedUnit = computed(() => (selected.value ? heldAt(selected.value) : null));
const sellValue = computed(() => (selectedUnit.value ? props.units[selectedUnit.value.unit].tier * 3 ** (selectedUnit.value.star - 1) : 0));
const clear = () => {
    selected.value = null;
    selectedItem.value = null;
};

/** If an item is picked up, the unit at this spot wears it. True when that was what the click was for. */
function wear(to: Spot): boolean {
    if (selectedItem.value === null) return false;
    if (heldAt(to)) send({ type: 'equip', item: selectedItem.value, to }, { after: clear });
    return true;
}

function onBench(i: number) {
    if (frozen.value || dragged()) return;
    const here: Spot = { zone: 'bench', ref: i };
    if (wear(here)) return;
    if (!selected.value) {
        if (props.run.bench[i]) selected.value = here;
        return;
    }
    const from = selected.value;
    if (from.zone === 'bench' && from.ref === i) return clear();
    send({ type: 'move', from, to: here }, { after: clear });
}

function onHex(key: string) {
    if (frozen.value || dragged() || !ownTiles.value.includes(key)) return;
    if (wear({ zone: 'board', ref: key })) return;
    if (selected.value) {
        const from = selected.value;
        if (from.zone === 'board' && from.ref === key) return clear();
        return send({ type: 'move', from, to: { zone: 'board', ref: key } }, { after: clear });
    }
    if (props.run.board[key]) selected.value = { zone: 'board', ref: key };
}

/** Double-click a bench unit to put it on the first free tile of yours (not while another move is on its way). */
function quickPlace(i: number) {
    if (frozen.value || busy.value || !props.run.bench[i]) return;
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
    if (e.pointerType === 'touch' || e.button !== 0 || over.value) return;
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
/** The tiles that take a click: all of yours once a unit is picked up, else the ones that hold a unit. */
const highlight = computed(() => {
    return new Set(selected.value ? ownTiles.value : Object.keys(props.run.board));
});
const picked = computed(() => (selected.value?.zone === 'board' ? selected.value.ref : null));
const placed = computed(() => Object.keys(props.run.board).length);

// --- fights, played on the board you deployed on --------------------------------------------------------------------
/**
 * What the board shows instead of the plan: a real fight (paid out when it has been watched), a test fight, or the last fight again.
 * The server plays a fight and holds its result (`fight`); health, gold and the table only change when the replay has ended and
 * the screen asks for them (`collect`), so nothing is given away before the winner shows.
 */
const stage = ref<'off' | 'real' | 'again'>('off');
const paid = ref(false);
const shopOpen = ref(false);
/** a wide screen: the traits get a column of their own and the shop docks at the bottom instead of opening as a dialog */
const wide = useMediaQuery('(min-width: 1024px)');
/**
 * On a wide screen the board is sized to the screen's height, so the board, the bench and the action bar are all in view
 * at once (the docked shop takes its share when it is open); a phone scrolls, and the board fills the width.
 */
const boardWidth = computed(() =>
    wide.value ? `min(48rem, max(17rem, calc((100vh - ${shopOpen.value ? 600 : 440}px) * 0.89)), 100%)` : 'min(48rem, 100%)',
);
const statsOpen = ref(false);
/** the rival whose last board is being looked at */
const scouting = ref<number | null>(null);
const itemNames = computed(() => Object.fromEntries(Object.values(props.run.itemInfo).map((i) => [i.id, i.name])));
const fightSetup = computed(() => props.lastFight?.setup ?? []);
const fightEvents = computed(() => props.lastFight?.events ?? []);
const replay = useReplay(fightSetup, fightEvents);
// the fight's hits and falls, as the replay plays them (not while scrubbing or skipping)
watch(
    () => replay.tick.value,
    (now, before) => {
        if (!replay.playing.value || now <= before || now - before > 5) return;
        for (const e of fightEvents.value) {
            if (e.t <= before) continue;
            if (e.t > now) break;
            if (e.type === 'death') play('death');
            else if (e.type === 'damage' && (e.amount ?? 0) > 0) play(e.crit ? 'crit' : 'hit');
        }
    },
);
/** The replay has ended (and, for a real fight, been paid out): only now does the screen say who won. */
const revealed = computed(() => stage.value !== 'off' && !!props.lastFight && replay.finished.value && (stage.value !== 'real' || paid.value));
const fighting = computed(() => stage.value !== 'off' || props.run.phase === 'fighting');
watch(revealed, (now) => {
    if (now && stage.value === 'real' && props.lastFight)
        play(props.lastFight.winner === 'a' ? 'win' : props.lastFight.winner === 'b' ? 'lose' : 'draw');
});
const startReal = () => {
    stage.value = 'real';
    paid.value = false;
    shopOpen.value = false;
    clear();
};
const ready = () =>
    !props.run.offer &&
    !props.run.event &&
    !fighting.value &&
    !surplus.value &&
    (props.table
        ? // at a table the fight starts when everyone is ready: the refresh that follows says so (the watch below)
          send({ type: 'ready' }, { after: () => (shopOpen.value = false) })
        : send({ type: 'fight' }, { only: ['run', 'lastFight'], after: startReal }));
// a table's round has been fought for everyone: fetch my fight and play it
watch(
    () => props.run.phase,
    (phase) => {
        if (props.table && phase === 'fighting' && stage.value === 'off') router.reload({ only: ['lastFight'], onSuccess: startReal });
    },
);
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
    if (e.key === 'Escape') {
        // the docked shop closes first, as a dialog would; then whatever is picked up is let go
        if (shopOpen.value && wide.value) return void (shopOpen.value = false);
        return clear();
    }
    const k = e.key.toLowerCase();
    if (k === 't' && !shopOpen.value && !e.ctrlKey && !e.metaKey) return void (statsOpen.value = true);
    if (k === 'm' && !e.ctrlKey && !e.metaKey) return void (soundOn.value = !soundOn.value);
    if (frozen.value || fighting.value) return;
    if (k === 'b') shopOpen.value = !shopOpen.value;
    // a fight cannot be taken back, so it takes Shift as well
    else if (k === 'f' && e.shiftKey) ready();
    else if (k === 's' && selected.value) send({ type: 'sell', from: selected.value }, { after: clear });
    else if (!shopOpen.value) return;
    else if (k === 'r' && props.run.gold >= props.run.rules.rerollCost) send({ type: 'reroll' });
    else if (k === 'k') send({ type: 'lock_shop' });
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
        <h1 class="sr-only">Your Gauntlet run</h1>
        <div
            class="mx-auto max-w-[90rem] space-y-3 px-3 py-3 sm:px-4"
            :class="[
                busy ? 'cursor-wait' : '',
                drag ? 'select-none' : '',
                !over && stage === 'off' && !fighting ? (shopOpen && wide ? 'pb-80' : 'pb-28') : 'pb-6',
            ]"
            :aria-busy="busy"
            @pointerdown="onPointerDown"
        >
            <RunHud :run="run" :deadline="table ? null : deadline" :over="over" />
            <div v-if="!over" class="flex justify-end">
                <QuitButton
                    :uuid="uuid"
                    :what="
                        table
                            ? 'You are out of this table and finish where it stands; the others play on. Your units go back to the shared pool.'
                            : 'Your run ends here, as a loss.'
                    "
                    class="self-end"
                />
            </div>
            <TableBar v-if="table" :table="table" :deadline="deadline" :phase="run.phase" @unready="send({ type: 'unready' })" />
            <RunOver
                v-if="over"
                :run="run"
                :uuid="uuid"
                :units="units"
                :team="team"
                :table="!!table"
                :rematch="table?.rematch"
                @watch-again="watchAgain"
                @stats="statsOpen = true"
            />

            <section v-if="showGuide" class="rounded-lg border border-fuchsia-400/50 bg-fuchsia-400/10 p-3 text-sm" data-testid="guide">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-bold text-fuchsia-200">Your first round</h2>
                    <button
                        type="button"
                        class="min-h-8 px-2 text-xs uppercase text-slate-300 underline hover:text-white"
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

            <div class="grid gap-4 lg:grid-cols-[12rem_minmax(0,1fr)_17rem] xl:grid-cols-[14rem_minmax(0,1fr)_19rem]">
                <!-- wide screens: the trait tracker in its own column beside the board -->
                <aside v-if="wide" class="space-y-1" aria-label="Traits on your board">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Traits</h2>
                    <TraitStrip :run="run" :trait-info="traitInfo" vertical />
                    <ItemTray
                        v-if="stage === 'off' && !fighting"
                        class="pt-3"
                        :run="run"
                        :selected-item="selectedItem"
                        :unit="selectedUnit"
                        :unit-name="selectedUnit ? name(selectedUnit.unit) : null"
                        :disabled="frozen || busy"
                        @pick="(i) => ((selectedItem = selectedItem === i ? null : i), (selected = null))"
                        @sell="(i) => send({ type: 'sell_item', item: i }, { after: clear })"
                        @unequip="(slot) => selected && send({ type: 'unequip', from: selected, itemSlot: slot })"
                    />
                </aside>
                <section class="min-w-0 space-y-3">
                    <p
                        v-if="run.boss && !over"
                        class="rounded-sm border border-fuchsia-400/60 bg-fuchsia-400/10 px-3 py-2 text-sm text-fuchsia-100"
                        data-testid="boss-banner"
                    >
                        <strong>{{ run.opponent }}.</strong> {{ run.boss.text }} Beat it for a relic.
                        <span v-if="run.boss.flavor" class="mt-1 block italic text-fuchsia-200/90">{{ run.boss.flavor }}</span>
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
                        class="mx-auto aspect-[8/9] w-full rounded-lg border border-slate-800 bg-slate-950"
                        :style="{ maxWidth: boardWidth }"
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
                    <TraitStrip v-if="!wide" :run="run" :trait-info="traitInfo" />
                    <p v-if="stage === 'off' && !fighting" class="text-sm text-slate-300" data-testid="placement">
                        <span class="hud-num font-bold" :class="placed < run.boardSize ? 'text-amber-200' : 'text-slate-100'"
                            >{{ placed }}/{{ run.boardSize }}</span
                        >
                        units placed<span class="text-slate-400"> · your side is the lower, cyan half</span>.
                        <span v-if="surplus" class="text-amber-200" data-testid="surplus"
                            >{{ surplus }} over the limit: bench {{ surplus === 1 ? 'one' : surplus }} to fight.</span
                        >
                        <span v-if="run.round <= 2" class="text-slate-400"
                            >Drag a unit, or pick it up and then choose a tile or bench slot. Drop one on the shop or the bar below to sell it.</span
                        >
                    </p>
                    <p
                        v-if="error"
                        class="rounded-sm border border-rose-500/50 bg-rose-500/10 px-3 py-2 text-rose-200"
                        role="alert"
                        data-testid="error"
                    >
                        {{ error }}
                    </p>

                    <BenchStrip
                        v-if="stage === 'off' && !fighting"
                        :run="run"
                        :units="units"
                        :selected="selected"
                        @bench="onBench"
                        @quick="quickPlace"
                    />

                    <ItemTray
                        v-if="!wide && stage === 'off' && !fighting"
                        :run="run"
                        :selected-item="selectedItem"
                        :unit="selectedUnit"
                        :unit-name="selectedUnit ? name(selectedUnit.unit) : null"
                        :disabled="frozen || busy"
                        @pick="(i) => ((selectedItem = selectedItem === i ? null : i), (selected = null))"
                        @sell="(i) => send({ type: 'sell_item', item: i }, { after: clear })"
                        @unequip="(slot) => selected && send({ type: 'unequip', from: selected, itemSlot: slot })"
                    />
                    <p v-if="readyWarnings.length && !over && stage === 'off'" class="text-sm text-amber-200" data-testid="ready-warnings">
                        Before you fight: {{ readyWarnings.join('; ') }}.
                    </p>
                </section>

                <RunSidebar
                    :selected-unit="selectedUnit"
                    :run="run"
                    :units="units"
                    :trait-info="traitInfo"
                    :picks="picks"
                    :team="team"
                    :over="over"
                    :hidden-result="fighting && !revealed"
                    @scout="scouting = $event"
                />
            </div>
        </div>

        <RelicDialog
            v-if="run.offer && !over && stage === 'off' && !fighting"
            :offer="run.offer"
            :skip-gold="run.skipGold"
            :augment="run.offerAugment"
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

        <ScoutDialog
            v-if="scouting !== null && run.scout[scouting]"
            :name="run.standings.find((s) => s.id === scouting)?.name ?? ''"
            :seen="run.scout[scouting]"
            :round="run.round"
            :cells="cells"
            :units="units"
            :trait-info="traitInfo"
            :themes="themes"
            :item-names="itemNames"
            @close="scouting = null"
        />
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
            v-if="shopOpen && !wide && !over && !run.offer && !run.event && stage === 'off' && !fighting"
            :run="run"
            :units="units"
            :trait-info="traitInfo"
            :over="frozen"
            @close="shopOpen = false"
            @inspect="(unit) => (inspecting = unit)"
            @buy="(slot) => send({ type: 'buy', slot })"
            @reroll="send({ type: 'reroll' })"
            @lock="send({ type: 'lock_shop' })"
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

        <!-- the things you reach for stay at the bottom of the screen, on every screen; on a wide one the shop docks above them.
             The bar (and the docked shop) is where a dragged unit is dropped to sell it. -->
        <div
            v-if="!over && stage === 'off' && !fighting"
            class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-700 bg-slate-950/95 backdrop-blur"
            :class="drag ? 'ring-2 ring-inset ring-amber-300/70' : ''"
            data-testid="action-bar"
            data-sell-zone
        >
            <div class="mx-auto max-w-[90rem] px-3 py-2 sm:px-4">
                <ShopDialog
                    v-if="shopOpen && wide && !run.offer && !run.event"
                    docked
                    :run="run"
                    :units="units"
                    :trait-info="traitInfo"
                    :over="frozen"
                    class="mb-2"
                    @close="shopOpen = false"
                    @inspect="(unit) => (inspecting = unit)"
                    @buy="(slot) => send({ type: 'buy', slot })"
                    @reroll="send({ type: 'reroll' })"
                    @lock="send({ type: 'lock_shop' })"
                    @xp="send({ type: 'buy_xp' })"
                />
                <p v-if="drag" class="mb-1 text-center text-xs font-bold uppercase tracking-wider text-amber-200">Drop here to sell</p>
                <p v-else-if="selectedUnit" class="mb-1 flex items-center justify-between gap-2 text-xs text-slate-200" data-testid="selected-line">
                    <span class="min-w-0 truncate"
                        ><strong>{{ name(selectedUnit.unit) }}</strong> <span class="text-amber-300">{{ starText(selectedUnit.star) }}</span> ·
                        {{ units[selectedUnit.unit].stats.hp }} hp · {{ units[selectedUnit.unit].stats.attack }} atk</span
                    >
                    <span class="hidden text-slate-400 lg:inline">S sells · Esc lets go</span>
                </p>
                <div class="flex items-center gap-2">
                    <span class="hud-num text-lg text-amber-300" aria-label="Gold">{{ run.gold }}g</span>
                    <button
                        type="button"
                        class="rounded-sm border px-3 py-2 text-xs font-bold uppercase disabled:opacity-40 sm:text-sm"
                        :class="
                            shopOpen && wide ? 'border-amber-300 bg-amber-300 text-slate-950' : 'border-amber-300 text-amber-200 hover:bg-slate-800'
                        "
                        :disabled="busy || waiting || !!run.offer || !!run.event"
                        :aria-pressed="wide ? shopOpen : undefined"
                        data-testid="open-shop"
                        @click="shopOpen = !shopOpen"
                    >
                        Shop<span class="hidden sm:inline"> · B</span>
                    </button>
                    <button
                        type="button"
                        class="rounded-sm border border-slate-600 px-3 py-2 text-xs font-bold uppercase text-slate-200 hover:bg-slate-800 sm:text-sm"
                        data-testid="open-stats"
                        @click="statsOpen = true"
                    >
                        Stats
                    </button>
                    <button
                        type="button"
                        class="rounded-sm border border-slate-600 px-2.5 py-2 text-slate-200 hover:bg-slate-800"
                        :aria-pressed="soundOn"
                        :title="soundOn ? 'Sound on (M)' : 'Sound off (M)'"
                        data-testid="sound"
                        @click="soundOn = !soundOn"
                    >
                        <span class="sr-only">Sound</span>
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor" stroke="none" />
                            <template v-if="soundOn">
                                <path d="M16 9a4 4 0 0 1 0 6" />
                                <path d="M18.5 6.5a8 8 0 0 1 0 11" />
                            </template>
                            <path v-else d="M16 9l5 6M21 9l-5 6" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        class="rounded-sm border border-slate-600 px-3 py-2 text-xs font-bold uppercase text-slate-200 hover:bg-slate-800 disabled:opacity-40 sm:text-sm"
                        :disabled="!selectedUnit || busy"
                        data-testid="sell"
                        @click="selected && send({ type: 'sell', from: selected }, { after: clear })"
                    >
                        Sell{{ selectedUnit ? ` · ${sellValue}g` : '' }}
                    </button>
                    <button
                        v-if="run.history.length"
                        type="button"
                        class="hidden text-sm text-slate-300 underline hover:text-cyan-300 sm:inline"
                        @click="watchAgain"
                    >
                        Watch last fight
                    </button>
                    <span class="ml-auto hidden text-xs text-slate-400 xl:inline">{{ table ? 'Shift+F readies' : 'Shift+F fights' }}</span>
                    <button
                        type="button"
                        class="ml-auto rounded-sm bg-fuchsia-400 px-6 py-2 text-sm font-bold uppercase tracking-wide text-slate-950 hover:bg-fuchsia-300 disabled:opacity-40 xl:ml-0"
                        :disabled="busy || (!waiting && (!!run.offer || !!run.event || surplus > 0))"
                        :title="surplus ? `Bench ${surplus} unit${surplus === 1 ? '' : 's'} first` : undefined"
                        data-testid="ready"
                        @click="waiting ? send({ type: 'unready' }) : ready()"
                    >
                        {{ waiting ? 'Take back' : surplus > 0 ? `Bench ${surplus}` : table ? 'Ready' : 'Fight' }}
                    </button>
                </div>
            </div>
        </div>
    </SiteLayout>
</template>
