<script setup lang="ts">
import SpriteFigure from '@/components/game/SpriteFigure.vue';
import { nearestAim, SPRITE_FRAMES, spriteArt, structureArt, terrainArt, unitIcon, unitSpriteArt, type SpriteSheet } from '@/lib/art';
import { boardBounds, hexCenter, hexPoints, parseKey } from '@/lib/hex';
import type { SiegeState, SiegeWave } from '@/types/siege';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    siege: SiegeState;
    selected: string | null;
    /** the selected barricade edge ('a|b'), if one */
    edge?: string | null;
    /** show the edges round the selected tile, bold, so one can be picked for a barricade */
    picking?: boolean;
    /** the wave being replayed, and how far into it (in ticks); null when nobody is walking */
    replay: SiegeWave | null;
    tick: number;
}>();
const emit = defineEmits<{ pick: [hex: string]; edge: [a: string, b: string] }>();

const SIZE = 24;
const TERRAIN_FILL: Record<string, string> = {
    plain: '#1e293b',
    forest: '#14532d',
    reactor_core: '#854d0e',
    comms_array: '#1e3a8a',
    energy_well: '#155e75',
    mountain: '#44403c',
};
/** the shooters without art of their own are told apart by colour (and by their letter) */
const SHOOTER_FILL: Record<string, string> = { tower: '#0e7490', frost: '#38bdf8', mortar: '#9a3412', arc: '#a21caf', post: '#be123c' };
const LETTER: Record<string, string> = { frost: 'F', mortar: 'M', arc: 'A', post: 'P' };
const at = (key: string) => {
    const { q, r } = parseKey(key);
    return hexCenter(q, r, SIZE);
};
const cells = computed(() => props.siege.board.tiles.map((t) => ({ ...t, ...parseKey(t.hex), c: at(t.hex) })));
const box = computed(() => boardBounds(cells.value, SIZE));
const spawns = computed(() => new Set(props.siege.board.spawns));
/** the corners the next wave comes in at, lit up (and the ones the wave after will use, fainter) */
const coming = computed(() => new Set((props.replay ? [] : (props.siege.next?.lanes ?? [])).map((l) => props.siege.board.spawns[l])));
const comingLater = computed(() => new Set((props.replay ? [] : (props.siege.next?.after?.lanes ?? [])).map((l) => props.siege.board.spawns[l])));
/** the line along the edge between two neighbouring tiles ("a|b") */
const segment = (edge: string) => {
    const [a, b] = edge.split('|').map(at);
    const mx = (a.x + b.x) / 2;
    const my = (a.y + b.y) / 2;
    const len = Math.hypot(b.x - a.x, b.y - a.y);
    const px = (-(b.y - a.y) / len) * (SIZE / 2);
    const py = ((b.x - a.x) / len) * (SIZE / 2);
    return { x1: mx - px, y1: my - py, x2: mx + px, y2: my + py };
};
const walls = computed(() => props.siege.board.walls.map(segment));
const tileKeys = computed(() => new Set(props.siege.board.tiles.map((t) => t.hex)));
const edgeKey = (a: string, b: string) => (a <= b ? `${a}|${b}` : `${b}|${a}`);
const DIRS = [
    [1, 0],
    [1, -1],
    [0, -1],
    [-1, 0],
    [-1, 1],
    [0, 1],
];
/** barricades broken down so far in the replay: gone from the board from that tick on */
const brokenNow = computed(() => new Set((props.replay?.broken ?? []).filter((b) => b[0] <= props.tick).map((b) => b[1])));
const barricades = computed(() => {
    const all = new Set(props.siege.barricades.map((b) => b.edge));
    // the page holds the state after the wave, so the barricades it lost are put back until they break in the replay
    for (const e of props.replay?.wrecked ?? []) all.add(e);
    return [...all].filter((e) => !brokenNow.value.has(e)).map((e) => ({ edge: e, ...segment(e), chosen: e === props.edge }));
});
/** the edges round the selected tile where a barricade could go: shown so they can be picked */
const openEdges = computed(() => {
    if (!props.selected || props.replay || !(props.picking || props.edge)) return [];
    const { q, r } = parseKey(props.selected);
    const standing = new Set(props.siege.barricades.map((b) => b.edge));
    const mapWalls = new Set(props.siege.board.walls);
    return DIRS.map(([dq, dr]) => `${q + dq},${r + dr}`)
        .filter((n) => tileKeys.value.has(n))
        .map((n) => ({ a: props.selected as string, b: n, edge: edgeKey(props.selected as string, n) }))
        .filter((e) => !standing.has(e.edge) && !mapWalls.has(e.edge))
        .map((e) => ({ ...e, ...segment(e.edge), chosen: e.edge === props.edge }));
});
const paths = computed(() =>
    props.replay
        ? []
        : (props.siege.next?.paths ?? []).map((p) =>
              p
                  .map((k) => at(k))
                  .map((c) => `${c.x},${c.y}`)
                  .join(' '),
          ),
);
const structures = computed(() => props.siege.structures.map((s) => ({ ...s, c: at(s.hex), art: structureArt(s.kind) })));
const champ = computed(() =>
    props.siege.champion_hex ? { c: at(props.siege.champion_hex), hex: props.siege.champion_hex, art: spriteArt(props.siege.champion.id) } : null,
);
/** the other defender's Champion, in a co-op siege */
const partner = computed(() =>
    props.siege.partner?.hex ? { c: at(props.siege.partner.hex), hex: props.siege.partner.hex, art: spriteArt(props.siege.partner.id) } : null,
);

