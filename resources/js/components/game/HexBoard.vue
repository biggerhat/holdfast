<script setup lang="ts">
import {
    AIMS,
    droneArt,
    droneGlow,
    nearestAim,
    sheetFrames,
    SPRITE_FEET,
    SPRITE_FRAMES,
    spriteArt,
    structureArt,
    structureGlow,
    terrainArt,
    tokenArt,
    trapArt,
    type SpriteAction,
    type SpriteSheet,
} from '@/lib/art';
import { EMBLEMS, FILLED } from '@/lib/emblems';
import { distance, hexCenter, hexPoints, parseKey } from '@/lib/hex';
import { seatColour, type Cell, type PlayerInfo } from '@/types/game';
import { computed, onBeforeUnmount, onMounted, reactive, ref, useId, watch } from 'vue';
import HexCanvas from './HexCanvas.vue';

const props = defineProps<{
    cells: Cell[];
    /** walls on the edges between tiles, as 'a|b' hex keys */
    walls?: string[];
    players: PlayerInfo[];
    activeSeat: number;
    /** hexes the Champion could step to */
    reachable: Set<string>;
    /** the path being drawn, in order */
    path: string[];
    /** hexes a selected card could target / a respawn could use */
    targets: Set<string>;
    /** tiles picked in a respawn: the one to return to and the ones being given up */
    marked?: Set<string>;
    /** enemy drones a selected card could shoot down; the drone being moved */
    droneTargets?: Set<string>;
    selectedDrone?: string | null;
    /** enemy seats a selected card could target (drawn as a ring on their Champion) */
    targetSeats: Set<number>;
    you: number | null;
    /** hidden traps I set: hex key => kind. Only ever my own. */
    traps?: Record<string, string>;
    structures?: Record<string, { owner: number; kind: 'tower' | 'depot' }>;
    /** enemy traps an owned Communications Array lets me see */
    spotted?: Record<string, string>;
    /** which Champion each seat plays (seat => id), for the token's emblem */
    emblems?: Record<number, string>;
    /** every move each seat has made, newest last: a Champion that walked several tiles is shown crossing them one at a time */
    moves?: Record<number, { id: number; path: string[] }[]>;
}>();

const drones = computed(() =>
    props.players.flatMap((p) =>
        (p.drones ?? []).map((key) => {
            const [q, r] = key.split(',').map(Number);
            const c = hexCenter(q, r, SIZE);
            return { key, seat: p.seat, x: c.x, y: c.y, selected: props.selectedDrone === key };
        }),
    ),
);

// tiles you can act on are reachable with Tab and chosen with Enter or Space
const actionable = (key: string) => props.reachable.has(key) || props.targets.has(key);
const emit = defineEmits<{ hex: [key: string]; champion: [seat: number] }>();

const SIZE = 34;
const outline = hexPoints(SIZE - 1.5);

const champions = computed(() =>
    props.players
        .filter((p) => p.hex !== null)
        .map((p) => {
            const { q, r } = parseKey((shown[p.seat] ?? p.hex) as string);
            const c = hexCenter(q, r, SIZE);
            return { ...p, x: c.x, y: c.y };
        })
        // a Champion lower on the board stands in front of one above it
        .sort((a, b) => a.y - b.y),
);

// A walk is replayed one tile at a time (a step per STEP_MS) so every move can be followed, yours and the bots'.
const STEP_MS = 340;
const shown = reactive<Record<number, string>>({});
const lastMove: Record<number, number> = {};
for (const [seat, list] of Object.entries(props.moves ?? {})) lastMove[Number(seat)] = Math.max(0, ...list.map((m) => m.id));
const walkers: Record<number, ReturnType<typeof setTimeout>[]> = {};
function walk(seat: number, from: string | null, to: string | null): number {
    const fresh = (props.moves?.[seat] ?? []).filter((m) => m.id > (lastMove[seat] ?? 0));
    if (fresh.length) lastMove[seat] = Math.max(...fresh.map((m) => m.id));
    const steps = fresh.flatMap((m) => m.path);
    walkers[seat]?.forEach(clearTimeout);
    if (!from || !to || steps.length < 2 || steps[steps.length - 1] !== to) {
        delete shown[seat];
        return 0;
    }
    glideMs[seat] = Math.round(STEP_MS * 0.85);
    shown[seat] = from; // start where the walk began, then take each step in turn
    walkers[seat] = steps.map((key, i) =>
        setTimeout(
            () => {
                if (i === steps.length - 1) delete shown[seat];
                else shown[seat] = key;
            },
            STEP_MS * (i + 1),
        ),
    );
    return steps.length;
}

