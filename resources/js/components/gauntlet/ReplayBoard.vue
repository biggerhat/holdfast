<script setup lang="ts">
import {
    AIMS,
    nearestAim,
    sheetFrames,
    SPRITE_FEET,
    SPRITE_FRAMES,
    terrainArt,
    unitIcon,
    unitSpriteArt,
    type AimKey,
    type SpriteSheet,
} from '@/lib/art';
import { EMBLEMS, FILLED } from '@/lib/emblems';
import { STAR_FILL } from '@/lib/gauntlet';
import { hexCenter, hexPoints, parseKey, type HexCell } from '@/lib/hex';
import type { Floater, Strike, UnitState } from '@/lib/replay';
import { seatColour } from '@/types/game';
import { computed, onBeforeUnmount, onMounted, reactive, ref, useId, watch } from 'vue';
import HexCanvas from '../game/HexCanvas.vue';

interface ArenaCell extends HexCell {
    terrain: string;
}

// (an optional boolean prop that is left out reads as false in Vue, so the default has to be said)
const props = withDefaults(
    defineProps<{
        cells: ArenaCell[];
        walls: string[];
        units: UnitState[];
        floaters: Floater[];
        strikes: Strike[];
        /** unit id => the Commander whose emblem it wears */
        themes: Record<string, string>;
        /** how long a glide takes, in ms (0 while scrubbing) */
        glideMs: number;
        /** tiles that can be chosen: they are lit, join the Tab order and send `hex` when chosen */
        highlight?: Set<string>;
        /** the tile that is picked up, ringed */
        selected?: string | null;
        /** health, shield and energy bars on the units (off while arranging a board) */
        bars?: boolean;
    }>(),
    { bars: true, highlight: undefined, selected: null },
);
const emit = defineEmits<{ hex: [key: string] }>();

const SIZE = 34;
const outline = hexPoints(SIZE - 1.5);
// a beast overhangs its neighbours, so the one tile it holds is outlined in its side's colour
const footprint = hexPoints(SIZE - 4);
/** Terrain art is clipped to the hex and sized to its bounding box, as on the Holdfast board. */
const TILE_W = 2 * (SIZE - 1.5);
const TILE_H = Math.sqrt(3) * (SIZE - 1.5);
// unique per board, so two boards on one page keep their clips and masks apart
const boardId = useId();
const clipId = `rb-hex-${boardId}`;
const sideColour = (side: 'a' | 'b') => seatColour(side === 'a' ? 1 : 2);
const zoneTint = (c: ArenaCell) => (c.r >= 1 ? seatColour(1) : c.r <= -1 ? seatColour(2) : 'none');

const TERRAIN: Record<string, { fill: string; label: string }> = {
    plain: { fill: '#09121f', label: 'Open ground' },
    forest: { fill: '#14532d', label: 'Forest: costs double to enter' },
    mountain: { fill: '#060d17', label: 'Mountain: impassable, blocks sight' },
    reactor_core: { fill: '#3b2a08', label: 'Reactor Core: units standing here charge faster' },
};

const at = (key: string) => {
    const { q, r } = parseKey(key);
    return hexCenter(q, r, SIZE);
};
const byId = computed(() => Object.fromEntries(props.units.map((u) => [u.id, u])));
const living = computed(() => props.units.filter((u) => u.alive));

/**
 * Numbers over the units. Several on one unit at once fan out (left, right, higher) instead of piling into one blot, and
 * only the newest few show; ordinary hits are small and crits large, so the big moments read.
 */
