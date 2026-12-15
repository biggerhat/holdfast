<script setup lang="ts">
import SpriteFigure from '@/components/game/SpriteFigure.vue';
import {
    nearestAim,
    portraitArt,
    SPRITE_FRAMES,
    spriteArt,
    terrainArt,
    unitIcon,
    unitSpriteArt,
    type AimedSprite,
    type SpriteSheet,
} from '@/lib/art';
import { boardBounds, hexCenter, hexPoints, parseKey } from '@/lib/hex';
import { SEAT_COLOURS } from '@/types/game';
import type { BoardPiece, SkirmishBoardLayout, SkirmishLog } from '@/types/skirmish';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

const props = defineProps<{
    board: SkirmishBoardLayout;
    pieces: BoardPiece[];
    selected: number | null;
    /** tiles to light up: where the selected Champion can walk, hit or aim its ability */
    reach: string[];
    targets: string[];
    /** the last move, drawn as an arrow */
    lastMove: { from: string; to: string } | null;
    /** what happened lately, oldest first: the walks (with the tiles they crossed) and the hits, so the pieces can be shown doing them */
    log?: SkirmishLog[];
}>();
const emit = defineEmits<{ tile: [hex: string] }>();

const SIZE = 30;
const FILL: Record<string, string> = { plain: '#1e293b', forest: '#14532d', reactor_core: '#854d0e', mountain: '#44403c' };
const at = (key: string) => {
    const { q, r } = parseKey(key);
    return hexCenter(q, r, SIZE);
};
const cells = computed(() => props.board.tiles.map((t) => ({ ...t, ...parseKey(t.hex), c: at(t.hex) })));
const box = computed(() => boardBounds(cells.value, SIZE));
const reachSet = computed(() => new Set(props.reach));
const targetSet = computed(() => new Set(props.targets));
const walls = computed(() =>
    props.board.walls.map((w) => {
        const [a, b] = w.split('|').map(at);
        const mx = (a.x + b.x) / 2;
        const my = (a.y + b.y) / 2;
        const len = Math.hypot(b.x - a.x, b.y - a.y);
        const px = (-(b.y - a.y) / len) * (SIZE / 2);
        const py = ((b.x - a.x) / len) * (SIZE / 2);
        return { x1: mx - px, y1: my - py, x2: mx + px, y2: my + py };
    }),
);
// what is drawn where: a piece that walked goes tile by tile along the way it took (round walls and Mountains), not straight across
const STEP_MS = 150;
const SPRITE = SIZE * 2.8;
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const shown = reactive<Record<number, string>>({});
const facing = reactive<Record<number, 1 | -1>>({});
const walking = reactive<Record<number, boolean>>({});
const swinging = reactive<Record<number, { key: string; flip: 1 | -1; from: number }>>({});
const timers = new Set<ReturnType<typeof setTimeout>>();
const beat = ref(0);
let clock: ReturnType<typeof setInterval> | undefined;
let seenLog = -1;
const after = (ms: number, fn: () => void) => {
    const t = setTimeout(() => {
        timers.delete(t);
        fn();
    }, ms);
    timers.add(t);
};
const walk = (i: number, path: string[]) => {
    walking[i] = true;
    path.forEach((hex, n) =>
        after(STEP_MS * n, () => {
            const dx = at(hex).x - at(shown[i] ?? hex).x;
            if (Math.abs(dx) > 1) facing[i] = dx < 0 ? -1 : 1;
            shown[i] = hex;
            if (n === path.length - 1) walking[i] = false;
        }),
    );
};
watch(
    () => props.pieces.map((p) => `${p.i}:${p.hex}`).join(' '),
    () => {
        const log = props.log ?? [];
        for (const p of props.pieces) {
            if (p.hex === null) {
                delete shown[p.i];
                continue;
            }
            const was = shown[p.i];
            if (was === undefined || was === p.hex || reducedMotion) {
                shown[p.i] = p.hex;
                continue;
            }
            const mv = [...log].reverse().find((l) => l.kind === 'move' && l.piece === p.i && l.to === p.hex && l.from === was);
            if (mv?.path?.length) walk(p.i, mv.path);
            else shown[p.i] = p.hex; // a pull, a leap or a step it was not told of: there it is
        }
    },
    { immediate: true },
);
// a swing of the attack sheet towards the piece it hit, for every hit that is new in the log
watch(
    () => props.log?.[props.log.length - 1]?.n ?? 0,
    (latest) => {
        const fresh = (props.log ?? []).filter((l) => (l.n ?? 0) > seenLog);
        const first = seenLog < 0 || latest < seenLog;
        seenLog = latest;
        if (first) return;
        for (const l of fresh) {
            if (l.kind !== 'hit' || l.how === 'overload' || l.piece === undefined || l.victim === undefined || l.piece === l.victim || reducedMotion)
                continue;
            const a = props.pieces[l.piece];
            const v = props.pieces[l.victim];
            if (!a || !v) continue;
            const from = at(shown[l.piece] ?? a.hex ?? v.hex!);
            const to = at(v.hex ?? shown[l.victim] ?? a.hex!);
            const dx = to.x - from.x;
            const key = nearestAim((Math.atan2(to.y - from.y, Math.abs(dx)) * 180) / Math.PI);
            const flip = Math.abs(dx) > 1 ? (dx < 0 ? -1 : 1) : (facing[l.piece] ?? (a.seat === 1 ? 1 : -1));
            facing[l.piece] = flip;
            swinging[l.piece] = { key, flip, from: beat.value };
            after(900, () => delete swinging[l.piece!]);
        }
    },
    { immediate: true },
);
onMounted(() => {
    if (!reducedMotion) clock = setInterval(() => beat.value++, 100);
});
onBeforeUnmount(() => {
    if (clock) clearInterval(clock);
    timers.forEach(clearTimeout);
});
const figure = (p: BoardPiece, sprite: AimedSprite) => {
    const swing = swinging[p.i];
    const flip = swing?.flip ?? facing[p.i] ?? (p.seat === 1 ? 1 : -1);
    const sheet = (swing ? `attack-${swing.key}` : walking[p.i] ? 'move' : 'idle') as SpriteSheet;
    const frame = swing ? Math.min(SPRITE_FRAMES.attack - 1, beat.value - swing.from) : (beat.value + p.i * 3) % SPRITE_FRAMES.idle;
    return { art: sprite, sheet: sprite.sheets[sheet] ? sheet : ('idle' as SpriteSheet), frame, flip };
};
const tokens = computed(() =>
    props.pieces
        .filter((p) => p.hex !== null)
        .map((p) => {
            const sprite = p.kind === 'unit' ? unitSpriteArt(p.id) : spriteArt(p.id);
            return {
                ...p,
                c: at(shown[p.i] ?? p.hex!),
                fig: sprite ? figure(p, sprite) : null,
                art: p.kind === 'unit' ? undefined : portraitArt(p.id),
                icon: p.kind === 'unit' ? unitIcon(p.id) : undefined,
                colour: SEAT_COLOURS[p.seat - 1] ?? '#94a3b8',
            };
        }),
);
const arrow = computed(() => (props.lastMove ? { a: at(props.lastMove.from), b: at(props.lastMove.to) } : null));
</script>

