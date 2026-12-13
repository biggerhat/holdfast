<script setup lang="ts" generic="C extends HexCell">
/**
 * A hex board with nothing game-specific on it: the svg, its sizing, one clickable group per tile and the walls on
 * tile edges. A game fills it through slots:
 *
 *   #defs     extra <defs> (clip paths, gradients)
 *   #tile     everything drawn inside one tile, centred on (0, 0)
 *   #overlay  everything drawn above the tiles and walls, in board coordinates (tokens, paths, effects)
 *
 * Holdfast's own board is `HexBoard.vue`, built on this.
 */
import { wallArt } from '@/lib/art';
import { boardBounds, hexCenter, parseKey, type HexCell, type Point } from '@/lib/hex';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        cells: C[];
        /** walls on the edges between tiles, as 'a|b' hex keys */
        walls?: string[];
        /** hex size in svg units: the distance from a tile's centre to a corner */
        size?: number;
        /** tiles that can be chosen: they join the Tab order and answer to Enter and Space */
        isActionable?: (key: string) => boolean;
        /** the screen-reader name of an actionable tile */
        cellLabel?: (cell: C) => string;
        label?: string;
    }>(),
    { size: 34, label: 'Game board' },
);

const emit = defineEmits<{ hex: [key: string] }>();

defineSlots<{
    defs?: () => unknown;
    tile?: (props: { cell: C }) => unknown;
    overlay?: (props: { size: number; center: (q: number, r: number) => Point }) => unknown;
}>();

const bounds = computed(() => boardBounds(props.cells, props.size));
const viewBox = computed(() => `${bounds.value.x} ${bounds.value.y} ${bounds.value.w} ${bounds.value.h}`);

const placed = computed(() =>
    props.cells.map((c) => {
        const p = hexCenter(c.q, c.r, props.size);
        return { cell: c, x: p.x, y: p.y };
    }),
);

const center = (q: number, r: number): Point => hexCenter(q, r, props.size);
const wall = wallArt();

/** Each wall as a thick line along the shared edge of its two hexes. */
const wallLines = computed(() =>
    (props.walls ?? []).map((edge) => {
        const [a, b] = edge.split('|').map(parseKey);
        const ca = hexCenter(a.q, a.r, props.size);
        const cb = hexCenter(b.q, b.r, props.size);
        const dx = cb.x - ca.x;
        const dy = cb.y - ca.y;
        const len = Math.hypot(dx, dy) || 1;
        const mx = (ca.x + cb.x) / 2;
        const my = (ca.y + cb.y) / 2;
        const px = (-dy / len) * (props.size / 2);
        const py = (dx / len) * (props.size / 2);
        return { key: edge, x1: mx - px, y1: my - py, x2: mx + px, y2: my + py, mx, my, angle: (Math.atan2(py, px) * 180) / Math.PI };
    }),
);

const actionable = (key: string) => props.isActionable?.(key) ?? false;
</script>

<template>
    <svg :viewBox="viewBox" preserveAspectRatio="xMidYMid meet" class="block h-full w-full select-none" role="application" :aria-label="label">
        <defs>
            <slot name="defs" />
        </defs>
        <g
            v-for="p in placed"
            :key="p.cell.key"
            :data-hex="p.cell.key"
            :transform="`translate(${p.x} ${p.y})`"
            class="hex-cell cursor-pointer"
            :tabindex="actionable(p.cell.key) ? 0 : undefined"
            :role="actionable(p.cell.key) ? 'button' : undefined"
            :aria-label="actionable(p.cell.key) ? (cellLabel?.(p.cell) ?? `Tile ${p.cell.key}`) : undefined"
            @click="emit('hex', p.cell.key)"
            @keydown.enter.prevent="emit('hex', p.cell.key)"
            @keydown.space.prevent="emit('hex', p.cell.key)"
        >
            <slot name="tile" :cell="p.cell" />
        </g>

        <g v-if="wallLines.length" class="pointer-events-none" data-testid="walls" stroke-linecap="round">
            <template v-if="wall">
                <!-- the art is a segment seen from above, 4:1, its length running along x: centre it on the edge and turn it -->
                <image
                    v-for="w in wallLines"
                    :key="'wall' + w.key"
                    data-wall
                    :href="wall"
                    :x="-size * 0.64"
                    :y="-size * 0.16"
                    :width="size * 1.28"
                    :height="size * 0.32"
                    :transform="`translate(${w.mx} ${w.my}) rotate(${w.angle})`"
                />
            </template>
            <g v-for="w in wallLines" v-else :key="'wall' + w.key" data-wall>
                <line :x1="w.x1" :y1="w.y1" :x2="w.x2" :y2="w.y2" stroke="#0b1220" stroke-width="9" />
                <line
                    :x1="w.x1"
                    :y1="w.y1"
                    :x2="w.x2"
                    :y2="w.y2"
                    stroke="#e2c27d"
                    stroke-width="4.5"
                    style="filter: drop-shadow(0 0 3px #e2c27d88)"
                />
            </g>
        </g>

        <slot name="overlay" :size="size" :center="center" />
    </svg>
</template>
