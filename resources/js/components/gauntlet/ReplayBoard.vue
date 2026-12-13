<script setup lang="ts">
import { SPRITE_FEET, SPRITE_FRAMES, terrainArt, unitIcon, unitSpriteArt, type SpriteAction } from '@/lib/art';
import { EMBLEMS, FILLED } from '@/lib/emblems';
import { hexCenter, hexPoints, parseKey, type HexCell } from '@/lib/hex';
import type { Floater, Strike, UnitState } from '@/lib/replay';
import { seatColour } from '@/types/game';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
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
/** Terrain art is clipped to the hex and sized to its bounding box, as on the Holdfast board. */
const TILE_W = 2 * (SIZE - 1.5);
const TILE_H = Math.sqrt(3) * (SIZE - 1.5);
const clipId = `rb-hex-${Math.random().toString(36).slice(2, 7)}`;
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

const strikeLines = computed(() =>
    props.strikes.flatMap((s) => {
        const from = byId.value[s.from];
        const to = byId.value[s.to];
        if (!from || !to) return [];
        const a = at(from.hex);
        const b = at(to.hex);
        return [{ key: s.key, x1: a.x, y1: a.y, x2: b.x, y2: b.y, cast: s.kind === 'cast', opacity: 1 - s.age, side: from.side }];
    }),
);
const floaterPoints = computed(() =>
    props.floaters.flatMap((f) => {
        const u = byId.value[f.id];
        if (!u) return [];
        const p = at(u.hex);
        return [{ ...f, x: p.x, y: p.y - 16 - f.age * 18 }];
    }),
);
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
// walk loops run on a clock (10 fps), and with reduced motion they stand still.
const sprite = (unit: string) => unitSpriteArt(unit);
const spriteSets = computed(() =>
    [...new Set(props.units.map((u) => u.unit))].flatMap((id) => {
        const sheets = unitSpriteArt(id);
        return sheets
            ? (Object.keys(SPRITE_FRAMES) as SpriteAction[]).map((a) => ({ id, action: a, href: sheets[a], frames: SPRITE_FRAMES[a] }))
            : [];
    }),
);
const SPRITE = 96;
const SPRITE_FOOT_Y = 12;
const SPRITE_BOX = { x: -SPRITE / 2, y: SPRITE_FOOT_Y - SPRITE * SPRITE_FEET, w: SPRITE, h: SPRITE };
const maskId = `rb-sp-${Math.random().toString(36).slice(2, 7)}`;
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const tick = ref(0);
const movingUntil = reactive<Record<number, number>>({});
const facing = reactive<Record<number, 1 | -1>>({});
const lastAt: Record<number, string> = {};
watch(
    () => props.units.map((u) => `${u.id}:${u.hex}`).join('|'),
    () => {
        for (const u of props.units) {
            const before = lastAt[u.id];
            if (before === undefined) facing[u.id] ??= at(u.hex).x > 0 ? -1 : 1;
            else if (before !== u.hex) {
                const dx = at(u.hex).x - at(before).x;
                if (dx !== 0) facing[u.id] = dx > 0 ? 1 : -1;
                if (props.glideMs > 0) movingUntil[u.id] = Date.now() + Math.max(props.glideMs, 200);
            }
            lastAt[u.id] = u.hex;
        }
    },
    { immediate: true },
);
// a unit turns to face whatever it strikes
watch(
    () => props.strikes.map((s) => s.key).join('|'),
    () => {
        for (const s of props.strikes) {
            const from = byId.value[s.from];
            const to = byId.value[s.to];
            if (!from || !to) continue;
            const dx = at(to.hex).x - at(from.hex).x;
            if (dx !== 0) facing[s.from] = dx > 0 ? 1 : -1;
        }
    },
);
function spriteFrame(u: UnitState): { action: SpriteAction; frame: number } {
    const strike = props.strikes.find((s) => s.from === u.id);
    if (strike) return { action: 'attack', frame: Math.min(SPRITE_FRAMES.attack - 1, Math.floor(strike.age * SPRITE_FRAMES.attack)) };
    const hurt = props.floaters.find((f) => f.id === u.id && f.kind === 'hurt' && f.age < 1 / 3);
    if (hurt) return { action: 'hit', frame: Math.min(SPRITE_FRAMES.hit - 1, Math.floor(hurt.age * 3 * SPRITE_FRAMES.hit)) };
    const loop = reducedMotion ? 0 : tick.value + u.id * 3;
    if ((movingUntil[u.id] ?? 0) > Date.now()) return { action: 'move', frame: loop % SPRITE_FRAMES.move };
    return { action: 'idle', frame: loop % SPRITE_FRAMES.idle };
}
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
onBeforeUnmount(() => clock && clearInterval(clock));
</script>