// --- motion -------------------------------------------------------------------------------------
// Champions glide to their new hex (longer trips take a little longer); damage and healing float up off
// the token; a token flashes when hurt; a tile pulses when it changes hands. The first render animates
// nothing, so opening a game doesn't replay history.
interface Floater {
    id: number;
    x: number;
    y: number;
    text: string;
    kind: 'hurt' | 'heal';
}
const floaters = ref<Floater[]>([]);
const flashing = reactive<Record<number, number>>({});
const pulsing = reactive<Record<string, number>>({});
const glideMs = reactive<Record<number, number>>({});
let nextId = 1;

const later = (fn: () => void, ms: number) => setTimeout(fn, ms);

watch(
    () => props.players.map((p) => `${p.seat}:${p.hex}:${p.health}`).join('|'),
    () => {
        // compared against the last positions/health we drew, kept below
        for (const p of props.players) {
            const last = seen[p.seat];
            if (last && p.hex && last.hex && p.hex !== last.hex) {
                glideMs[p.seat] = Math.min(160 + 130 * distance(last.hex, p.hex), 800);
                const steps = walk(p.seat, last.hex, p.hex);
                act(p.seat, 'move', steps ? STEP_MS * steps : glideMs[p.seat]);
            }
            if (last && p.health !== last.health && p.hex) {
                const c = parseKey(p.hex);
                const at = hexCenter(c.q, c.r, SIZE);
                const id = nextId++;
                const delta = p.health - last.health;
                floaters.value.push({ id, x: at.x, y: at.y - 14, text: delta > 0 ? `+${delta}` : `${delta}`, kind: delta > 0 ? 'heal' : 'hurt' });
                later(() => (floaters.value = floaters.value.filter((f) => f.id !== id)), 1300);
                if (delta < 0) {
                    flashing[p.seat] = id;
                    later(() => flashing[p.seat] === id && delete flashing[p.seat], 600);
                    act(p.seat, 'hit');
                    // the player whose turn it is struck the blow: their Champion attacks, turned towards the one it hit
                    // (the nearest of the five drawn directions, mirrored for the left)
                    const striker = props.players.find((s) => s.seat === props.activeSeat);
                    if (striker?.hex && striker.seat !== p.seat) {
                        const from = parseKey(striker.hex);
                        const origin = hexCenter(from.q, from.r, SIZE);
                        const dx = at.x - origin.x;
                        if (dx !== 0) facing[striker.seat] = dx > 0 ? 1 : -1;
                        const aim = nearestAim((Math.atan2(at.y - origin.y, Math.abs(dx)) * 180) / Math.PI);
                        heading[striker.seat] = AIMS[aim];
                        act(striker.seat, 'attack', undefined, `attack-${aim}`);
                    }
                }
            }
            seen[p.seat] = { hex: p.hex, health: p.health };
        }
    },
);
const seen: Record<number, { hex: string | null; health: number }> = {};
for (const p of props.players) seen[p.seat] = { hex: p.hex, health: p.health };

const owners: Record<string, number | null> = {};
for (const c of props.cells) owners[c.key] = c.owner;
watch(
    () => props.cells.map((c) => `${c.key}=${c.owner}`).join('|'),
    () => {
        for (const c of props.cells) {
            if (owners[c.key] !== c.owner) {
                const id = nextId++;
                pulsing[c.key] = id;
                later(() => pulsing[c.key] === id && delete pulsing[c.key], 900);
            }
            owners[c.key] = c.owner;
        }
    },
);

const pathPoints = computed(() =>
    props.path.map((k, i) => {
        const { q, r } = parseKey(k);
        const c = hexCenter(q, r, SIZE);
        return { key: k, x: c.x, y: c.y, n: i + 1 };
    }),
);

/** Tile art is clipped to the hex and sized to its bounding box (flat-top: 2 x size wide, root-3 x size tall). */
const TILE_W = 2 * (SIZE - 1.5);
const TILE_H = Math.sqrt(3) * (SIZE - 1.5);
const tileArt = (c: Cell): string | undefined => terrainArt(c.terrain);
const drone = droneArt();
const droneMask = droneGlow();
/** Rendered pieces and their glow masks: the mask is white where the piece glows, and is filled with the owner's colour. */
const STRUCTURE_BOX = { x: -22, y: -30, w: 44, h: 44 };
const DRONE_BOX = { x: -15, y: -17, w: 30, h: 30 };
const TRAP_BOX = { x: -11, y: -12, w: 22, h: 22 };
const structureKinds = (['tower', 'depot'] as const).filter((k) => structureArt(k));
// unique per board, so two boards on one page keep their masks apart
const uid = `hb-${useId()}`;
const token = (seat: number): string | undefined => (props.emblems?.[seat] ? tokenArt(props.emblems[seat]) : undefined);

