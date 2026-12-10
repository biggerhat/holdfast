<script setup lang="ts">
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useReplay } from '@/composables/useReplay';
import { distance, edgeKey } from '@/lib/hex';
import type { BattleEvent, SetupUnit, UnitState } from '@/lib/replay';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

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
const watch = () => {
    watching.value = true;
};
const testFight = () => send({ type: 'rehearse' }, { only: ['run', 'lastFight'], after: () => ((watching.value = true), clear()) });
const ready = () => send({ type: 'ready' }, { only: ['run', 'lastFight'], after: () => ((watching.value = true), clear()) });
const watchAgain = () => router.reload({ only: ['lastFight'], onSuccess: watch });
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
</script>

<template>
    <Head title="Gauntlet run" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl space-y-4 px-3 py-4 sm:px-4">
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
                    <div class="text-xs text-slate-400">interest +{{ run.rules.interest }} (up to {{ run.rules.maxInterest }})</div>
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
                    class="h-2.5 w-2.5 rounded-sm"
                    :class="resultColour(h.winner)"
                    :title="`Round ${h.round}: ${h.winner === 'a' ? 'won' : h.winner === 'b' ? `lost, ${h.damage} damage` : 'drawn'}`"
                />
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
                <div class="mt-3 flex gap-2">
                    <button
                        type="button"
                        class="rounded-sm bg-cyan-400 px-4 py-1.5 font-bold uppercase text-slate-950 hover:bg-cyan-300"
                        @click="router.post(route('gauntlet.runs.start'))"
                    >
                        New run
                    </button>
                    <button
                        v-if="run.history.length"
                        type="button"
                        class="rounded-sm border border-slate-600 px-4 py-1.5 text-sm uppercase hover:bg-slate-800"
                        @click="watchAgain"
                    >
                        Watch the last fight
                    </button>
                </div>
            </div>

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
                                          ? 'border-slate-600 bg-slate-900 hover:bg-slate-800'
                                          : 'border-dashed border-slate-700 text-slate-600',
                                ]"
                                :aria-label="held ? `${name(held.unit)}, ${held.star} star, bench slot ${i + 1}` : `Empty bench slot ${i + 1}`"
                                :data-bench="i"
                                @click="onBench(i)"
                            >
                                <template v-if="held">
                                    <UnitIcon :id="held.unit" :size="20" class="text-cyan-300" />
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
                                    class="rounded-sm border border-slate-600 bg-slate-900 p-2 text-left hover:bg-slate-800 disabled:opacity-40"
                                    :disabled="over || run.gold < (run.costs[slot] ?? units[id].tier)"
                                    :aria-label="`Buy ${name(id)} for ${run.costs[slot] ?? units[id].tier} gold`"
                                    :data-shop="slot"
                                    @click="send({ type: 'buy', slot })"
                                >
                                    <div class="flex items-center gap-2 text-sm">
                                        <UnitIcon :id="id" :size="28" class="shrink-0 text-cyan-300" />
                                        <span class="min-w-0 flex-1 font-bold text-slate-100">{{ name(id) }}</span><span
                                            class="hud-num text-amber-300"
                                            >{{ run.costs[slot] ?? units[id].tier }}</span
                                        >
                                    </div>
                                    <div class="mt-0.5 text-[11px] text-slate-400">
                                        {{ units[id].traits.map((t) => traitInfo[t]?.name ?? t).join(' · ') }}
                                    </div>
                                    <div class="mt-0.5 text-[11px] text-slate-500">
                                        {{ units[id].stats.hp }} hp · {{ units[id].stats.attack }} atk · range {{ units[id].stats.range }}
                                    </div>
                                </button>
                                <div v-else class="rounded-sm border border-dashed border-slate-800 p-2 text-center text-xs text-slate-600">Sold</div>
                            </template>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="rounded-sm bg-cyan-400 px-6 py-2 font-bold uppercase tracking-wide text-slate-950 hover:bg-cyan-300 disabled:opacity-40"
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
                            class="ml-auto text-sm text-slate-400 underline hover:text-cyan-300"
                            @click="watchAgain"
                        >
                            Watch last fight
                        </button>
                    </div>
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
                            <span class="text-slate-500">(Stars multiply health and attack: ×1.8 and ×3.2.)</span>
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
                                <span class="text-xs uppercase text-slate-500">{{ t.title }}</span>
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
                                <span v-if="t.title === 'Commander' && run.commanderRank < 2" class="block text-xs text-slate-500"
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
                        <p v-if="!run.traits.length" class="mt-1 text-sm text-slate-500">Place units to see their traits.</p>
                        <ul class="mt-1 space-y-1" data-testid="traits">
                            <li
                                v-for="t in run.traits"
                                :key="t.id"
                                class="flex items-center justify-between rounded-sm border px-2 py-1 text-sm"
                                :class="t.reached ? 'border-cyan-400/60 text-cyan-200' : 'border-slate-700 text-slate-400'"
                            >
                                <span>{{ traitInfo[t.id]?.name ?? t.id }}</span>
                                <span class="hud-num text-xs">{{ t.count }}{{ t.next ? ` / ${t.next}` : '' }}</span>
                            </li>
                        </ul>
                    </section>
                </aside>
            </div>
        </div>

        <!-- a fight, played back -->
        <div
            v-if="watching && lastFight"
            class="fixed inset-0 z-30 flex items-center justify-center bg-black/70 p-3"
            role="dialog"
            aria-modal="true"
            aria-label="Fight"
            data-testid="fight"
        >
            <div class="w-full max-w-3xl space-y-3 rounded-lg border border-slate-600 bg-slate-950 p-4">
                <div class="flex items-baseline justify-between">
                    <h2 class="text-xl font-bold">
                        {{ lastFight.rehearsal ? 'Test fight, round' : 'Round' }} {{ lastFight.round }}: {{ lastFight.opponent }}
                    </h2>
                    <span
                        class="font-bold"
                        :class="lastFight.winner === 'a' ? 'text-emerald-300' : lastFight.winner === 'b' ? 'text-rose-300' : 'text-slate-300'"
                        data-testid="fight-result"
                        >{{ verdict }}</span
                    >
                </div>
                <div class="aspect-[4/3] max-h-[26rem] w-full rounded-lg border border-slate-800">
                    <ReplayBoard
                        :cells="cells"
                        :walls="lastFight.walls"
                        :units="replay.units.value"
                        :floaters="replay.fx.value.floaters"
                        :strikes="replay.fx.value.strikes"
                        :themes="themes"
                        :glide-ms="replay.glideMs.value"
                    />
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        class="w-20 rounded-sm border border-slate-600 px-3 py-1 text-sm uppercase hover:bg-slate-800"
                        @click="replay.toggle()"
                    >
                        {{ replay.playing.value ? 'Pause' : replay.finished.value ? 'Replay' : 'Play' }}
                    </button>
                    <input
                        type="range"
                        min="0"
                        :max="replay.end.value"
                        step="1"
                        :value="Math.floor(replay.clock.value)"
                        class="min-w-32 flex-1"
                        aria-label="Time in the fight"
                        @input="replay.scrubTo(Number(($event.target as HTMLInputElement).value))"
                    />
                    <div class="flex gap-1" role="group" aria-label="Speed">
                        <button
                            v-for="s in [1, 2, 4]"
                            :key="s"
                            type="button"
                            class="rounded-sm border px-2 py-1 text-xs hover:bg-slate-800"
                            :class="replay.speed.value === s ? 'border-cyan-400 text-cyan-300' : 'border-slate-600 text-slate-300'"
                            @click="replay.speed.value = s"
                        >
                            {{ s }}x
                        </button>
                    </div>
                    <button
                        type="button"
                        class="rounded-sm border border-slate-600 px-3 py-1 text-sm uppercase hover:bg-slate-800"
                        @click="replay.skipToEnd()"
                    >
                        Skip
                    </button>
                    <button
                        type="button"
                        class="rounded-sm bg-cyan-400 px-5 py-1.5 font-bold uppercase text-slate-950 hover:bg-cyan-300"
                        data-testid="continue"
                        @click="watching = false"
                    >
                        Continue
                    </button>
                </div>
            </div>
        </div>
    </SiteLayout>
</template>