<template>
    <HexCanvas
        :cells="cells"
        :walls="walls"
        :size="SIZE"
        label="Fight"
        class="hud-glow"
        :is-actionable="(key: string) => highlight?.has(key) ?? false"
        :cell-label="(c: ArenaCell) => `Tile ${c.key}`"
        @hex="emit('hex', $event)"
    >
        <template #defs>
            <clipPath :id="clipId"><polygon :points="outline" /></clipPath>
            <mask
                v-for="sp in spriteSets"
                :id="`${maskId}-${sp.id}-${sp.action}`"
                :key="`${sp.id}-${sp.action}`"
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
            <g
                v-for="u in living"
                :key="u.id"
                :data-unit="u.id"
                :data-side="u.side"
                class="champion-token pointer-events-none"
                :style="{ transform: `translate(${at(u.hex).x}px, ${at(u.hex).y}px)`, transitionDuration: `${glideMs}ms` }"
            >
                <title>{{ u.unit }} ★{{ u.star }}: {{ u.hp }}/{{ u.maxHp }} health{{ statusLabel(u) }}</title>
                <template v-if="sprite(u.unit)">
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
                    <ellipse :cy="SPRITE_FOOT_Y" rx="15" ry="6" fill="#05080f" fill-opacity="0.75" :stroke="sideColour(u.side)" stroke-width="2.2" />
                    <g :transform="facing[u.id] === -1 ? 'scale(-1 1)' : undefined" data-testid="unit-sprite">
                        <svg
                            :x="SPRITE_BOX.x"
                            :y="SPRITE_BOX.y"
                            :width="SPRITE_BOX.w"
                            :height="SPRITE_BOX.h"
                            :viewBox="`${spriteFrame(u).frame} 0 1 1`"
                            :data-action="spriteFrame(u).action"
                            overflow="hidden"
                        >
                            <image
                                :href="sprite(u.unit)![spriteFrame(u).action]"
                                x="0"
                                y="0"
                                :width="SPRITE_FRAMES[spriteFrame(u).action]"
                                height="2"
                                preserveAspectRatio="none"
                            />
                            <rect
                                x="0"
                                y="0"
                                :width="SPRITE_FRAMES[spriteFrame(u).action]"
                                height="1"
                                :fill="sideColour(u.side)"
                                :mask="`url(#${maskId}-${u.unit}-${spriteFrame(u).action})`"
                            />
                        </svg>
                    </g>
                    <text :y="SPRITE_FOOT_Y + 2" x="21" text-anchor="middle" class="fill-amber-300 text-[9px]">{{ '★'.repeat(u.star) }}</text>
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
                    <text y="-19" text-anchor="middle" class="fill-amber-300 text-[9px]">{{ '★'.repeat(u.star) }}</text>
                </template>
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
                    <g v-for="b in badges(u)" :key="b.k" :transform="`translate(${b.x}, ${sprite(u.unit) ? -46 : -29})`" :data-status="b.k">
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
                        fontSize: f.crit ? '21px' : '15px',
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