const FLOATERS_PER_UNIT = 3;
const FAN = [0, -14, 14];
const floaterPoints = computed(() => {
    const perUnit: Record<number, Floater[]> = {};
    for (const f of props.floaters) (perUnit[f.id] ??= []).push(f);
    return Object.values(perUnit).flatMap((list) =>
        // newest (least aged) first
        [...list]
            .sort((a, b) => a.age - b.age)
            .slice(0, FLOATERS_PER_UNIT)
            .flatMap((f, i) => {
                const u = byId.value[f.id];
                if (!u) return [];
                const p = at(u.hex);
                return [{ ...f, x: p.x + FAN[i], y: p.y - 16 - i * 9 - f.age * 18 }];
            }),
    );
});
const FLOATER_FILL = { hurt: '#fb7185', heal: '#4ade80', ward: '#7dd3fc' } as const;
/** A badge for each timed effect: a letter, a colour and what it means. */
const STATUS: Record<string, { letter: string; fill: string; label: string }> = {
    stun: { letter: 'Z', fill: '#fde047', label: 'stunned' },
    slow: { letter: 'S', fill: '#7dd3fc', label: 'slowed' },
    haste: { letter: 'H', fill: '#86efac', label: 'hasted' },
    taunt: { letter: '!', fill: '#f87171', label: 'taunting' },
    immune: { letter: 'I', fill: '#f8fafc', label: 'untouchable' },
    vamp: { letter: 'V', fill: '#f472b6', label: 'draining' },
    buff: { letter: '+', fill: '#fb923c', label: 'empowered' },
    wound: { letter: 'W', fill: '#fb7185', label: 'wounded: heals half as much' },
    sunder: { letter: 'U', fill: '#c084fc', label: 'sundered: takes more damage' },
    burn: { letter: 'B', fill: '#f97316', label: 'burning' },
};
const badges = (u: UnitState) => u.statuses.filter((k) => STATUS[k]).map((k, i, all) => ({ k, ...STATUS[k], x: (i - (all.length - 1) / 2) * 10 }));
const statusLabel = (u: UnitState) => (u.statuses.length ? `, ${u.statuses.map((k) => STATUS[k]?.label ?? k).join(', ')}` : '');
const healthColour = (ratio: number) => (ratio > 0.5 ? '#4ade80' : ratio > 0.25 ? '#fbbf24' : '#fb7185');

// --- animated unit sprites --------------------------------------------------------------------------
// A unit with rendered sheets (resources/art/units/<id>/) stands on its tile instead of the round icon token, its
// glow filled with its side's colour (the same SVG mask trick as the Holdfast board). Attack and hit frames come from
// the replay itself (a strike's or a hurt number's age), so scrubbing and skipping stay in step; only the idle and
// walk loops run on a clock (10 fps), and with reduced motion they stand still. An attack is drawn turned towards its
// target (the nearest of five directions, mirrored for the left) and its line leaves from the muzzle as it fires.
const sprite = (unit: string) => unitSpriteArt(unit);
const spriteSets = computed(() =>
    [...new Set(props.units.map((u) => u.unit))].flatMap((id) => {
        const art = unitSpriteArt(id);
        return art
            ? (Object.entries(art.sheets) as [SpriteSheet, string][]).map(([sheet, href]) => ({ id, sheet, href, frames: sheetFrames(sheet) }))
            : [];
    }),
);
const SPRITE = 96;
const SPRITE_FOOT_Y = 12;
/** Where a strike lands on a unit drawn as a sprite: its middle, not its feet. */
const SPRITE_BODY_Y = -18;
/** How much larger a unit's sprite is drawn: a boss's beast says so in its aim.json; everyone else is 1. */
const bigness = (unit: string) => sprite(unit)?.scale ?? 1;
/** The box a unit's sprite frame is drawn in, grown about its feet for a beast. */
const spriteBox = (unit: string) => {
    const k = bigness(unit);
    return { x: -(SPRITE * k) / 2, y: SPRITE_FOOT_Y - SPRITE * k * SPRITE_FEET, w: SPRITE * k, h: SPRITE * k };
};
/** Where a strike lands on a unit: the middle of its sprite (higher on a beast), its token's centre otherwise. */
/** where the star pill sits: above the figure's head (status badges go just above it) */
const starY = (unit: string) => (sprite(unit) ? -46 * bigness(unit) : -24);
const bodyY = (unit: string) => (sprite(unit) ? SPRITE_BODY_Y * bigness(unit) : 0);
const maskId = `rb-sp-${boardId}`;
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const tick = ref(0);
const movingUntil = reactive<Record<number, number>>({});
const facing = reactive<Record<number, 1 | -1>>({});
/** The screen angle a unit looks along (degrees, y down, as for a figure facing right; `facing` mirrors it): the way it last
 * stepped or struck, and at first towards the enemy's side. Its idle and walk use the turned sheet nearest it, when it has them. */