// --- animated sprites -----------------------------------------------------------------------------
// A Champion with a rendered sprite stands on its tile instead of the round token: it idles, walks while it moves,
// attacks when it deals damage on its turn and flinches when hurt. The sheets hold the frames side by side with a
// white glow mask under them, filled with the seat colour through an SVG mask (as the structures and drones are).
// Sprites face right; each turns towards where it last went or struck, and an attack is drawn turned towards its target
// (the nearest of five directions). With reduced motion they stand still.
const sprite = (seat: number) => (props.emblems?.[seat] ? spriteArt(props.emblems[seat]) : undefined);
const spriteSets = computed(() => {
    const ids = new Set(Object.values(props.emblems ?? {}));
    return [...ids].flatMap((id) => {
        const art = spriteArt(id);
        return art
            ? (Object.entries(art.sheets) as [SpriteSheet, string][]).map(([sheet, href]) => ({ id, sheet, href, frames: sheetFrames(sheet) }))
            : [];
    });
});
const SPRITE = 96;
const SPRITE_FOOT_Y = 12; // where the feet stand, below the centre of the tile
const SPRITE_BOX = { x: -SPRITE / 2, y: SPRITE_FOOT_Y - SPRITE * SPRITE_FEET, w: SPRITE, h: SPRITE };
const FPS = 10;
const tick = ref(0);
const motion = reactive<Record<number, { action: SpriteAction; sheet: SpriteSheet; start: number; until: number }>>({});
const facing = reactive<Record<number, 1 | -1>>({});
/** The screen angle a Champion looks along (degrees, y down, as if facing right; `facing` mirrors it): the way it last
 * stepped or struck, at first towards the middle. Idle and walk use the turned sheet nearest it when the sprite has them. */
const heading = reactive<Record<number, number>>({});
const angleOf = (dx: number, dy: number) => (Math.atan2(dy, Math.abs(dx)) * 180) / Math.PI;
function loopSheet(seat: number, action: 'idle' | 'move'): SpriteSheet {
    return sprite(seat)?.turned.includes(action) ? `${action}-${nearestAim(heading[seat] ?? 0)}` : action;
}
function act(
    seat: number,
    action: SpriteAction,
    ms = (SPRITE_FRAMES[action] * 1000) / FPS,
    sheet: SpriteSheet = action === 'attack' ? 'attack-r' : action,
) {
    // a hit does not cut a walk short; an attack or a new walk replaces whatever was playing
    const now = motion[seat];
    if (action === 'hit' && now?.action === 'move' && now.until > Date.now()) return;
    motion[seat] = { action, sheet, start: tick.value, until: Date.now() + ms };
}
function spriteFrame(seat: number): { sheet: SpriteSheet; frame: number } {
    const m = motion[seat];
    if (!m || m.until <= Date.now() || reducedMotion)
        return { sheet: loopSheet(seat, 'idle'), frame: reducedMotion ? 0 : tick.value % SPRITE_FRAMES.idle };
    const n = SPRITE_FRAMES[m.action];
    const t = tick.value - m.start;
    if (m.action === 'move') return { sheet: loopSheet(seat, 'move'), frame: t % n };
    return { sheet: m.sheet, frame: Math.min(t, n - 1) };
}
// turn towards the way a Champion moves (each step of a walk); a new one faces the middle of the board
const lastAt: Record<number, { x: number; y: number }> = {};
watch(
    () => champions.value.map((c) => `${c.seat}:${c.x}:${c.y}`).join('|'),
    () => {
        for (const c of champions.value) {
            const last = lastAt[c.seat];
            const dx = last === undefined ? -c.x : c.x - last.x;
            const dy = last === undefined ? -c.y : c.y - last.y;
            if (dx !== 0 && (last !== undefined || facing[c.seat] === undefined)) facing[c.seat] = dx > 0 ? 1 : -1;
            if ((dx !== 0 || dy !== 0) && (last !== undefined || heading[c.seat] === undefined)) heading[c.seat] = angleOf(dx, dy);
            lastAt[c.seat] = { x: c.x, y: c.y };
        }
    },
    { immediate: true },
);
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