// the figures breathe and walk on a 10 fps clock of their own (still with reduced motion); a Champion's attack frames come from the replay
const SPRITE = SIZE * 3.4;
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const beat = ref(0);
let clock: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    if (!reducedMotion) clock = setInterval(() => beat.value++, 100);
});
onBeforeUnmount(() => clock && clearInterval(clock));
/** the way a figure faces: the nearest drawn direction to a step, mirrored for the left */
const heading = (dx: number, dy: number) => ({ key: nearestAim((Math.atan2(dy, Math.abs(dx)) * 180) / Math.PI), flip: (dx < 0 ? -1 : 1) as 1 | -1 });
/** a walker's sheet: its walk while it is crossing between tiles, its stance otherwise, turned the way it faces when it has the turned loops */
const walkSheet = (w: { art?: { turned: string[] }; sliding: boolean; face: { key: string } }): SpriteSheet => {
    const turned = w.art?.turned ?? [];
    const action = w.sliding && turned.includes('move') ? 'move' : 'idle';
    return (turned.length ? `${action}-${w.face.key}` : action) as SpriteSheet;
};
const SIDE = '#fb7185';
const PARTNER = '#e879f9';
const CHAMPION = '#fbbf24';

// the replay: where each walker is at this tick (sliding between tiles), its health, and the shots just fired
const walkers = computed(() => {
    const w = props.replay;
    if (!w) return [];
    const t = props.tick;
    // health as of now: every shot and every mending so far, in the order they happened
    const hp = new Map<number, number>();
    const changes: [number, number, number][] = [...w.shots.map((s) => [s[0], s[2], s[3]] as [number, number, number]), ...(w.heals ?? [])];
    changes.sort((x, y) => x[0] - y[0]);
    for (const c of changes) {
        if (c[0] > t) break;
        hp.set(c[1], c[2]);
    }
    return w.enemies
        .filter((e) => e.steps[0][0] <= t && (e.end === null || e.end[0] > t))
        .map((e) => {
            let i = 0;
            while (i + 1 < e.steps.length && e.steps[i + 1][0] <= t) i++;
            const here = at(e.steps[i][1]);
            const next = e.steps[i + 1];
            let { x, y } = here;
            // facing: towards the next tile, or the way it last came when it has nowhere left to go
            const ahead = next ? at(next[1]) : null;
            const behind = i > 0 ? at(e.steps[i - 1][1]) : null;
            const face = ahead
                ? heading(ahead.x - here.x, ahead.y - here.y)
                : behind
                  ? heading(here.x - behind.x, here.y - behind.y)
                  : heading(-here.x, -here.y);
            let sliding = false;
            if (next) {
                // slide toward the next tile over the last few ticks before the step
                const span = Math.min(6, next[0] - e.steps[i][0]);
                const f = Math.max(0, 1 - (next[0] - t) / span);
                const there = at(next[1]);
                x += (there.x - x) * f;
                y += (there.y - y) * f;
                sliding = f > 0;
            }
            return {
                id: e.id,
                unit: e.unit,
                boss: e.boss,
                x,
                y,
                hp: (hp.get(e.id) ?? e.hp) / e.hp,
                icon: unitIcon(e.unit),
                art: unitSpriteArt(e.unit),
                face,
                sliding,
            };
        });
});
const shots = computed(() => {
    const w = props.replay;
    if (!w) return [];
    const where = new Map(walkers.value.map((k) => [k.id, k]));
    return w.shots
        .filter((s) => s[0] <= props.tick && s[0] > props.tick - 3)
        .map((s) => ({ from: at(s[1]), to: where.get(s[2]) }))
        .filter((s) => s.to);
});
/**
 * The Champion's own sprite: attacking while it keeps shooting (one unbroken swing of the attack sheet, however fast the shots come, not a
 * restart at each shot), turned towards the walker it last shot; standing otherwise. It only turns to face the other way when the target
 * is clearly on that side, so it does not flip back and forth between targets straight above and below it.
 */