<template>
    <svg
        :viewBox="`${box.x} ${box.y} ${box.w} ${box.h}`"
        class="mx-auto h-auto w-full select-none"
        :style="{ maxHeight: 'calc(100vh - 9rem)' }"
        role="group"
        aria-label="The Skirmish board"
        data-testid="skirmish-board"
    >
        <defs>
            <clipPath id="sk-hex"><polygon :points="hexPoints(SIZE)" /></clipPath>
            <clipPath id="sk-token"><circle r="21" /></clipPath>
            <marker id="sk-arrow" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse">
                <path d="M 0 0 L 10 5 L 0 10 z" fill="#94a3b8" />
            </marker>
        </defs>
        <g
            v-for="c in cells"
            :key="c.hex"
            :transform="`translate(${c.c.x},${c.c.y})`"
            :data-hex="c.hex"
            class="cursor-pointer"
            @click="emit('tile', c.hex)"
        >
            <polygon :points="hexPoints(SIZE - 0.6)" :fill="FILL[c.terrain] ?? '#1e293b'" />
            <image
                v-if="terrainArt(c.terrain)"
                :href="terrainArt(c.terrain)"
                :x="-SIZE"
                :y="-SIZE"
                :width="SIZE * 2"
                :height="SIZE * 2"
                clip-path="url(#sk-hex)"
                opacity="0.55"
                preserveAspectRatio="xMidYMid slice"
            />
            <polygon
                :points="hexPoints(SIZE - 2)"
                :fill="reachSet.has(c.hex) ? 'rgba(34,211,238,0.18)' : 'none'"
                :stroke="targetSet.has(c.hex) ? '#f43f5e' : reachSet.has(c.hex) ? '#22d3ee' : '#334155'"
                :stroke-width="targetSet.has(c.hex) ? 3 : reachSet.has(c.hex) ? 1.6 : 0.8"
                :data-reach="reachSet.has(c.hex) ? '1' : undefined"
                :data-target="targetSet.has(c.hex) ? '1' : undefined"
            />
        </g>
        <line v-for="(w, i) in walls" :key="`w${i}`" v-bind="w" stroke="#cbd5e1" stroke-width="3.5" stroke-linecap="round" pointer-events="none" />
        <line
            v-if="arrow"
            :x1="arrow.a.x"
            :y1="arrow.a.y"
            :x2="arrow.b.x"
            :y2="arrow.b.y"
            stroke="#94a3b8"
            stroke-width="2"
            stroke-dasharray="5 4"
            marker-end="url(#sk-arrow)"
            pointer-events="none"
        />
        <g
            v-for="t in tokens"
            :key="t.i"
            :transform="`translate(${t.c.x},${t.c.y})`"
            class="cursor-pointer transition-transform duration-150 ease-linear"
            :data-piece="t.i"
            :data-seat="t.seat"
            @click="emit('tile', t.hex!)"
        >
            <template v-if="t.fig">
                <polygon :points="hexPoints(SIZE - 2)" fill="transparent" />
                <ellipse
                    cy="12"
                    rx="17"
                    ry="7"
                    fill="#0f172a"
                    fill-opacity="0.55"
                    :stroke="t.i === selected ? '#fde047' : t.colour"
                    :stroke-width="t.i === selected ? 3.5 : 2.5"
                />
                <g :transform="`translate(0,12)`" :opacity="t.used_last ? 0.6 : 1" pointer-events="none">
                    <SpriteFigure :art="t.fig.art" :sheet="t.fig.sheet" :frame="t.fig.frame" :flip="t.fig.flip" :colour="t.colour" :size="SPRITE" />
                </g>
            </template>
            <template v-else>
                <circle r="23" fill="#0f172a" :stroke="t.i === selected ? '#fde047' : t.colour" :stroke-width="t.i === selected ? 4 : 3" />
                <image
                    v-if="t.art"
                    :href="t.art"
                    x="-21"
                    y="-25"
                    width="42"
                    height="49"
                    clip-path="url(#sk-token)"
                    :opacity="t.used_last ? 0.6 : 1"
                />
                <image v-else-if="t.icon" :href="t.icon" x="-14" y="-14" width="28" height="28" :opacity="t.used_last ? 0.6 : 1" />
                <text v-else text-anchor="middle" dy="6" font-size="16" fill="#e2e8f0">{{ t.name[0] }}</text>
            </template>
            <rect x="-20" y="24" width="40" height="5" rx="1" fill="#1e293b" />
            <rect x="-20" y="24" :width="(40 * t.hp) / t.max" height="5" rx="1" :fill="t.hp * 3 <= t.max ? '#f87171' : '#4ade80'" />
            <text x="22" y="-14" font-size="11" font-weight="700" fill="#f8fafc" stroke="#0f172a" stroke-width="3" paint-order="stroke">
                {{ t.hp }}
            </text>
            <text v-if="t.rooted" x="-26" y="-14" font-size="12" fill="#86efac">⌘</text>
        </g>
    </svg>
</template>
