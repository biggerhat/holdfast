<script setup lang="ts">
import SpriteFigure from '@/components/game/SpriteFigure.vue';
import { nearestAim, SPRITE_FRAMES, spriteArt, structureArt, terrainArt, unitIcon, unitSpriteArt, type SpriteSheet } from '@/lib/art';
import { siegeArt } from '@/lib/siegeArt';
import { boardBounds, hexCenter, hexPoints, parseKey } from '@/lib/hex';
import type { SiegeBoardData, SiegeEnemy, SiegeState, SiegeWave, StructureKind } from '@/types/siege';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    siege: SiegeState;
    /** the map: sent once with the page */
    board: SiegeBoardData;
    selected: string | null;
    /** the selected barricade edge ('a|b'), if one */
    edge?: string | null;
    /** show the edges round the selected tile, bold, so one can be picked for a barricade */
    picking?: boolean;
    /** the wave being replayed, and how far into it (in ticks); null when nobody is walking */
    replay: SiegeWave | null;
    /** the last wave fought (the towers a plant jammed show as quiet) */
    last?: SiegeWave | null;
    tick: number;
    /** what the enemy's reading of the board is drawn as: nothing, the routes each kind will take, or how costly each tile is to them */
    overlay?: 'off' | 'routes' | 'cost';
    /** the kind of walker the cost map is for */
    overlayKind?: string;
}>();
const emit = defineEmits<{ pick: [hex: string]; edge: [a: string, b: string] }>();
/** the zoom, for touch screens and big boards: 1 shows the whole board */
const scale = ref(1);
const centre = ref<{ x: number; y: number } | null>(null);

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
const SHOOTER_FILL: Record<string, string> = {
    tower: '#0e7490',
    frost: '#38bdf8',
    mortar: '#9a3412',
    arc: '#a21caf',
    post: '#be123c',
    oil: '#c2410c',
    moat: '#0369a1',
    depot: '#a16207',
};
const LETTER: Record<string, string> = { frost: 'F', mortar: 'M', arc: 'A', post: 'P', oil: 'O', moat: '≈' };
const ROUTE_COLOUR: Record<string, string> = {
    walk: '#fb7185',
    break: '#f97316',
    leap: '#c084fc',
    fly: '#38bdf8',
    ladder: '#fb7185',
    tunnel: '#fb7185',
    artillery: '#fb7185',
};
const at = (key: string) => {
    const { q, r } = parseKey(key);
    return hexCenter(q, r, SIZE);
};
const cells = computed(() => props.board.tiles.map((t) => ({ ...t, ...parseKey(t.hex), c: at(t.hex) })));
const fullBox = computed(() => boardBounds(cells.value, SIZE));
const box = computed(() => {
    const f = fullBox.value;
    if (scale.value <= 1) return f;
    const w = f.w / scale.value;
    const h = f.h / scale.value;
    const c = centre.value ?? { x: f.x + f.w / 2, y: f.y + f.h / 2 };
    return {
        x: Math.min(f.x + f.w - w, Math.max(f.x, c.x - w / 2)),
        y: Math.min(f.y + f.h - h, Math.max(f.y, c.y - h / 2)),
        w,
        h,
    };
});
const spawns = computed(() => new Set(props.board.spawns));
/** the corners the next wave comes in at, lit up (and the ones the wave after will use, fainter) */
const coming = computed(() => new Set((props.replay ? [] : (props.siege.next?.lanes ?? [])).map((l) => props.board.spawns[l])));
const comingLater = computed(() => new Set((props.replay ? [] : (props.siege.next?.after?.lanes ?? [])).map((l) => props.board.spawns[l])));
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
/** where a barricade's picture goes: the middle of the edge, turned to lie along it */
const along = (edge: string) => {
    const g = segment(edge);

    return { mx: (g.x1 + g.x2) / 2, my: (g.y1 + g.y2) / 2, angle: (Math.atan2(g.y2 - g.y1, g.x2 - g.x1) * 180) / Math.PI };
};
const barricadeArt = structureArt('barricade');
const walls = computed(() => props.board.walls.map(segment));
const tileKeys = computed(() => new Set(props.board.tiles.map((t) => t.hex)));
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
    const known = new Map(props.siege.barricades.map((b) => [b.edge, b]));
    const all = new Set(known.keys());
    // the page holds the state after the wave, so the barricades it lost are put back until they break in the replay
    for (const e of props.replay?.wrecked ?? []) all.add(e);
    return [...all]
        .filter((e) => !brokenNow.value.has(e))
        .map((e) => {
            const b = known.get(e);
            return { edge: e, ...segment(e), ...along(e), chosen: e === props.edge, hp: b?.hp ?? 1, max_hp: b?.max_hp ?? 1, level: b?.level ?? 1 };
        });
});
/** the edges round the selected tile where a barricade could go: shown so they can be picked */
const openEdges = computed(() => {
    if (!props.selected || props.replay || !(props.picking || props.edge)) return [];
    const { q, r } = parseKey(props.selected);
    const standing = new Set(props.siege.barricades.map((b) => b.edge));
    const mapWalls = new Set(props.board.walls);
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
const champ = computed(() =>
    props.siege.champion_hex ? { c: at(props.siege.champion_hex), hex: props.siege.champion_hex, art: spriteArt(props.siege.champion.id) } : null,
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
// every sheet is its own image: load the ones this wave's units use before they first show, so a turn does not flash an empty frame
const preloaded = new Set<string>();
watch(
    () => props.replay,
    (w) => {
        for (const e of w?.enemies ?? []) {
            for (const href of Object.values(unitSpriteArt(e.unit)?.sheets ?? {})) {
                if (href && !preloaded.has(href)) {
                    preloaded.add(href);
                    new Image().src = href;
                }
            }
        }
    },
    { immediate: true },
);
/** the way a figure faces: the nearest drawn direction to a step, mirrored for the left */
const heading = (dx: number, dy: number) => ({ key: nearestAim((Math.atan2(dy, Math.abs(dx)) * 180) / Math.PI), flip: (dx < 0 ? -1 : 1) as 1 | -1 });
/** a walker's sheet: its walk while it is crossing between tiles, its stance otherwise, turned the way it faces when it has the turned loops */
const walkSheet = (w: { art?: { turned: string[] }; sliding: boolean; face: { key: string } }): SpriteSheet => {
    const turned = w.art?.turned ?? [];
    const action = w.sliding && turned.includes('move') ? 'move' : 'idle';
    return (turned.length ? `${action}-${w.face.key}` : action) as SpriteSheet;
};
const SIDE = '#fb7185';
/** the other defenders of a co-op siege each wear a colour of their own */
const PARTNER_COLOURS = ['#e879f9', '#34d399', '#fb923c', '#a78bfa', '#f472b6'];
const CHAMPION = '#fbbf24';

/**
 * Which way a walker faces on its i-th tile. A hex path zigzags, so one step says little (up-left, up-right, up-left would mirror the
 * sprite at every tile): the heading is the drift over a few steps either side. When that drift is nearly straight up or down the sprite
 * keeps the side it last had, found by looking back along the path, so the result depends only on the tile, not on how the replay is played.
 */
const driftAt = (e: SiegeEnemy, i: number) => {
    const from = at(e.steps[Math.max(0, i - 2)][1]);
    const to = at(e.steps[Math.min(e.steps.length - 1, i + 3)][1]);
    return { dx: to.x - from.x, dy: to.y - from.y };
};
const faceAt = (e: SiegeEnemy, i: number) => {
    const d = driftAt(e, i);
    let flip: 1 | -1 = 1;
    for (let j = i; j >= 0; j--) {
        const dx = j === i ? d.dx : driftAt(e, j).dx;
        if (Math.abs(dx) >= SIZE * 0.5) {
            flip = dx < 0 ? -1 : 1;
            break;
        }
    }
    if (d.dx === 0 && d.dy === 0) {
        const here = at(e.steps[i][1]);
        return heading(-here.x * flip, -here.y);
    }
    return { ...heading(Math.abs(d.dx) * flip, d.dy), flip };
};
/** a walker slides over this many ticks at most before a step (longer waits are spent standing where it is) */
const SLIDE_TICKS = 12;
/** where a replayed enemy is at a tick (sliding between tiles), and which way it faces */
const placeAt = (e: SiegeEnemy, t: number) => {
    let i = 0;
    while (i + 1 < e.steps.length && e.steps[i + 1][0] <= t) i++;
    const here = at(e.steps[i][1]);
    const next = e.steps[i + 1];
    let { x, y } = here;
    const face = faceAt(e, i);
    let sliding = false;
    if (next) {
        // slide toward the next tile over the last ticks before the step
        const span = Math.min(SLIDE_TICKS, next[0] - e.steps[i][0]);
        const f = Math.max(0, 1 - (next[0] - t) / span);
        const there = at(next[1]);
        x += (there.x - x) * f;
        y += (there.y - y) * f;
        sliding = f > 0;
    }
    return { x, y, face, sliding };
};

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
            const { x, y, face, sliding } = placeAt(e, t);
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
        .map((s) => {
            // a walker the shot killed is already gone from the board: the line still ends where it stood
            const enemy = where.has(s[2]) ? null : w.enemies.find((e) => e.id === s[2]);
            return { from: at(s[1]), to: where.get(s[2]) ?? (enemy ? placeAt(enemy, s[0]) : undefined) };
        })
        .filter((s) => s.to);
});
/**
 * The Champion's own sprite: one unbroken swing of the attack sheet while it keeps shooting, standing otherwise. Shots come every 8 to 10
 * ticks while a swing is 8 frames, so a pose that ended with the swing would drop to idle and restart between every pair of shots: the
 * Champion stays in its attack pose for `LINGER` ticks after a shot and any shot inside that belongs to the same burst. Frames are whole
 * numbers (the tick is fractional, and a fractional frame shows two blended). It turns to face the target of the burst's first shot and
 * keeps that aim for `HOLD_AIM` ticks, then follows the target of the latest shot, so it does not snap between the five aim sheets as
 * the shots go to walkers on different sides.
 */
const SWING = SPRITE_FRAMES.attack;
const LINGER = 10;
const HOLD_AIM = 24;
const facings = new Map<string, 1 | -1>();
type Figure = { c: { x: number; y: number }; hex: string };
const frameFor = (c: Figure | null): { sheet: SpriteSheet; frame: number; flip: 1 | -1 } => {
    let facing = facings.get(c?.hex ?? '') ?? 1;
    const w = props.replay;
    if (c && w) {
        const mine = w.shots.filter((s) => s[1] === c.hex && s[0] <= props.tick);
        const lastAt = mine.length ? mine[mine.length - 1][0] : -99;
        if (props.tick - lastAt < SWING + LINGER) {
            let first = mine.length - 1;
            while (first > 0 && mine[first][0] - mine[first - 1][0] < SWING + LINGER) first--;
            // the shot the aim follows: the burst's first, then the one at the start of each HOLD_AIM stretch of it
            const startAt = mine[first][0];
            const anchorAt = startAt + Math.floor((lastAt - startAt) / HOLD_AIM) * HOLD_AIM;
            let anchor = first;
            while (anchor + 1 < mine.length && mine[anchor + 1][0] <= anchorAt) anchor++;
            // aimed from where the target stood when the shot went off: a target that dies on that shot is gone from the walkers by now
            const enemy = w.enemies.find((e) => e.id === mine[anchor][2]);
            const target = enemy ? placeAt(enemy, mine[anchor][0]) : null;
            if (target) {
                const dx = target.x - c.c.x;
                if (Math.abs(dx) > SIZE * 0.5) facing = dx < 0 ? -1 : 1;
                facings.set(c.hex, facing);
                const f = heading(Math.abs(dx) * facing, target.y - c.c.y);
                return { sheet: `attack-${f.key}`, frame: Math.floor(props.tick - startAt) % SWING, flip: facing };
            }
        }
    }
    return { sheet: 'idle', frame: beat.value % SPRITE_FRAMES.idle, flip: facing };
};
const championFrame = computed(() => frameFor(champ.value));
/** the other defenders' Champions that stand on the board, drawn like yours */
const partners = computed(() =>
    props.siege.partners
        .filter((p) => p.hex)
        .map((p, i) => {
            const figure = { c: at(p.hex!), hex: p.hex!, art: spriteArt(p.id) };
            return { ...figure, seat: p.seat, name: p.name, colour: PARTNER_COLOURS[i % PARTNER_COLOURS.length], frame: frameFor(figure) };
        }),
);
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

// ---- zoom and pan: a pinch or the buttons zoom, a drag pans once zoomed; a drag never counts as a tap
const svgEl = ref<SVGSVGElement | null>(null);
const pointers = new Map<number, { x: number; y: number }>();
let pinch = 0;
let moved = 0;
let swallow = false;
const zoomTo = (next: number, about?: { x: number; y: number }) => {
    const f = fullBox.value;
    const was = box.value;
    const to = Math.min(3.2, Math.max(1, next));
    const c = about ?? { x: was.x + was.w / 2, y: was.y + was.h / 2 };
    scale.value = to;
    centre.value = to === 1 ? null : c;
    if (to === 1) centre.value = { x: f.x + f.w / 2, y: f.y + f.h / 2 };
};
const toBoard = (clientX: number, clientY: number) => {
    const r = svgEl.value!.getBoundingClientRect();
    const b = box.value;
    return { x: b.x + ((clientX - r.left) / r.width) * b.w, y: b.y + ((clientY - r.top) / r.height) * b.h };
};
const onDown = (e: PointerEvent) => {
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    moved = 0;
    swallow = false;
    if (pointers.size === 2) {
        const [a, b] = [...pointers.values()];
        pinch = Math.hypot(a.x - b.x, a.y - b.y);
    }
};
const onMove = (e: PointerEvent) => {
    const was = pointers.get(e.pointerId);
    if (!was) return;
    const now = { x: e.clientX, y: e.clientY };
    pointers.set(e.pointerId, now);
    if (pointers.size === 2) {
        const [a, b] = [...pointers.values()];
        const d = Math.hypot(a.x - b.x, a.y - b.y);
        if (pinch > 0 && Math.abs(d - pinch) > 2) {
            zoomTo(scale.value * (d / pinch), toBoard((a.x + b.x) / 2, (a.y + b.y) / 2));
            swallow = true;
        }
        pinch = d;
        return;
    }
    moved += Math.hypot(now.x - was.x, now.y - was.y);
    if (scale.value > 1 && moved > 6) {
        swallow = true;
        const r = svgEl.value!.getBoundingClientRect();
        const b = box.value;
        const c = centre.value ?? { x: b.x + b.w / 2, y: b.y + b.h / 2 };
        centre.value = { x: c.x - ((now.x - was.x) / r.width) * b.w, y: c.y - ((now.y - was.y) / r.height) * b.h };
    }
};
const onUp = (e: PointerEvent) => {
    pointers.delete(e.pointerId);
    if (pointers.size < 2) pinch = 0;
    if (swallow) setTimeout(() => (swallow = false), 120);
};
/** a tap that was really the end of a drag or a pinch is not a pick */
const onClickCapture = (e: MouseEvent) => {
    if (swallow) {
        e.stopPropagation();
        e.preventDefault();
    }
};
const onWheel = (e: WheelEvent) => {
    if (!e.ctrlKey && !e.metaKey) return;
    e.preventDefault();
    zoomTo(scale.value * (e.deltaY < 0 ? 1.2 : 1 / 1.2), toBoard(e.clientX, e.clientY));
};
/** zoom in on a tile (the page does this when something is picked on a small screen) */
const focusOn = (hex: string) => {
    if (scale.value < 1.6) scale.value = 1.8;
    centre.value = at(hex);
};
defineExpose({ focusOn, zoomTo, reset: () => zoomTo(1) });
const zoomed = computed(() => scale.value > 1);

// ---- what the enemy has in mind: the routes (and where each would breach) and the cost of every tile to it
const midOf = (edge: string) => {
    const g = segment(edge);
    return { x: (g.x1 + g.x2) / 2, y: (g.y1 + g.y2) / 2 };
};
const routes = computed(() =>
    props.replay
        ? []
        : (props.siege.next?.routes ?? []).map((r) => ({
              ...r,
              points: r.path
                  .map((k) => at(k))
                  .map((c) => `${c.x},${c.y}`)
                  .join(' '),
              colour: ROUTE_COLOUR[r.kind] ?? '#fb7185',
              mark: r.breach ? (r.breach.type === 'edge' ? midOf(r.breach.key) : at(r.breach.key)) : null,
          })),
);
/** the places the enemy means to break through, shown whatever the overlay (the warning before the wave) */
const breaches = computed(() => {
    const seen = new Map<string, { x: number; y: number; kinds: string[] }>();
    for (const r of routes.value) {
        if (!r.breach || !r.mark || r.kind === 'fly') continue;
        const k = r.breach.key;
        seen.set(k, { ...r.mark, kinds: [...(seen.get(k)?.kinds ?? []), r.kind] });
    }
    return [...seen.entries()].map(([key, v]) => ({ key, ...v }));
});
/** towers a plant held back: the ones that went quiet last wave (told to all), and the ones a plant has queued for the next (told to them) */
const silenced = computed(() => [
    ...(props.replay ? [] : (props.last?.jammed ?? [])).map((hex) => ({ hex, c: at(hex), queued: false })),
    ...(props.siege.lapse?.jammed ?? []).map((hex) => ({ hex, c: at(hex), queued: true })),
]);
const heat = computed(() => {
    if (props.overlay !== 'cost' || props.replay) return [];
    const f = props.siege.next?.flow?.[props.overlayKind ?? 'walk'] ?? Object.values(props.siege.next?.flow ?? {})[0];
    if (!f) return [];
    const vals = Object.values(f);
    const lo = Math.min(...vals);
    const hi = Math.max(...vals);
    return cells.value
        .filter((c) => f[c.hex] !== undefined && c.terrain !== 'mountain')
        .map((c) => ({ hex: c.hex, c: c.c, v: f[c.hex], t: (f[c.hex] - lo) / Math.max(1, hi - lo) }));
});
/** things to know before the wave: where a Tunneler will come up */
const warnings = computed(() =>
    props.replay ? [] : (props.siege.next?.special ?? []).filter((w) => w.tile).map((w) => ({ ...w, c: at(w.tile as string) })),
);
const rubble = computed(() =>
    (props.siege.rubble ?? []).map((r) => (r.key.includes('|') ? { ...r, edge: segment(r.key), c: null } : { ...r, edge: null, c: at(r.key) })),
);

// ---- the wave's wear, as it happens: each blow on a wall or tower, and what falls
const hpNow = (key: string, max: number, left: number): number => {
    const w = props.replay;
    if (!w) return left / max;
    let h: number | null = null;
    for (const s of w.smashes ?? []) {
        if (s[0] > props.tick) break;
        if (s[2] === key) h = s[3];
    }
    return h === null ? 1 : h / (w.max?.[key] ?? max);
};
const fallenAt = computed(() => new Map((props.replay?.fallen ?? []).map((f) => [f[1], f[0]])));
const gone = (key: string) => (fallenAt.value.get(key) ?? Infinity) <= props.tick;
/** the Champion id a seat plays: a Post is drawn as theirs */
const championOf = (seat: number): string | null =>
    seat === (props.siege.coop?.you ?? 1) ? props.siege.champion.id : (props.siege.partners.find((p) => p.seat === seat)?.id ?? null);
const standingNow = computed(() => {
    const out = props.siege.structures.map((s) => ({
        ...s,
        c: at(s.hex),
        art: siegeArt(s.kind, championOf(s.owner)),
        frac: hpNow(s.hex, s.max_hp, s.hp),
        shown: s.max_hp > 0 && (props.replay ? hpNow(s.hex, s.max_hp, s.hp) < 1 : s.hp < s.max_hp),
    }));
    // what fell in the wave is back on the board until the tick it falls
    for (const f of props.replay?.fallen ?? []) {
        if (f[2] !== 'barricade' && !out.some((s) => s.hex === f[1])) {
            out.push({
                hex: f[1],
                kind: f[2] as StructureKind,
                level: f[3],
                refund: 0,
                target: 'first',
                owner: 1,
                hp: 0,
                max_hp: 1,
                repair: 0,
                c: at(f[1]),
                art: siegeArt(f[2], championOf(props.siege.coop?.you ?? 1)),
                frac: hpNow(f[1], 1, 1),
                shown: true,
            });
        }
    }
    return out.filter((s) => !gone(s.hex));
});
const strikes = computed(() => {
    const w = props.replay;
    if (!w) return [];
    return (w.smashes ?? []).filter((m) => m[0] <= props.tick && m[0] > props.tick - 3).map((m) => (m[2].includes('|') ? midOf(m[2]) : at(m[2])));
});
const bridges = computed(() => (props.replay?.bridges ?? []).filter((b) => b[0] <= props.tick && b[0] + 80 > props.tick).map((b) => segment(b[1])));
const wallHp = (b: { edge: string; hp?: number; max_hp?: number }) => hpNow(b.edge, b.max_hp ?? 1, b.hp ?? 1);
const wallColour = (f: number) => (f > 0.66 ? '#f59e0b' : f > 0.33 ? '#ea580c' : '#dc2626');
</script>

<template>
    <div class="relative">
        <div class="absolute right-1 top-1 z-10 flex flex-col gap-1" role="group" aria-label="Zoom the board">
            <button type="button" class="zoom-btn" aria-label="Zoom in" data-testid="siege-zoom-in" @click="zoomTo(scale * 1.5)">+</button>
            <button
                type="button"
                class="zoom-btn"
                aria-label="Zoom out"
                data-testid="siege-zoom-out"
                :disabled="scale <= 1"
                @click="zoomTo(scale / 1.5)"
            >
                −
            </button>
            <button
                v-if="zoomed"
                type="button"
                class="zoom-btn text-xs"
                aria-label="Show the whole board"
                data-testid="siege-zoom-reset"
                @click="zoomTo(1)"
            >
                ⤢
            </button>
        </div>
        <svg
            ref="svgEl"
            :viewBox="`${box.x} ${box.y} ${box.w} ${box.h}`"
            class="mx-auto h-auto w-full select-none"
            :style="{ maxHeight: 'calc(100vh - 10rem)', touchAction: zoomed ? 'none' : 'manipulation' }"
            role="group"
            aria-label="The Siege board"
            data-testid="siege-board"
            @pointerdown="onDown"
            @pointermove="onMove"
            @pointerup="onUp"
            @pointercancel="onUp"
            @click.capture="onClickCapture"
            @wheel="onWheel"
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
            <g v-if="heat.length" pointer-events="none" data-testid="siege-heat">
                <g v-for="h in heat" :key="`h${h.hex}`" :transform="`translate(${h.c.x},${h.c.y})`">
                    <polygon :points="hexPoints(SIZE - 1)" :fill="`hsl(${160 - 160 * h.t} 85% 50%)`" :fill-opacity="0.18 + 0.42 * h.t" />
                    <text v-if="scale >= 1.7" text-anchor="middle" dy="3" font-size="8" fill="#f8fafc">{{ Math.round(h.v) }}</text>
                </g>
            </g>
            <g pointer-events="none">
                <template v-for="r in rubble" :key="`ru${r.key}`">
                    <g v-if="r.c" :transform="`translate(${r.c.x},${r.c.y})`" data-testid="siege-rubble">
                        <polygon :points="hexPoints(SIZE - 3)" fill="#44403c" fill-opacity="0.75" stroke="#a8a29e" stroke-dasharray="3 3" />
                        <text text-anchor="middle" dy="5" font-size="14" fill="#d6d3d1">▲</text>
                    </g>
                    <line v-else-if="r.edge" v-bind="r.edge" stroke="#a8a29e" stroke-width="3" stroke-dasharray="2 4" stroke-linecap="round" />
                </template>
            </g>
            <line v-for="(w, i) in walls" :key="`w${i}`" v-bind="w" stroke="#cbd5e1" stroke-width="3" stroke-linecap="round" pointer-events="none" />
            <g
                v-for="b in barricades"
                :key="`bar${b.edge}`"
                class="cursor-pointer"
                :data-barricade="b.edge"
                @click.stop="emit('edge', ...(b.edge.split('|') as [string, string]))"
            >
                <line :x1="b.x1" :y1="b.y1" :x2="b.x2" :y2="b.y2" stroke="transparent" stroke-width="16" stroke-linecap="round" />
                <image
                    v-if="barricadeArt"
                    :href="barricadeArt"
                    :x="-SIZE * 0.64"
                    :y="-SIZE * 0.16 - b.level"
                    :width="SIZE * 1.28"
                    :height="SIZE * 0.32 + b.level * 2"
                    :transform="`translate(${b.mx} ${b.my}) rotate(${b.angle})`"
                    :opacity="0.5 + 0.5 * Math.min(1, wallHp(b) * 1.4)"
                />
                <line
                    :x1="b.x1"
                    :y1="b.y1"
                    :x2="b.x2"
                    :y2="b.y2"
                    :stroke="b.chosen ? '#fde68a' : wallColour(wallHp(b))"
                    :stroke-width="barricadeArt ? (b.chosen ? 2 : 1.5) : 4 + b.level"
                    stroke-linecap="round"
                    :stroke-opacity="barricadeArt && !b.chosen && wallHp(b) >= 0.5 ? 0.35 : 1"
                    :stroke-dasharray="wallHp(b) < 0.5 ? '6 2' : undefined"
                />
            </g>
            <line
                v-for="(b, i) in bridges"
                :key="`br${i}`"
                v-bind="b"
                stroke="#fde68a"
                stroke-width="7"
                stroke-dasharray="3 2"
                stroke-linecap="round"
                pointer-events="none"
            />
            <g v-for="e in openEdges" :key="`oe${e.edge}`" class="cursor-pointer" :data-edge="e.edge" @click.stop="emit('edge', e.a, e.b)">
                <line :x1="e.x1" :y1="e.y1" :x2="e.x2" :y2="e.y2" stroke="transparent" stroke-width="18" stroke-linecap="round" />
                <line :x1="e.x1" :y1="e.y1" :x2="e.x2" :y2="e.y2" stroke="#020617" stroke-width="9" stroke-linecap="round" opacity="0.85" />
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
                v-show="overlay !== 'routes'"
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
            <g v-if="overlay === 'routes'" pointer-events="none" data-testid="siege-routes">
                <polyline
                    v-for="(r, i) in routes"
                    :key="`rt${i}`"
                    :points="r.points"
                    fill="none"
                    :stroke="r.colour"
                    stroke-width="2.4"
                    :stroke-dasharray="r.kind === 'break' ? '2 3' : r.kind === 'leap' ? '7 3' : '4 4'"
                    opacity="0.9"
                />
            </g>
            <g
                v-for="b in breaches"
                :key="`bz${b.key}`"
                :transform="`translate(${b.x},${b.y})`"
                class="cursor-pointer"
                data-testid="siege-breach"
                @click.stop="b.key.includes('|') ? emit('edge', ...(b.key.split('|') as [string, string])) : emit('pick', b.key)"
            >
                <title>They mean to break through here ({{ b.kinds.join(', ') }})</title>
                <circle r="12" fill="transparent" />
                <circle class="breach-pulse" r="7" fill="#be123c" stroke="#fecdd3" stroke-width="1.5" />
                <text text-anchor="middle" dy="3.5" font-size="10" font-weight="800" fill="#fff1f2">!</text>
            </g>
            <g
                v-for="(w, i) in warnings"
                :key="`wn${i}`"
                :transform="`translate(${w.c.x},${w.c.y})`"
                pointer-events="none"
                data-testid="siege-warning"
            >
                <polygon class="breach-pulse" :points="hexPoints(SIZE - 2)" fill="none" stroke="#c084fc" stroke-width="3" stroke-dasharray="4 3" />
                <text text-anchor="middle" dy="4" font-size="11" fill="#e9d5ff">{{ w.kind === 'tunnel' ? '⇧' : '◎' }}</text>
            </g>
            <g v-for="s in standingNow" :key="s.hex" :transform="`translate(${s.c.x},${s.c.y})`" pointer-events="none" :data-structure="s.kind">
                <polygon
                    v-if="s.kind === 'moat'"
                    :points="hexPoints(SIZE - 3)"
                    fill="#0369a1"
                    fill-opacity="0.45"
                    stroke="#38bdf8"
                    stroke-dasharray="3 2"
                />
                <image v-else-if="s.art && s.kind === 'mine'" :href="s.art" :x="-SIZE * 0.5" :y="-SIZE * 0.5" :width="SIZE" :height="SIZE" />
                <image v-else-if="s.art" :href="s.art" :x="-SIZE * 0.8" :y="-SIZE * 0.8" :width="SIZE * 1.6" :height="SIZE * 1.6" />
                <circle v-else-if="s.kind === 'mine'" r="7" fill="#7f1d1d" stroke="#fca5a5" stroke-width="1.5" />
                <polygon v-else :points="hexPoints(SIZE * 0.6)" :fill="SHOOTER_FILL[s.kind] ?? '#a16207'" stroke="#e2e8f0" />
                <text
                    v-if="LETTER[s.kind] && (!s.art || s.kind === 'moat')"
                    text-anchor="middle"
                    dy="4"
                    font-size="13"
                    font-weight="700"
                    fill="#0f172a"
                >
                    {{ LETTER[s.kind] }}
                </text>
                <text v-if="s.level > 1" x="12" y="18" font-size="10" fill="#fde68a" font-weight="700">{{ '★'.repeat(s.level - 1) }}</text>
                <g v-if="s.shown">
                    <rect x="-11" :y="SIZE * 0.62" width="22" height="3" fill="#1e293b" />
                    <rect x="-11" :y="SIZE * 0.62" :width="22 * Math.max(0, s.frac)" height="3" :fill="wallColour(s.frac)" />
                </g>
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
            <g
                v-for="p in partners"
                :key="`partner${p.seat}`"
                :transform="`translate(${p.c.x},${p.c.y})`"
                pointer-events="none"
                data-testid="siege-partner"
            >
                <template v-if="p.art">
                    <ellipse
                        :cy="SIZE * 0.35"
                        :rx="SIZE * 0.45"
                        :ry="SIZE * 0.18"
                        fill="#05080f"
                        fill-opacity="0.75"
                        :stroke="p.colour"
                        stroke-width="2"
                    />
                    <g :transform="`translate(0 ${SIZE * 0.35})`">
                        <SpriteFigure
                            :art="p.art"
                            :sheet="p.frame.sheet"
                            :frame="p.frame.frame"
                            :flip="p.frame.flip"
                            :colour="p.colour"
                            :size="SPRITE"
                        />
                    </g>
                </template>
                <template v-else>
                    <circle r="17" fill="#0f172a" :stroke="p.colour" stroke-width="2" />
                    <text text-anchor="middle" dy="5" font-size="14" fill="#fde68a">{{ p.name[0] }}</text>
                </template>
            </g>
            <g
                v-for="m in silenced"
                :key="`quiet${m.hex}${m.queued}`"
                :transform="`translate(${m.c.x + SIZE * 0.55},${m.c.y - SIZE * 0.55})`"
                pointer-events="none"
                data-testid="siege-quiet"
            >
                <title>{{ m.queued ? 'You have jammed this tower for the next wave' : 'This tower went quiet last wave' }}</title>
                <circle
                    r="7.5"
                    fill="#1c1017"
                    :stroke="m.queued ? '#fb7185' : '#fda4af'"
                    stroke-width="1.6"
                    :stroke-dasharray="m.queued ? '2 2' : undefined"
                />
                <line x1="-4" y1="4" x2="4" y2="-4" :stroke="m.queued ? '#fb7185' : '#fda4af'" stroke-width="1.8" stroke-linecap="round" />
                <path d="M-1 -4 L-3 0 L0 0 L-1 4" fill="none" :stroke="m.queued ? '#fb7185' : '#fda4af'" stroke-width="1.2" stroke-linejoin="round" />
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
                <circle v-for="(b, i) in strikes" :key="`k${i}`" :cx="b.x" :cy="b.y" r="9" fill="#fb7185" opacity="0.55" />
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
    </div>
</template>

<style scoped>
.zoom-btn {
    min-height: 2.5rem;
    min-width: 2.5rem;
    border-radius: 0.125rem;
    border: 1px solid #475569;
    background: rgb(2 6 23 / 0.85);
    color: #e2e8f0;
    font-size: 1.25rem;
    line-height: 1;
}
.zoom-btn:disabled {
    opacity: 0.4;
}
@keyframes siege-pulse {
    50% {
        opacity: 0.35;
    }
}
.breach-pulse {
    animation: siege-pulse 1.1s ease-in-out infinite;
}
@media (prefers-reduced-motion: reduce) {
    .breach-pulse {
        animation: none;
    }
}
</style>