const heading = reactive<Record<number, number>>({});
const angleOf = (dx: number, dy: number) => (Math.atan2(dy, Math.abs(dx)) * 180) / Math.PI;
const lastAt: Record<number, string> = {};
// Glides are animated here rather than by a CSS transition: the units are re-sorted by depth as they move, and moving an
// element in the DOM would cancel its transition (it would jump).
interface Glide {
    fx: number;
    fy: number;
    start: number;
    ms: number;
}
const glides: Record<number, Glide> = {};
const now = ref(0);
let frame = 0;
const run = () => {
    now.value = performance.now();
    const busy =
        Object.values(glides).some((g) => now.value < g.start + g.ms) ||
        Object.values(diedAt).some((t) => now.value < t + DEATH_MS) ||
        Object.values(bornAt).some((t) => now.value < t + BIRTH_MS);
    frame = busy ? requestAnimationFrame(run) : 0;
};
const startClock = () => {
    if (!frame && !reducedMotion) frame = requestAnimationFrame(run);
};
// A unit that falls sinks and fades on its tile, in its flinch frame, instead of vanishing; one that appears during a fight
// (a summon) pops in. The first units on the board just stand there.
const DEATH_MS = 650;
const BIRTH_MS = 320;
const diedAt = reactive<Record<number, number>>({});
const bornAt = reactive<Record<number, number>>({});
const lastAlive: Record<number, boolean> = {};
watch(
    () => props.units.map((u) => `${u.id}:${u.alive ? 1 : 0}`).join('|'),
    (_, old) => {
        const t = performance.now();
        for (const u of props.units) {
            const was = lastAlive[u.id];
            if (was === true && !u.alive) diedAt[u.id] = t;
            else if (u.alive && (was === false || (was === undefined && old !== undefined))) {
                delete diedAt[u.id];
                bornAt[u.id] = t;
            }
            lastAlive[u.id] = u.alive;
        }
        startClock();
    },
    { immediate: true },
);
/** how far into its fall (0..1) a unit that has just died is, or null when it is not falling */
const falling = (u: UnitState): number | null => {
    const t = diedAt[u.id];
    if (u.alive || t === undefined || reducedMotion) return null;
    const k = (now.value - t) / DEATH_MS;
    return k < 1 ? Math.max(0, k) : null;
};
/** a unit's opacity and scale as it falls or appears */
function presence(u: UnitState): { opacity: number; scale: number; sink: number } {
    const f = falling(u);
    if (f !== null) return { opacity: 1 - f, scale: 1 - 0.15 * f, sink: 8 * f };
    const b = bornAt[u.id];
    if (b !== undefined && !reducedMotion && now.value < b + BIRTH_MS) {
        const k = Math.max(0, (now.value - b) / BIRTH_MS);
        return { opacity: k, scale: 0.5 + 0.5 * (1 - (1 - k) ** 2), sink: 0 };
    }
    return { opacity: 1, scale: 1, sink: 0 };
}
/** where a unit is drawn: on its tile, or part of the way there (eased out) */
function pos(u: UnitState): { x: number; y: number } {
    const g = glides[u.id];
    const to = at(u.hex);
    if (!g || now.value >= g.start + g.ms) return to;
    const t = Math.max(0, (now.value - g.start) / g.ms);
    const k = 1 - (1 - t) ** 3;
    return { x: g.fx + (to.x - g.fx) * k, y: g.fy + (to.y - g.fy) * k };
}
const drawOrder = computed(() => props.units.filter((u) => u.alive || falling(u) !== null).sort((a, b) => pos(a).y - pos(b).y || a.id - b.id));
watch(
    () => props.units.map((u) => `${u.id}:${u.hex}`).join('|'),
    () => {
        for (const u of props.units) {
            const before = lastAt[u.id];
            if (before === undefined) {
                facing[u.id] ??= at(u.hex).x > 0 ? -1 : 1;
                // side A deploys at the bottom and looks up the board, side B the other way
                heading[u.id] ??= u.side === 'a' ? -45 : 45;
            } else if (before !== u.hex) {
                const dx = at(u.hex).x - at(before).x;
                const dy = at(u.hex).y - at(before).y;
                if (dx !== 0) facing[u.id] = dx > 0 ? 1 : -1;
                heading[u.id] = angleOf(dx, dy);
                if (props.glideMs > 0) movingUntil[u.id] = Date.now() + Math.max(props.glideMs, 200);
                if (props.glideMs > 0 && !reducedMotion) {
                    // from wherever it is now: on its last tile, or still on its way there
                    const from = pos({ ...u, hex: before });
                    glides[u.id] = { fx: from.x, fy: from.y, start: performance.now(), ms: props.glideMs };
                    startClock();
                }
            }
            lastAt[u.id] = u.hex;
        }
    },
    { immediate: true },
);
// a unit stays facing whatever it last struck
watch(
    () => props.strikes.map((s) => s.key).join('|'),
    () => {
        for (const s of props.strikes) {
            const aim = aimOf(s);
            if (aim) {
                facing[s.from] = aim.flip;
                heading[s.from] = AIMS[aim.key];
            }
        }
    },
);
/** Which way a strike is drawn: the sheet nearest the target's direction, and whether it is mirrored. */
function aimOf(s: Strike): { key: AimKey; flip: 1 | -1 } | undefined {
    const from = byId.value[s.from];
    const to = byId.value[s.to];
    if (!from || !to) return undefined;
    const a = at(from.hex);
    const b = at(to.hex);
    const dx = b.x - a.x;
    const dy = b.y + bodyY(to.unit) - (a.y + SPRITE_BODY_Y * bigness(from.unit));
    const flip: 1 | -1 = dx > 0 ? 1 : dx < 0 ? -1 : (facing[s.from] ?? 1);
    const angle = (Math.atan2(dy, Math.abs(dx)) * 180) / Math.PI;
    return { key: nearestAim(angle), flip };
}
function spriteFrame(u: UnitState): { sheet: SpriteSheet; frame: number; flip: 1 | -1 } {
    const strike = props.strikes.find((s) => s.from === u.id);
    const aim = strike && aimOf(strike);
    if (strike && aim)
        return {
            sheet: `attack-${aim.key}`,
            frame: Math.min(SPRITE_FRAMES.attack - 1, Math.floor(strike.age * SPRITE_FRAMES.attack)),
            flip: aim.flip,
        };
    const flip = facing[u.id] ?? 1;
    if (!u.alive) return { sheet: 'hit', frame: SPRITE_FRAMES.hit - 1, flip };
    const turned = sprite(u.unit)?.turned ?? [];
    const loopSheet = (action: 'idle' | 'move'): SpriteSheet => (turned.includes(action) ? `${action}-${nearestAim(heading[u.id] ?? 0)}` : action);
    const hurt = props.floaters.find((f) => f.id === u.id && f.kind === 'hurt' && f.age < 1 / 3);
    if (hurt) return { sheet: 'hit', frame: Math.min(SPRITE_FRAMES.hit - 1, Math.floor(hurt.age * 3 * SPRITE_FRAMES.hit)), flip };
    const loop = reducedMotion ? 0 : tick.value + u.id * 3;
    if ((movingUntil[u.id] ?? 0) > Date.now()) return { sheet: loopSheet('move'), frame: loop % SPRITE_FRAMES.move, flip };
    return { sheet: loopSheet('idle'), frame: loop % SPRITE_FRAMES.idle, flip };
}
/** Attack and cast lines: from the attacker (its muzzle, once it fires, for a sprite) to the target, fading out. */
const strikeLines = computed(() =>
    props.strikes.flatMap((s) => {
        const from = byId.value[s.from];
        const to = byId.value[s.to];
        if (!from || !to) return [];
        const a = at(from.hex);
        const b = at(to.hex);
        let start = { x: a.x, y: a.y };
        let shown = 0;
        const art = sprite(from.unit);
        const aim = art && aimOf(s);
        if (art && aim) {
            const fire = art.fire ?? SPRITE_FRAMES.attack / 2;
            shown = fire / SPRITE_FRAMES.attack;
            const m = art.muzzle?.[aim.key];
            const box = spriteBox(from.unit);
            start = m ? { x: a.x + aim.flip * (box.x + m[0] * box.w), y: a.y + box.y + m[1] * box.h } : { x: a.x, y: a.y + bodyY(from.unit) };
        }
        if (s.age < shown) return [];
        const end = { x: b.x, y: b.y + bodyY(to.unit) };
        const opacity = 1 - (s.age - shown) / (1 - shown);
        return [{ key: s.key, x1: start.x, y1: start.y, x2: end.x, y2: end.y, cast: s.kind === 'cast', opacity, side: from.side }];
    }),
);
let clock: ReturnType<typeof setInterval> | undefined;
let mounted = false;
const runClock = () => {
    if (mounted && !clock && !reducedMotion && spriteSets.value.length) clock = setInterval(() => tick.value++, 100);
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
</script>

<template>
    <HexCanvas
        :cells="cells"
        :walls="walls"
        :size="SIZE"
        label="Fight"
        class="hud-glow overflow-visible"
        :is-actionable="(key: string) => highlight?.has(key) ?? false"
        :cell-label="(c: ArenaCell) => `Tile ${c.key}`"
        @hex="emit('hex', $event)"
    >
        <template #defs>
            <clipPath :id="clipId"><polygon :points="outline" /></clipPath>
            <mask
                v-for="sp in spriteSets"
                :id="`${maskId}-${sp.id}-${sp.sheet}`"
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
            <polygon :points="outline" :fill="TERRAIN[c.terrain]?.fill ?? '#09121f'" stroke="#17485c" stroke-width="1.2" stroke-linejoin="round" />
            <template v-if="terrainArt(c.terrain)">
                <image
                    :href="terrainArt(c.terrain)"
                    :x="-TILE_W / 2"
                    :y="-TILE_H / 2"
                    :width="TILE_W"
                    :height="TILE_H"
                    preserveAspectRatio="xMidYMid slice"
                    :clip-path="`url(#${clipId})`"
                    class="pointer-events-none"
                    data-testid="terrain-art"
                />
                <polygon :points="outline" fill="none" stroke="#17485c" stroke-width="1.2" stroke-linejoin="round" class="pointer-events-none" />
            </template>
            <polygon v-if="zoneTint(c) !== 'none'" :points="outline" :fill="zoneTint(c)" fill-opacity="0.13" class="pointer-events-none" />
            <title>{{ TERRAIN[c.terrain]?.label ?? c.terrain }}</title>
            <polygon
                v-if="highlight?.has(c.key)"
                :points="outline"
                fill="#38bdf8"
                fill-opacity="0.14"
                stroke="#38bdf8"
                stroke-width="1.2"
                class="pointer-events-none"
            />
            <polygon v-if="selected === c.key" :points="outline" fill="none" stroke="#fff" stroke-width="3" class="pointer-events-none" />
            <template v-if="!terrainArt(c.terrain)">
                <g v-if="c.terrain === 'reactor_core'" fill="none" stroke="#fbbf24" class="pointer-events-none">
                    <circle r="13" stroke-width="1.4" stroke-dasharray="4 3" class="core-spin" />
                    <circle r="7" stroke-width="2" />
                </g>
                <g v-else-if="c.terrain === 'forest'" class="pointer-events-none" stroke-linejoin="round">
                    <polygon points="0,-11 8,2 -8,2" fill="#15803d" stroke="#4ade80" stroke-width="1" />
                    <polygon points="0,-5 10,10 -10,10" fill="#166534" stroke="#4ade80" stroke-width="1" />
                </g>
                <polygon
                    v-else-if="c.terrain === 'mountain'"
                    points="-14,12 -2,-12 12,12"
                    fill="#16293b"
                    stroke="#8fc0d3"
                    stroke-width="1.4"
                    stroke-linejoin="round"
                />
            </template>
        </template>

        <template #overlay>
            <g class="pointer-events-none">
                <line
                    v-for="l in strikeLines"
                    :key="l.key"
                    :x1="l.x1"
                    :y1="l.y1"
                    :x2="l.x2"
                    :y2="l.y2"
                    :stroke="l.cast ? '#fbbf24' : sideColour(l.side)"
                    :stroke-width="l.cast ? 4 : 2"
                    stroke-linecap="round"
                    :opacity="l.opacity"
                />
            </g>
            <!-- units back to front (the one lower on the screen stands in front), each where its glide has got to -->
            <g
                v-for="u in drawOrder"
                :key="u.id"
                :data-unit="u.id"
                :data-side="u.side"
                :data-falling="!u.alive || undefined"
                class="pointer-events-none"
                :transform="`translate(${pos(u).x}, ${pos(u).y + presence(u).sink}) scale(${presence(u).scale})`"
                :opacity="presence(u).opacity"
            >
                <title>{{ u.unit }} ★{{ u.star }}: {{ u.hp }}/{{ u.maxHp }} health{{ statusLabel(u) }}</title>
                <template v-if="sprite(u.unit)">
                    <polygon
                        v-if="bigness(u.unit) > 1"
                        :points="footprint"
                        :fill="sideColour(u.side)"
                        fill-opacity="0.16"
                        :stroke="sideColour(u.side)"
                        stroke-width="2"
                        stroke-dasharray="6 4"
                        data-testid="beast-tile"
                    />
                    <!-- stars as gold rings at the feet; the figure itself stands where the token was -->
                    <ellipse
                        v-if="u.star >= 2"
                        :cy="SPRITE_FOOT_Y"
                        rx="20"
                        ry="8.5"
                        fill="none"
                        stroke="#fbbf24"
                        :stroke-width="u.star >= 3 ? 2.4 : 1.4"
                        :opacity="u.star >= 3 ? 1 : 0.8"
                    />
                    <ellipse v-if="u.star >= 3" :cy="SPRITE_FOOT_Y" rx="23.5" ry="10.5" fill="none" stroke="#fbbf24" stroke-width="1" opacity="0.5" />
                    <ellipse
                        :cy="SPRITE_FOOT_Y"
                        :rx="15 * Math.min(bigness(u.unit), 1.25)"
                        :ry="6 * Math.min(bigness(u.unit), 1.25)"
                        fill="#05080f"
                        fill-opacity="0.75"
                        :stroke="sideColour(u.side)"
                        stroke-width="2.2"
                    />
                    <g
                        v-for="f in [spriteFrame(u)]"
                        :key="f.sheet"
                        :transform="f.flip === -1 ? 'scale(-1 1)' : undefined"
                        data-testid="unit-sprite"
                        :data-big="bigness(u.unit) > 1 || undefined"
                    >
                        <svg
                            v-for="box in [spriteBox(u.unit)]"
                            :key="box.w"
                            :x="box.x"
                            :y="box.y"
                            :width="box.w"
                            :height="box.h"
                            :viewBox="`${f.frame} 0 1 1`"
                            :data-action="f.sheet"
                            overflow="hidden"
                        >
                            <image
                                :href="sprite(u.unit)!.sheets[f.sheet]!"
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
                                :fill="sideColour(u.side)"
                                :mask="`url(#${maskId}-${u.unit}-${f.sheet})`"
                            />
                        </svg>
                    </g>
                </template>
                <template v-else>
                    <circle
                        v-if="u.star >= 2"
                        r="19"
                        fill="none"
                        stroke="#fbbf24"
                        :stroke-width="u.star >= 3 ? 2.4 : 1.4"
                        :opacity="u.star >= 3 ? 1 : 0.8"
                    />
                    <circle v-if="u.star >= 3" r="22.5" fill="none" stroke="#fbbf24" stroke-width="1" opacity="0.5" />
                    <circle r="16" fill="#05080f" :stroke="sideColour(u.side)" stroke-width="2.4" />
                    <template v-if="unitIcon(u.unit)">
                        <mask :id="`ui-${u.id}`" maskUnits="userSpaceOnUse" x="-12" y="-12" width="24" height="24">
                            <image :href="unitIcon(u.unit)" x="-12" y="-12" width="24" height="24" />
                        </mask>
                        <rect x="-12" y="-12" width="24" height="24" :fill="sideColour(u.side)" :mask="`url(#ui-${u.id})`" />
                    </template>
                    <path
                        v-else-if="themes[u.unit] && EMBLEMS[themes[u.unit]]"
                        :d="EMBLEMS[themes[u.unit]]"
                        transform="scale(0.78)"
                        :fill="FILLED.has(themes[u.unit]) ? sideColour(u.side) : 'none'"
                        fill-opacity="0.35"
                        :stroke="sideColour(u.side)"
                        stroke-width="1.8"
                        stroke-linejoin="round"
                        stroke-linecap="round"
                    />
                    <text v-else y="5" text-anchor="middle" class="text-[13px] font-bold" :style="{ fill: sideColour(u.side) }">{{
                        u.unit[0].toUpperCase()
                    }}</text>
                </template>
            </g>
            <!-- stars, bars and status badges above every figure, so a unit in front never hides another's -->
            <g
                v-for="u in living"
                :key="`over-${u.id}`"
                class="pointer-events-none"
                :transform="`translate(${pos(u).x}, ${pos(u).y})`"
                :data-over="u.id"
            >
                <!-- the star level above the unit, on a dark pill, bronze / silver / gold as autobattlers show it -->
                <g :transform="`translate(0, ${starY(u.unit)})`" data-testid="unit-stars" :data-star="u.star">
                    <rect
                        :x="-(5 + 5.5 * u.star)"
                        y="-7"
                        :width="10 + 11 * u.star"
                        height="11"
                        rx="3"
                        fill="#05080f"
                        fill-opacity="0.85"
                        :stroke="STAR_FILL[u.star]"
                        stroke-width="0.8"
                    />
                    <text y="2.6" text-anchor="middle" class="text-[10px] font-bold" :fill="STAR_FILL[u.star]">{{ '★'.repeat(u.star) }}</text>
                </g>
                <g v-if="bars" data-testid="unit-bars">
                    <rect x="-18.5" y="19.5" width="37" height="7" rx="1" fill="#05080f" stroke="#334155" stroke-width="0.8" />
                    <rect x="-17.5" y="20.5" :width="35 * Math.max(0, u.hp / u.maxHp)" height="5" :fill="healthColour(u.hp / u.maxHp)" />
                    <rect v-if="u.ward > 0" x="-17.5" y="20.5" :width="Math.min(35, (35 * u.ward) / u.maxHp)" height="2.2" fill="#7dd3fc" />
                    <template v-if="u.maxEnergy > 0">
                        <rect x="-18.5" y="27.5" width="37" height="5" rx="1" fill="#05080f" stroke="#334155" stroke-width="0.8" />
                        <rect
                            x="-17.5"
                            y="28.5"
                            :width="35 * Math.min(1, u.energy / u.maxEnergy)"
                            height="3"
                            :fill="u.energy >= u.maxEnergy ? '#fbbf24' : '#60a5fa'"
                            :data-ready="u.energy >= u.maxEnergy"
                        />
                    </template>
                    <g v-for="b in badges(u)" :key="b.k" :transform="`translate(${b.x}, ${starY(u.unit) - 11})`" :data-status="b.k">
                        <circle r="4.6" :fill="b.fill" stroke="#05080f" stroke-width="0.8" />
                        <text y="2.2" text-anchor="middle" class="text-[6.5px] font-bold" fill="#05080f">{{ b.letter }}</text>
                    </g>
                </g>
            </g>
            <g class="pointer-events-none">
                <text
                    v-for="f in floaterPoints"
                    :key="f.key"
                    :x="f.x"
                    :y="f.y"
                    text-anchor="middle"
                    class="hud-num"
                    :opacity="1 - f.age * f.age"
                    :style="{
                        fill: FLOATER_FILL[f.kind],
                        fontSize: f.crit ? '20px' : '12px',
                        fontWeight: 700,
                        paintOrder: 'stroke',
                        stroke: '#05080f',
                        strokeWidth: '3px',
                    }"
                    >{{ f.text }}</text
                >
            </g>
        </template>
    </HexCanvas>
</template>