const facings = new Map<string, 1 | -1>();
type Figure = { c: { x: number; y: number }; hex: string };
const frameFor = (c: Figure | null): { sheet: SpriteSheet; frame: number; flip: 1 | -1 } => {
    let facing = facings.get(c?.hex ?? '') ?? 1;
    const w = props.replay;
    if (c && w) {
        const mine = w.shots.filter((s) => s[1] === c.hex && s[0] <= props.tick).map((s) => s[0]);
        const lastAt = mine.length ? mine[mine.length - 1] : -99;
        if (props.tick - lastAt < 8) {
            // the burst this shot belongs to: back while each shot follows the one before within the swing
            let first = mine.length - 1;
            while (first > 0 && mine[first] - mine[first - 1] < 8) first--;
            const shot = [...w.shots].reverse().find((s) => s[1] === c.hex && s[0] === lastAt);
            const target = shot && walkers.value.find((k) => k.id === shot[2]);
            if (target) {
                const dx = target.x - c.c.x;
                if (Math.abs(dx) > SIZE * 0.5) facing = dx < 0 ? -1 : 1;
                facings.set(c.hex, facing);
                const f = heading(Math.abs(dx) * facing, target.y - c.c.y);
                return { sheet: `attack-${f.key}`, frame: (props.tick - mine[first]) % SPRITE_FRAMES.attack, flip: facing };
            }
        }
    }
    return { sheet: 'idle', frame: beat.value % SPRITE_FRAMES.idle, flip: facing };
};
const championFrame = computed(() => frameFor(champ.value));
const partnerFrame = computed(() => frameFor(partner.value));
/** the rings of the Champions' abilities, for a moment after they go off */
const abilityRings = computed(() =>
    (props.replay?.abilities ?? (props.replay?.ability ? [props.replay.ability] : []))
        .filter((a) => props.tick >= a[0] && props.tick <= a[0] + 10)
        .map((a) => {
            const f = (props.tick - a[0]) / 10;
            const c = at(a[3] ?? props.siege.champion_hex ?? '0,0');
            return { x: c.x, y: c.y, r: SIZE * 1.75 * a[2] * (0.5 + f / 2), o: 0.7 * (1 - f) };
        }),
);
const blasts = computed(() => (props.replay?.mines ?? []).filter((m) => m[0] <= props.tick && m[0] > props.tick - 6).map((m) => at(m[1])));
</script>