// Champions glide here rather than by a CSS transition: they are drawn back to front, and when one passes another the
// re-sorting moves its element in the DOM, which would cancel a transition (it would jump).
interface Glide {
    fx: number;
    fy: number;
    start: number;
    ms: number;
}
const glides: Record<number, Glide> = {};
const now = ref(0);
let frame = 0;
const runGlides = () => {
    now.value = performance.now();
    frame = Object.values(glides).some((g) => now.value < g.start + g.ms) ? requestAnimationFrame(runGlides) : 0;
};
/** where a Champion is drawn: on its hex, or part of the way there (eased out, as the old transition was) */
function drawn(ch: { seat: number; x: number; y: number }): { x: number; y: number } {
    const g = glides[ch.seat];
    if (!g || now.value >= g.start + g.ms) return { x: ch.x, y: ch.y };
    const k = 1 - (1 - Math.max(0, (now.value - g.start) / g.ms)) ** 3;
    return { x: g.fx + (ch.x - g.fx) * k, y: g.fy + (ch.y - g.fy) * k };
}
const drawnAt: Record<number, { x: number; y: number }> = {};
watch(
    () => champions.value.map((c) => `${c.seat}:${c.x}:${c.y}`).join('|'),
    () => {
        for (const c of champions.value) {
            const last = drawnAt[c.seat];
            if (last && (last.x !== c.x || last.y !== c.y) && !reducedMotion) {
                // from wherever it is drawn now: its last hex, or still on its way there
                const from = drawn({ seat: c.seat, x: last.x, y: last.y });
                glides[c.seat] = { fx: from.x, fy: from.y, start: performance.now(), ms: glideMs[c.seat] ?? 250 };
                if (!frame) frame = requestAnimationFrame(runGlides);
            }
            drawnAt[c.seat] = { x: c.x, y: c.y };
        }
    },
    { immediate: true },
);
/** the Champions back to front by where they are drawn, so one lower on the board stands in front */
const championsInDepth = computed(() => [...champions.value].sort((a, b) => drawn(a).y - drawn(b).y));
let clock: ReturnType<typeof setInterval> | undefined;
let mounted = false;
const runClock = () => {
    if (mounted && !clock && !reducedMotion && spriteSets.value.length) clock = setInterval(() => tick.value++, 1000 / FPS);
};
watch(() => spriteSets.value.length, runClock);
onMounted(() => {
    mounted = true;
    runClock();
});
onBeforeUnmount(() => {
    if (clock) clearInterval(clock);
    cancelAnimationFrame(frame);
});

const TERRAIN_NAMES: Record<Cell['terrain'], string> = {
    plain: 'Open ground',
    mountain: 'Mountain: impassable, blocks line of sight',
    forest: 'Forest: costs 2 to enter',
    reactor_core: 'Reactor Core: its owner gains 1 Energy at the start of their turn',
    energy_well: 'Energy Well: the first Champion to step here gains 2 Energy',
    comms_array: 'Communications Array: its owner sees enemy traps within 3 hexes',
};

function structureTitle(c: Cell): string {
    const s = props.structures?.[c.key];
    if (!s) return '';
    return (
        (s.kind === 'tower' ? 'Tower: +1 Range nearby' : 'Depot: +1 Energy a turn') +
        (c.owner === s.owner ? '' : ' (idle: its builder lost the tile; pay its cost to capture or dismantle it)')
    );
}

function fill(c: Cell): string {
    return c.claimable && c.owner !== null ? seatColour(c.owner) : '#09121f';
}

const edge = (c: Cell): string => (c.owner !== null ? seatColour(c.owner) : '#17485c');

const healthColour = (ratio: number): string => (ratio > 0.5 ? '#4ade80' : ratio > 0.25 ? '#fbbf24' : '#fb7185');
</script>