<template>
    <svg
        :viewBox="`${box.x} ${box.y} ${box.w} ${box.h}`"
        class="mx-auto h-auto w-full select-none"
        :style="{ maxHeight: 'calc(100vh - 10rem)' }"
        role="group"
        aria-label="The Siege board"
        data-testid="siege-board"
    >
        <defs>
            <clipPath id="siege-hex"><polygon :points="hexPoints(SIZE)" /></clipPath>
        </defs>
        <g
            v-for="c in cells"
            :key="c.hex"
            :transform="`translate(${c.c.x},${c.c.y})`"
            :data-hex="c.hex"
            class="cursor-pointer"
            @click="emit('pick', c.hex)"
        >
            <polygon :points="hexPoints(SIZE - 0.6)" :fill="TERRAIN_FILL[c.terrain] ?? '#1e293b'" />
            <image
                v-if="terrainArt(c.terrain)"
                :href="terrainArt(c.terrain)"
                :x="-SIZE"
                :y="-SIZE"
                :width="SIZE * 2"
                :height="SIZE * 2"
                clip-path="url(#siege-hex)"
                opacity="0.55"
                preserveAspectRatio="xMidYMid slice"
            />
            <polygon
                :points="hexPoints(SIZE - 1.5)"
                fill="none"
                :stroke="
                    c.hex === selected
                        ? '#fbbf24'
                        : coming.has(c.hex)
                          ? '#fb7185'
                          : comingLater.has(c.hex)
                            ? '#fda4af'
                            : spawns.has(c.hex)
                              ? '#9f1239'
                              : '#334155'
                "
                :stroke-width="c.hex === selected ? 2.5 : coming.has(c.hex) ? 4 : comingLater.has(c.hex) ? 2.5 : spawns.has(c.hex) ? 1.5 : 0.8"
                :stroke-dasharray="comingLater.has(c.hex) && !coming.has(c.hex) ? '4 3' : undefined"
            />
        </g>
        <line v-for="(w, i) in walls" :key="`w${i}`" v-bind="w" stroke="#cbd5e1" stroke-width="3" stroke-linecap="round" pointer-events="none" />
        <line
            v-for="b in barricades"
            :key="`bar${b.edge}`"
            :x1="b.x1"
            :y1="b.y1"
            :x2="b.x2"
            :y2="b.y2"
            :stroke="b.chosen ? '#fde68a' : '#f59e0b'"
            stroke-width="5"
            stroke-linecap="round"
            class="cursor-pointer"
            :data-barricade="b.edge"
            @click.stop="emit('edge', ...(b.edge.split('|') as [string, string]))"
        />
        <g v-for="e in openEdges" :key="`oe${e.edge}`" class="cursor-pointer" :data-edge="e.edge" @click.stop="emit('edge', e.a, e.b)">
            <line :x1="e.x1" :y1="e.y1" :x2="e.x2" :y2="e.y2" stroke="transparent" stroke-width="11" stroke-linecap="round" />
            <line
                :x1="e.x1"
                :y1="e.y1"
                :x2="e.x2"
                :y2="e.y2"
                :stroke="e.chosen ? '#fde68a' : '#f59e0b'"
                :stroke-width="e.chosen ? 6 : 5"
                stroke-dasharray="4 3"
                stroke-linecap="round"
                :opacity="e.chosen ? 1 : 0.9"
            />
        </g>
        <polyline
            v-for="(p, i) in paths"
            :key="`p${i}`"
            :points="p"
            fill="none"
            stroke="#fb7185"
            stroke-width="2"
            stroke-dasharray="4 4"
            opacity="0.8"
            pointer-events="none"
            data-testid="siege-path"
        />
        <g v-for="s in structures" :key="s.hex" :transform="`translate(${s.c.x},${s.c.y})`" pointer-events="none" :data-structure="s.kind">
            <image v-if="s.art && s.kind !== 'mine'" :href="s.art" :x="-SIZE * 0.8" :y="-SIZE * 0.8" :width="SIZE * 1.6" :height="SIZE * 1.6" />
            <circle v-else-if="s.kind === 'mine'" r="7" fill="#7f1d1d" stroke="#fca5a5" stroke-width="1.5" />
            <polygon v-else :points="hexPoints(SIZE * 0.6)" :fill="SHOOTER_FILL[s.kind] ?? '#a16207'" stroke="#e2e8f0" />
            <text v-if="LETTER[s.kind] && !s.art" text-anchor="middle" dy="4" font-size="13" font-weight="700" fill="#0f172a">
                {{ LETTER[s.kind] }}
            </text>
            <text v-if="s.level > 1" x="12" y="18" font-size="10" fill="#fde68a" font-weight="700">{{ '★'.repeat(s.level - 1) }}</text>
        </g>
        <g v-if="champ" :transform="`translate(${champ.c.x},${champ.c.y})`" pointer-events="none" data-testid="siege-champion">
            <template v-if="champ.art">
                <ellipse
                    :cy="SIZE * 0.35"
                    :rx="SIZE * 0.45"
                    :ry="SIZE * 0.18"
                    fill="#05080f"
                    fill-opacity="0.75"
                    :stroke="CHAMPION"
                    stroke-width="2"
                />
                <g :transform="`translate(0 ${SIZE * 0.35})`">
                    <SpriteFigure
                        :art="champ.art"
                        :sheet="championFrame.sheet"
                        :frame="championFrame.frame"
                        :flip="championFrame.flip"
                        :colour="CHAMPION"
                        :size="SPRITE"
                    />
                </g>
            </template>
            <template v-else>
                <circle r="17" fill="#0f172a" :stroke="CHAMPION" stroke-width="2" />
                <text text-anchor="middle" dy="5" font-size="14" fill="#fde68a">{{ siege.champion.name[0] }}</text>
            </template>
        </g>
        <g v-if="partner" :transform="`translate(${partner.c.x},${partner.c.y})`" pointer-events="none" data-testid="siege-partner">
            <template v-if="partner.art">
                <ellipse
                    :cy="SIZE * 0.35"
                    :rx="SIZE * 0.45"
                    :ry="SIZE * 0.18"
                    fill="#05080f"
                    fill-opacity="0.75"
                    :stroke="PARTNER"
                    stroke-width="2"
                />
                <g :transform="`translate(0 ${SIZE * 0.35})`">
                    <SpriteFigure
                        :art="partner.art"
                        :sheet="partnerFrame.sheet"
                        :frame="partnerFrame.frame"
                        :flip="partnerFrame.flip"
                        :colour="PARTNER"
                        :size="SPRITE"
                    />
                </g>
            </template>
            <template v-else>
                <circle r="17" fill="#0f172a" :stroke="PARTNER" stroke-width="2" />
                <text text-anchor="middle" dy="5" font-size="14" fill="#fde68a">{{ siege.partner!.name[0] }}</text>
            </template>
        </g>
        <circle
            v-for="(ring, ri) in abilityRings"
            :key="`ring${ri}`"
            :cx="ring.x"
            :cy="ring.y"
            :r="ring.r"
            fill="#fbbf24"
            :fill-opacity="ring.o * 0.35"
            stroke="#fde68a"
            stroke-width="3"
            :stroke-opacity="ring.o"
            pointer-events="none"
            data-testid="siege-ability-ring"
        />
        <g pointer-events="none">
            <line
                v-for="(s, i) in shots"
                :key="`s${i}`"
                :x1="s.from.x"
                :y1="s.from.y"
                :x2="s.to!.x"
                :y2="s.to!.y"
                stroke="#fde047"
                stroke-width="1.5"
                opacity="0.85"
            />
            <circle v-for="(b, i) in blasts" :key="`b${i}`" :cx="b.x" :cy="b.y" r="18" fill="#f97316" opacity="0.5" />
            <g v-for="w in walkers" :key="`e${w.id}`" :transform="`translate(${w.x},${w.y})`" data-testid="siege-enemy">
                <template v-if="w.art">
                    <ellipse
                        :cy="SIZE * 0.35"
                        :rx="SIZE * 0.42 * (w.art.scale ?? 1)"
                        :ry="SIZE * 0.17 * (w.art.scale ?? 1)"
                        fill="#05080f"
                        fill-opacity="0.75"
                        :stroke="SIDE"
                        stroke-width="1.6"
                    />
                    <g :transform="`translate(0 ${SIZE * 0.35})`">
                        <SpriteFigure
                            :art="w.art"
                            :sheet="walkSheet(w)"
                            :frame="(beat + w.id * 3) % 8"
                            :flip="w.face.flip"
                            :colour="SIDE"
                            :size="SPRITE"
                        />
                    </g>
                </template>
                <template v-else>
                    <circle :r="w.boss ? 13 : 9" :fill="w.boss ? '#9f1239' : '#4c0519'" stroke="#fda4af" stroke-width="1.2" />
                    <image
                        v-if="w.icon"
                        :href="w.icon"
                        :x="w.boss ? -9 : -6"
                        :y="w.boss ? -9 : -6"
                        :width="w.boss ? 18 : 12"
                        :height="w.boss ? 18 : 12"
                    />
                </template>
                <rect x="-10" :y="-SIZE * (w.art ? 1.45 * (w.art.scale ?? 1) : 0.6)" width="20" height="3" fill="#1e293b" />
                <rect x="-10" :y="-SIZE * (w.art ? 1.45 * (w.art.scale ?? 1) : 0.6)" :width="20 * Math.max(0, w.hp)" height="3" fill="#4ade80" />
            </g>
        </g>
    </svg>
</template>