<template>
    <HexCanvas
        class="hud-glow"
        :cells="cells"
        :walls="walls"
        :size="SIZE"
        :is-actionable="actionable"
        :cell-label="(c) => `Tile ${c.key}${c.owner !== null ? `, held by seat ${c.owner}` : ''}`"
        @hex="emit('hex', $event)"
    >
        <template #defs>
            <clipPath id="hex-clip"><polygon :points="outline" /></clipPath>
            <clipPath id="token-clip"><circle r="15" /></clipPath>
            <mask
                v-for="k in structureKinds"
                :id="`${uid}-${k}`"
                :key="k"
                maskUnits="userSpaceOnUse"
                maskContentUnits="userSpaceOnUse"
                :x="STRUCTURE_BOX.x"
                :y="STRUCTURE_BOX.y"
                :width="STRUCTURE_BOX.w"
                :height="STRUCTURE_BOX.h"
            >
                <image :href="structureGlow(k)" :x="STRUCTURE_BOX.x" :y="STRUCTURE_BOX.y" :width="STRUCTURE_BOX.w" :height="STRUCTURE_BOX.h" />
            </mask>
            <mask
                v-if="droneMask"
                :id="`${uid}-drone`"
                maskUnits="userSpaceOnUse"
                maskContentUnits="userSpaceOnUse"
                :x="DRONE_BOX.x"
                :y="DRONE_BOX.y"
                :width="DRONE_BOX.w"
                :height="DRONE_BOX.h"
            >
                <image :href="droneMask" :x="DRONE_BOX.x" :y="DRONE_BOX.y" :width="DRONE_BOX.w" :height="DRONE_BOX.h" />
            </mask>
            <mask
                v-for="sp in spriteSets"
                :id="`${uid}-sp-${sp.id}-${sp.sheet}`"
                :key="`${sp.id}-${sp.sheet}`"
                maskUnits="userSpaceOnUse"
                maskContentUnits="userSpaceOnUse"
                x="0"
                y="0"
                :width="sp.frames"
                height="1"
            >
                <image :href="sp.href" x="0" y="-1" :width="sp.frames" height="2" preserveAspectRatio="none" />
            </mask>
        </template>

        <template #tile="{ cell: c }">
            <polygon
                :points="outline"
                :fill="fill(c)"
                :fill-opacity="c.owner === null ? 1 : 0.22"
                :stroke="edge(c)"
                :stroke-width="c.owner === null ? 1.2 : 2"
                stroke-linejoin="round"
            />
            <template v-if="tileArt(c)">
                <title>{{ TERRAIN_NAMES[c.terrain] }}</title>
                <image
                    :href="tileArt(c)"
                    :x="-TILE_W / 2"
                    :y="-TILE_H / 2"
                    :width="TILE_W"
                    :height="TILE_H"
                    preserveAspectRatio="xMidYMid slice"
                    clip-path="url(#hex-clip)"
                    class="pointer-events-none"
                    data-testid="terrain-art"
                />
                <polygon
                    :points="outline"
                    :fill="c.owner === null ? 'none' : seatColour(c.owner)"
                    fill-opacity="0.22"
                    :stroke="edge(c)"
                    :stroke-width="c.owner === null ? 1.2 : 2"
                    stroke-linejoin="round"
                    class="pointer-events-none"
                />
            </template>
            <template v-else>
                <polygon v-if="c.terrain === 'mountain'" :points="outline" fill="#060d17" stroke="#3b5566" stroke-width="2" />
                <polygon v-if="c.terrain === 'forest'" :points="outline" fill="#14532d" fill-opacity="0.3" />
            </template>
            <g v-if="!tileArt(c)" class="pointer-events-none">
                <title>{{ TERRAIN_NAMES[c.terrain] }}</title>
                <g v-if="c.terrain === 'mountain'" data-sprite="mountain" stroke-linejoin="round">
                    <polygon points="-20,13 -7,-12 6,13" fill="#16293b" stroke="#8fc0d3" stroke-width="1.4" />
                    <polygon points="-7,-12 -2,-3 -8,-1 -12,-4" fill="#d9eef7" fill-opacity="0.8" />
                    <polygon points="-7,-12 6,13 -2,13 -4,2" fill="#0a1522" fill-opacity="0.55" />
                    <polygon points="-3,13 9,-6 21,13" fill="#1d3449" stroke="#8fc0d3" stroke-width="1.4" />
                    <polygon points="9,-6 13,0 8,1 5,-2" fill="#d9eef7" fill-opacity="0.7" />
                </g>
                <g v-else-if="c.terrain === 'forest'" data-sprite="forest" stroke-linejoin="round">
                    <g
                        v-for="t in [
                            [-10, 6, 0.8],
                            [8, 8, 0.85],
                            [-1, 0, 1],
                        ]"
                        :key="t[0]"
                        :transform="`translate(${t[0]} ${t[1]}) scale(${t[2]})`"
                    >
                        <rect x="-1.2" y="7" width="2.4" height="4" fill="#5a3a22" />
                        <polygon points="0,-12 8,0 -8,0" fill="#15803d" stroke="#4ade80" stroke-width="1" />
                        <polygon points="0,-6 10,8 -10,8" fill="#166534" stroke="#4ade80" stroke-width="1" />
                    </g>
                </g>
                <g v-else-if="c.terrain === 'reactor_core'" data-sprite="reactor" fill="none" stroke="#fbbf24">
                    <circle r="14" stroke-width="1.4" stroke-dasharray="4 3" class="core-spin" />
                    <circle r="9" stroke-width="2.2" />
                    <circle
                        r="4.5"
                        fill="#fbbf24"
                        fill-opacity="0.75"
                        stroke="none"
                        class="animate-pulse"
                        style="filter: drop-shadow(0 0 5px #fbbf24)"
                    />
                    <path d="M0,-17 V-12 M0,12 V17 M-17,0 H-12 M12,0 H17" stroke-width="2" />
                </g>
                <g v-else-if="c.terrain === 'comms_array'" data-sprite="comms" fill="none" stroke="#a78bfa" stroke-width="2" stroke-linecap="round">
                    <path d="M-10,8 L0,-2 L10,8" stroke-width="2.2" />
                    <path d="M-9,2 A12,12 0 0 1 9,2 M-5,-1 A7,7 0 0 1 5,-1" opacity="0.8" />
                    <path d="M0,-2 V-9" />
                    <circle cy="-11" r="2.2" fill="#a78bfa" />
                </g>
                <g v-else-if="c.terrain === 'energy_well'" data-sprite="well" stroke-linejoin="round">
                    <polygon
                        points="0,-13 8,-3 5,10 -5,10 -8,-3"
                        fill="#22d3ee"
                        fill-opacity="0.25"
                        stroke="#22d3ee"
                        stroke-width="1.6"
                        style="filter: drop-shadow(0 0 4px #22d3ee)"
                    />
                    <path d="M0,-13 L-2,10 M0,-13 L3,10 M-8,-3 H8" stroke="#a5f3fc" stroke-width="1" fill="none" opacity="0.7" />
                </g>
            </g>
            <g
                v-if="structures?.[c.key]"
                class="pointer-events-none"
                :opacity="c.owner === structures[c.key].owner ? 1 : 0.45"
                :data-testid="`structure-${structures[c.key].kind}`"
            >
                <title>{{ structureTitle(c) }}</title>
                <template v-if="structureArt(structures[c.key].kind)">
                    <image
                        :href="structureArt(structures[c.key].kind)"
                        :x="STRUCTURE_BOX.x"
                        :y="STRUCTURE_BOX.y"
                        :width="STRUCTURE_BOX.w"
                        :height="STRUCTURE_BOX.h"
                    />
                    <rect
                        v-if="structureGlow(structures[c.key].kind)"
                        :x="STRUCTURE_BOX.x"
                        :y="STRUCTURE_BOX.y"
                        :width="STRUCTURE_BOX.w"
                        :height="STRUCTURE_BOX.h"
                        :fill="seatColour(structures[c.key].owner)"
                        :mask="`url(#${uid}-${structures[c.key].kind})`"
                    />
                </template>
                <template v-else>
                    <rect x="-13" y="-13" width="9" height="9" rx="1.5" fill="#0f172a" stroke="#e2e8f0" stroke-width="1.4" />
                    <text x="-8.5" y="-5.5" text-anchor="middle" class="fill-slate-100 text-[8px] font-bold">
                        {{ structures[c.key].kind === 'tower' ? 'T' : 'D' }}
                    </text>
                </template>
            </g>
            <g v-if="traps?.[c.key]" class="pointer-events-none">
                <title>Your hidden {{ traps[c.key] === 'mine' ? 'mine' : 'snare' }}: only you can see it</title>
                <circle :r="trapArt(traps[c.key]) ? 13 : 9" fill="none" stroke="#f43f5e" stroke-width="2" stroke-dasharray="3 2" />
                <image
                    v-if="trapArt(traps[c.key])"
                    :href="trapArt(traps[c.key])"
                    :x="TRAP_BOX.x"
                    :y="TRAP_BOX.y"
                    :width="TRAP_BOX.w"
                    :height="TRAP_BOX.h"
                />
                <text v-else y="4" text-anchor="middle" class="fill-rose-400 text-[11px] font-bold">{{ traps[c.key] === 'mine' ? '✹' : '#' }}</text>
            </g>
            <g v-if="spotted?.[c.key]" class="pointer-events-none">
                <title>Enemy {{ spotted[c.key] }} spotted by your Communications Array</title>
                <circle :r="trapArt(spotted[c.key]) ? 13 : 9" fill="none" stroke="#fb923c" stroke-width="2" />
                <image
                    v-if="trapArt(spotted[c.key])"
                    :href="trapArt(spotted[c.key])"
                    :x="TRAP_BOX.x"
                    :y="TRAP_BOX.y"
                    :width="TRAP_BOX.w"
                    :height="TRAP_BOX.h"
                />
                <text v-else y="4" text-anchor="middle" class="fill-orange-400 text-[11px] font-bold">{{
                    spotted[c.key] === 'mine' ? '✹' : '#'
                }}</text>
            </g>
            <polygon
                v-if="pulsing[c.key]"
                :key="pulsing[c.key]"
                :points="outline"
                fill="none"
                :stroke="c.owner !== null ? seatColour(c.owner) : '#94a3b8'"
                stroke-width="3"
                class="tile-pulse pointer-events-none"
            />
            <polygon v-if="reachable.has(c.key)" :points="outline" fill="#38bdf8" fill-opacity="0.18" stroke="#38bdf8" stroke-width="1.5" />
            <polygon v-if="targets.has(c.key)" :points="outline" fill="#f59e0b" fill-opacity="0.25" stroke="#f59e0b" stroke-width="2.5" />
            <polygon v-if="marked?.has(c.key)" :points="outline" fill="#ef4444" fill-opacity="0.3" stroke="#ef4444" stroke-width="3" />
            <text
                v-if="c.owner !== null"
                y="22"
                text-anchor="middle"
                class="pointer-events-none fill-white/50 text-[9px]"
                :style="{ fill: seatColour(c.owner) }"
            >
                {{ c.owner }}
            </text>
        </template>

        <template #overlay>
            <g v-if="pathPoints.length" class="pointer-events-none">
                <circle
                    v-for="p in pathPoints"
                    :key="p.key"
                    :cx="p.x"
                    :cy="p.y"
                    r="11"
                    fill="#0ea5e9"
                    fill-opacity="0.85"
                    stroke="white"
                    stroke-width="1.5"
                />
                <text v-for="p in pathPoints" :key="'t' + p.key" :x="p.x" :y="p.y + 4" text-anchor="middle" class="fill-white text-[12px] font-bold">
                    {{ p.n }}
                </text>
            </g>

            <g
                v-for="d in drones"
                :key="'drone' + d.key"
                class="champion-token"
                :style="{ transform: `translate(${d.x}px, ${d.y}px)` }"
                @click.stop="emit('hex', d.key)"
            >
                <circle v-if="droneTargets?.has(d.key)" r="14" fill="none" stroke="#f59e0b" stroke-width="3" />
                <circle v-if="d.selected" r="14" fill="none" stroke="#fff" stroke-width="2" stroke-dasharray="3 2" />
                <g v-if="drone" class="pointer-events-none" data-testid="drone-art">
                    <image :href="drone" :x="DRONE_BOX.x" :y="DRONE_BOX.y" :width="DRONE_BOX.w" :height="DRONE_BOX.h" />
                    <rect
                        v-if="droneMask"
                        :x="DRONE_BOX.x"
                        :y="DRONE_BOX.y"
                        :width="DRONE_BOX.w"
                        :height="DRONE_BOX.h"
                        :fill="seatColour(d.seat)"
                        :mask="`url(#${uid}-drone)`"
                    />
                </g>
                <g v-else data-sprite="drone" :stroke="seatColour(d.seat)" stroke-linecap="round">
                    <path d="M-6,-6 L6,6 M6,-6 L-6,6" stroke-width="1.8" />
                    <circle
                        v-for="o in [
                            [-7, -7],
                            [7, -7],
                            [-7, 7],
                            [7, 7],
                        ]"
                        :key="o.join()"
                        :cx="o[0]"
                        :cy="o[1]"
                        r="3.2"
                        fill="#05080f"
                        stroke-width="1.4"
                    />
                    <circle r="3.6" :fill="seatColour(d.seat)" fill-opacity="0.85" stroke="none" />
                </g>
            </g>

            <template v-for="ch in championsInDepth" :key="ch.seat">
                <!-- the animated figure moves with the Champion but is drawn apart from the clickable group, whose box stays fixed -->
                <g v-if="sprite(ch.seat)" class="pointer-events-none" :style="{ transform: `translate(${drawn(ch).x}px, ${drawn(ch).y}px)` }">
                    <ellipse
                        v-if="ch.seat === activeSeat"
                        :cy="SPRITE_FOOT_Y"
                        rx="21"
                        ry="9"
                        fill="none"
                        :stroke="seatColour(ch.seat)"
                        stroke-width="2"
                        stroke-opacity="0.7"
                        class="animate-pulse"
                    />
                    <ellipse v-if="targetSeats.has(ch.seat)" :cy="SPRITE_FOOT_Y" rx="24" ry="11" fill="none" stroke="#f59e0b" stroke-width="3" />
                    <ellipse
                        :cy="SPRITE_FOOT_Y"
                        rx="15"
                        ry="6"
                        fill="#05080f"
                        fill-opacity="0.75"
                        :stroke="seatColour(ch.seat)"
                        :stroke-width="ch.seat === you ? 3 : 2"
                    />
                    <g
                        v-for="f in [spriteFrame(ch.seat)]"
                        :key="f.sheet"
                        :transform="facing[ch.seat] === -1 ? 'scale(-1 1)' : undefined"
                        class="pointer-events-none"
                        data-testid="champion-sprite"
                    >
                        <svg
                            :x="SPRITE_BOX.x"
                            :y="SPRITE_BOX.y"
                            :width="SPRITE_BOX.w"
                            :height="SPRITE_BOX.h"
                            :viewBox="`${f.frame} 0 1 1`"
                            :data-action="f.sheet"
                            overflow="hidden"
                        >
                            <image
                                :href="sprite(ch.seat)!.sheets[f.sheet]!"
                                x="0"
                                y="0"
                                :width="sheetFrames(f.sheet)"
                                height="2"
                                preserveAspectRatio="none"
                            />
                            <rect
                                x="0"
                                y="0"
                                :width="sheetFrames(f.sheet)"
                                height="1"
                                :fill="seatColour(ch.seat)"
                                :mask="`url(#${uid}-sp-${emblems![ch.seat]}-${f.sheet})`"
                            />
                        </svg>
                    </g>
                </g>
                <g
                    :data-champion="ch.seat"
                    :style="{ transform: `translate(${drawn(ch).x}px, ${drawn(ch).y}px)` }"
                    :class="targetSeats.has(ch.seat) ? 'cursor-crosshair' : ''"
                    @click.stop="emit('champion', ch.seat)"
                >
                    <template v-if="sprite(ch.seat)">
                        <circle
                            v-if="flashing[ch.seat]"
                            :key="flashing[ch.seat]"
                            cy="-12"
                            r="16"
                            class="hurt-flash pointer-events-none"
                            fill="#fb7185"
                        />
                        <!-- the click area stays inside the Champion's own tile, so the tile above can still be picked -->
                        <rect x="-16" y="-26" width="32" height="44" fill="transparent" />
                        <text x="20" y="18" text-anchor="middle" class="hud-num pointer-events-none fill-slate-100 text-[10px]">{{ ch.seat }}</text>
                    </template>
                    <template v-else>
                        <circle v-if="flashing[ch.seat]" :key="flashing[ch.seat]" r="16" class="hurt-flash pointer-events-none" fill="#fb7185" />
                        <circle
                            v-if="ch.seat === activeSeat"
                            r="21"
                            fill="none"
                            :stroke="seatColour(ch.seat)"
                            stroke-width="2"
                            stroke-opacity="0.7"
                            class="animate-pulse"
                        />
                        <circle v-if="targetSeats.has(ch.seat)" r="24" fill="none" stroke="#f59e0b" stroke-width="3" />
                        <circle r="16" fill="#05080f" :stroke="seatColour(ch.seat)" :stroke-width="ch.seat === you ? 3.5 : 2.2" />
                        <image
                            v-if="token(ch.seat)"
                            :href="token(ch.seat)"
                            x="-15"
                            y="-15"
                            width="30"
                            height="30"
                            preserveAspectRatio="xMidYMid slice"
                            clip-path="url(#token-clip)"
                            class="pointer-events-none"
                            data-testid="token-art"
                        />
                        <path
                            v-else-if="emblems?.[ch.seat] && EMBLEMS[emblems[ch.seat]]"
                            :d="EMBLEMS[emblems[ch.seat]]"
                            transform="scale(0.78)"
                            :fill="FILLED.has(emblems[ch.seat]) ? seatColour(ch.seat) : 'none'"
                            :fill-opacity="0.35"
                            :stroke="seatColour(ch.seat)"
                            stroke-width="1.8"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                            class="pointer-events-none"
                        />
                        <text
                            v-else
                            y="5"
                            text-anchor="middle"
                            class="pointer-events-none text-[14px] font-bold"
                            :style="{ fill: seatColour(ch.seat) }"
                        >
                            {{ ch.seat }}
                        </text>
                        <text x="13" y="-9" text-anchor="middle" class="hud-num pointer-events-none fill-slate-100 text-[10px]">{{ ch.seat }}</text>
                    </template>
                    <rect x="-14" y="19" width="28" height="3.5" fill="#10263a" />
                    <rect
                        x="-14"
                        y="19"
                        :width="28 * Math.max(0, ch.health / ch.max_health)"
                        height="3.5"
                        :fill="healthColour(ch.health / ch.max_health)"
                    />
                </g>
            </template>
            <g class="pointer-events-none">
                <text v-for="f in floaters" :key="f.id" :x="f.x" :y="f.y" text-anchor="middle" class="floater hud-num" :class="f.kind">{{
                    f.text
                }}</text>
            </g>
        </template>
    </HexCanvas>
</template>
