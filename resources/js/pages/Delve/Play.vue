<script setup lang="ts">
import SpriteFigure from '@/components/game/SpriteFigure.vue';
import PlayerName from '@/components/site/PlayerName.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useLiveRoom } from '@/composables/useLiveRoom';
import { nearestAim, spriteArt, unitSpriteArt, type AimedSprite, type AimKey, type SpriteSheet } from '@/lib/art';
import { distance, hexCenter, hexPoints, parseKey, type Point } from '@/lib/hex';
import type { DelveEffect, DelveEvent, DelveExtra, DelveLayout, DelveNode, DelveState } from '@/types/delve';
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

defineOptions({ layout: SiteLayout });
const props = defineProps<{
    socket: { url: string | null; port: number };
    champions: { id: string; name: string; hp: number; speed: number; range: number; attack: number; base: string }[];
}>();

const SIZE = 30;
const COLOURS = ['#fbbf24', '#e879f9', '#34d399'];
const { status, error, seat, layout, state, extra, rtt, feed, join, send, leave } = useLiveRoom<DelveLayout, DelveState, DelveExtra, DelveEvent>(
    props.socket,
);

const name = ref('');
const champion = ref('warden');
const room = ref(new URLSearchParams(typeof location === 'undefined' ? '' : location.search).get('room') ?? 'main');
const start = () => join(name.value.trim(), room.value, { game: 'delve', champion: champion.value });
const showTree = ref(false);

const centre = (key: string) => {
    const { q, r } = parseKey(key);
    return hexCenter(q, r, SIZE);
};
const me = computed(() => state.value?.players[String(seat.value)] ?? null);
const tiles = computed(() => (layout.value?.tiles ?? []).map((key) => ({ key, c: centre(key) })));
const pillars = computed(() => (layout.value?.pillars ?? []).map((key) => ({ key, c: centre(key) })));
const doors = computed(() => new Set(state.value?.doors ?? []));
const doorTiles = computed(() => [...doors.value].map((key) => ({ key, c: centre(key) })));
const stairs = computed(() => (layout.value ? centre(layout.value.stairs_at) : null));

// Smooth walking: every figure (player or monster) glides to its new tile.
const drawn = reactive<Record<string, Point>>({});
const glide: Record<string, { from: Point; to: Point; t0: number; ms: number }> = {};
const clock = ref(0);
const heard = ref(0);
let raf = 0;
// What each figure is doing, for its sprite: which way it faces, and when it last struck or was struck (the sheets play from that moment).
interface Pose {
    flip: 1 | -1;
    aim?: AimKey;
    attack?: { start: number; aim: AimKey };
    hit?: number;
}
const poses: Record<string, Pose> = {};
const pose = (k: string): Pose => (poses[k] ??= { flip: 1 });
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const SPRITE = SIZE * 2.8;
/** Turn a figure towards a point and return the sheet direction for it (the sheets are drawn facing right and mirrored for the left). */
const faceTowards = (k: string, from: Point, to: Point): AimKey => {
    const dx = to.x - from.x;
    const dy = to.y - from.y;
    const p = pose(k);
    if (Math.abs(dx) > SIZE * 0.4) p.flip = dx < 0 ? -1 : 1;
    return nearestAim((Math.atan2(dy, Math.abs(dx)) * 180) / Math.PI);
};
const place = (k: string, hex: string, ms: number, now: number) => {
    const to = centre(hex);
    const here = drawn[k];
    if (here && (here.x !== to.x || here.y !== to.y)) pose(k).aim = faceTowards(k, here, to);
    if (!here) {
        drawn[k] = to;
        glide[k] = { from: to, to, t0: now, ms };
    } else if (glide[k].to.x !== to.x || glide[k].to.y !== to.y) glide[k] = { from: { ...here }, to, t0: now, ms };
};
watch(state, (s) => {
    if (!s) return;
    const now = performance.now();
    for (const [k, p] of Object.entries(s.players)) place(`p${k}`, p.hex, 220, now);
    for (const [k, m] of Object.entries(s.monsters)) place(`m${k}`, m.hex, 420, now);
    for (const k of Object.keys(drawn))
        if (!(k[0] === 'p' ? s.players[k.slice(1)] : s.monsters[k.slice(1)])) {
            delete drawn[k];
            delete poses[k];
        }
    heard.value = now;
});
const frame = () => {
    const now = performance.now();
    clock.value = now;
    for (const [k, g] of Object.entries(glide)) {
        if (!drawn[k]) continue;
        const f = Math.min(1, (now - g.t0) / g.ms);
        drawn[k] = { x: g.from.x + (g.to.x - g.from.x) * f, y: g.from.y + (g.to.y - g.from.y) * f };
    }
    raf = requestAnimationFrame(frame);
};
const tickNow = computed(() => (state.value ? state.value.tick + (clock.value - heard.value) / (layout.value?.tick_ms ?? 100) : 0));
onMounted(() => (raf = requestAnimationFrame(frame)));
onBeforeUnmount(() => cancelAnimationFrame(raf));

// The camera follows you.
const view = computed(() => {
    const at = drawn[`p${seat.value}`] ?? { x: 0, y: 0 };
    return `${at.x - 320} ${at.y - 220} 640 440`;
});

// Floating numbers from the events.
const floaters = ref<{ id: number; x: number; y: number; text: string; cls: string }[]>([]);
let nextFloater = 1;
const pop = (hex: string, text: string, cls: string) => {
    const c = centre(hex);
    const id = nextFloater++;
    floaters.value = [...floaters.value, { id, x: c.x, y: c.y - 18, text, cls }].slice(-24);
    setTimeout(() => (floaters.value = floaters.value.filter((f) => f.id !== id)), 900);
};
let lastFeed = 0;
watch(feed, (f) => {
    const s = state.value;
    for (const { at, event } of f) {
        if (at <= lastFeed || !s) continue;
        const now = performance.now();
        const strike = (from: string, toKey: string | null, toHex: string) => {
            const a = drawn[from];
            if (!a) return;
            pose(from).attack = { start: now, aim: faceTowards(from, a, toKey && drawn[toKey] ? drawn[toKey] : centre(toHex)) };
        };
        if (event.e === 'hit' && s.monsters[event.m]) {
            pop(s.monsters[event.m].hex, String(event.dmg), 'fill-amber-200');
            pose(`m${event.m}`).hit = now;
            if (event.seat > 0 && event.how !== 'ability') strike(`p${event.seat}`, `m${event.m}`, s.monsters[event.m].hex);
        }
        if (event.e === 'hurt' && s.players[event.seat]) {
            pop(s.players[event.seat].hex, `-${event.dmg}`, 'fill-rose-300');
            pose(`p${event.seat}`).hit = now;
            if (event.m !== null && s.monsters[event.m]) strike(`m${event.m}`, `p${event.seat}`, s.players[event.seat].hex);
        }
        if (event.e === 'cast') {
            pop(event.at, layout.value?.abilities[event.ability]?.name ?? '', 'fill-cyan-200');
            strike(`p${event.seat}`, null, event.at);
        }
    }
    lastFeed = f[f.length - 1]?.at ?? lastFeed;
});

/** The sheet and frame a figure shows now: its strike or wince when one is playing, else walking or standing, turned the way it last went. */
const figureFrame = (k: string, art: AimedSprite): { sheet: SpriteSheet; frame: number; flip: 1 | -1 } => {
    const p = pose(k);
    const now = clock.value;
    const step = (from: number) => (reducedMotion ? 0 : Math.floor((now - from) / 100));
    if (p.attack && now - p.attack.start < 800) return { sheet: `attack-${p.attack.aim}`, frame: step(p.attack.start) % 8, flip: p.flip };
    if (p.hit && now - p.hit < 400) return { sheet: 'hit', frame: step(p.hit) % 4, flip: p.flip };
    const g = glide[k];
    const base = g && now - g.t0 < g.ms ? 'move' : 'idle';
    const sheet: SpriteSheet = p.aim && art.turned.includes(base) ? `${base}-${p.aim}` : base;
    return { sheet, frame: step(0) % 8, flip: p.flip };
};

/** Health bars sit above the head: higher for a rendered sprite (taller than its tile), a beast higher still. */
const barY = (m: { u: string; boss: boolean }) => (unitSpriteArt(m.u) ? (m.boss ? -56 : -40) : m.boss ? -30 : -23);
const playerBarY = (p: { champion: string }) => (spriteArt(p.champion) ? -46 : -24);

const monsterAt = (key: string) => Object.entries(state.value?.monsters ?? {}).find(([, m]) => m.hex === key)?.[0] ?? null;
const clickTile = (key: string) => {
    if (!me.value || me.value.down || state.value?.over) return;
    const m = monsterAt(key);
    if (m !== null) send({ t: 'attack', target: Number(m) });
    else send({ t: 'move', to: key });
};

// The ability bar (keys 1 to 4): an aimed ability goes at the nearest monster in reach, a tile one at the tile under the pointer.
const hover = ref<string | null>(null);
const nearest = (range: number): string | null => {
    if (!me.value || !state.value) return null;
    let best: [string, number] | null = null;
    for (const m of Object.values(state.value.monsters)) {
        const d = distance(me.value.hex, m.hex);
        if (d <= range && (!best || d < best[1])) best = [m.hex, d];
    }
    return best?.[0] ?? null;
};
const cast = (slot: number) => {
    const s = me.value?.slots[slot - 1];
    if (!s || !layout.value || me.value?.down) return;
    const a = layout.value.abilities[s.id];
    const target = a.mode === 'tile' ? hover.value : nearest(a.range);
    send({ t: 'cast', slot, ...(target ? { at: target } : {}) });
};
const onKey = (e: KeyboardEvent) => {
    if (e.target instanceof HTMLInputElement) return;
    if (e.key >= '1' && e.key <= '4') cast(Number(e.key));
    else if (e.key === 'Tab') {
        e.preventDefault();
        showTree.value = !showTree.value;
    } else if (e.key === 'Escape') {
        if (showTree.value) showTree.value = false;
        else send({ t: 'stop' });
    }
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));

const fill = (text: string, effects: DelveEffect[]) =>
    text.replace(/\{(\w+)\}/g, (_, k: string) =>
        String(effects.find((e) => (e as unknown as Record<string, unknown>)[k] !== undefined)?.[k as keyof DelveEffect] ?? ''),
    );
const ready = (slot: { ready_at: number; cd: number }) => Math.min(1, Math.max(0, 1 - (slot.ready_at - tickNow.value) / slot.cd));

const learned = computed(() => new Set(me.value?.learned ?? []));
const spentIn = (branch: string) => extra.value?.tree.find((b) => b.id === branch)?.nodes.filter((n) => learned.value.has(n.id)).length ?? 0;
const canLearn = (branchId: string, n: DelveNode) => {
    if (!me.value || learned.value.has(n.id) || me.value.points < 1 || spentIn(branchId) < n.tier - 1) return false;
    if (n.type === 'active') return me.value.slots.length < (layout.value?.max_actives ?? 4);
    if (n.type === 'upgrade') return me.value.slots.some((s) => s.id === n.ability);
    return true;
};
const learn = (n: DelveNode) => send({ t: 'learn', node: n.id });

const who = (s: number) => state.value?.players[String(s)]?.name ?? `Player ${s}`;
const line = (e: DelveEvent): string | null =>
    e.e === 'kill'
        ? `${who(e.seat)} slew ${e.name}${e.boss ? ' (boss)' : ''}`
        : e.e === 'down'
          ? `${who(e.seat)} fell`
          : e.e === 'up'
            ? `${who(e.seat)} is back up`
            : e.e === 'descend'
              ? `The party reaches floor ${e.floor}`
              : e.e === 'wake'
                ? 'Something stirs…'
                : e.e === 'cleared'
                  ? 'The room is clear'
                  : e.e === 'learn'
                    ? `${who(e.seat)} learned something`
                    : e.e === 'wipe'
                      ? `The party fell on floor ${e.floor}`
                      : null;
const lines = computed(() =>
    feed.value
        .map((f) => line(f.event))
        .filter((l): l is string => l !== null)
        .slice(-6)
        .reverse(),
);
</script>

<template>
    <Head title="Delve" />
    <PageMeta description="A co-op dungeon crawl with the Champions of Moor: a prototype of real-time play." />
    <div class="mx-auto max-w-6xl px-3 py-6">
        <h1 class="text-2xl font-bold text-slate-100">Delve <span class="text-sm font-normal text-slate-300">(a prototype)</span></h1>
        <p class="mt-1 text-slate-300">
            Up to three Champions go down through the floors together. Click to walk, click a monster to fight it, 1 to 4 for abilities, Tab for your
            skill tree.
        </p>

        <form v-if="status === 'idle' || status === 'closed'" class="mt-4 space-y-3" @submit.prevent="start">
            <fieldset>
                <legend class="text-sm text-slate-200">Champion</legend>
                <div class="mt-1 flex flex-wrap gap-2">
                    <label
                        v-for="c in champions"
                        :key="c.id"
                        class="has-checked:border-cyan-400 has-checked:bg-cyan-400/15 has-checked:text-cyan-100 cursor-pointer rounded-sm border border-slate-600 px-3 py-1.5 text-sm capitalize text-slate-200"
                    >
                        <input v-model="champion" type="radio" name="champion" :value="c.id" class="sr-only" :data-testid="`delve-pick-${c.id}`" />
                        {{ c.name }}
                    </label>
                </div>
            </fieldset>
            <div class="flex flex-wrap items-end gap-3">
                <PlayerName
                    v-model="name"
                    placeholder="Guest"
                    input-class="mt-1 block rounded-sm border border-slate-600 bg-slate-950 px-2 py-1.5 text-slate-100"
                    testid="delve-name"
                />
                <label class="text-sm text-slate-200"
                    >Party code
                    <input
                        v-model="room"
                        maxlength="24"
                        pattern="[a-z0-9\-]{1,24}"
                        class="mt-1 block rounded-sm border border-slate-600 bg-slate-950 px-2 py-1.5 text-slate-100"
                        data-testid="delve-room"
                    />
                </label>
                <button
                    class="min-h-10 rounded-sm border border-cyan-400 bg-cyan-400/15 px-4 font-semibold text-cyan-100 hover:bg-cyan-400/25"
                    data-testid="delve-join"
                >
                    {{ status === 'closed' ? 'Join again' : 'Descend' }}
                </button>
            </div>
            <p v-if="error" class="text-rose-300" role="alert" data-testid="delve-error">{{ error }}</p>
            <p v-else-if="status === 'closed'" class="text-slate-300">The connection closed.</p>
        </form>
        <p v-else-if="status === 'connecting'" class="mt-4 text-slate-300">Connecting…</p>

        <div v-if="status === 'live' && layout && state && me" class="mt-4 grid gap-4 lg:grid-cols-[1fr_16rem]">
            <div class="relative">
                <svg
                    :viewBox="view"
                    class="w-full rounded-sm border border-slate-800 bg-slate-950"
                    role="img"
                    aria-label="The dungeon"
                    data-testid="delve-board"
                >
                    <g
                        v-for="t in tiles"
                        :key="t.key"
                        :transform="`translate(${t.c.x},${t.c.y})`"
                        :data-hex="t.key"
                        @click="clickTile(t.key)"
                        @mouseenter="hover = t.key"
                    >
                        <polygon
                            :points="hexPoints(SIZE - 1)"
                            :fill="doors.has(t.key) ? '#451a03' : '#0f172a'"
                            :stroke="doors.has(t.key) ? '#f59e0b' : '#1e293b'"
                            class="cursor-pointer"
                        />
                    </g>
                    <g v-for="t in pillars" :key="t.key" :transform="`translate(${t.c.x},${t.c.y})`" pointer-events="none">
                        <polygon :points="hexPoints(SIZE - 1)" fill="#1e293b" stroke="#475569" />
                        <text text-anchor="middle" dy="5" font-size="14" fill="#64748b">▲</text>
                    </g>
                    <g v-if="stairs" :transform="`translate(${stairs.x},${stairs.y})`" pointer-events="none">
                        <polygon
                            :points="hexPoints(SIZE - 3)"
                            fill="none"
                            :stroke="state.stairs ? '#34d399' : '#475569'"
                            stroke-width="2"
                            stroke-dasharray="4 3"
                        />
                        <text text-anchor="middle" dy="5" font-size="16" :fill="state.stairs ? '#34d399' : '#64748b'">▼</text>
                    </g>
                    <g v-for="t in doorTiles" :key="`d${t.key}`" :transform="`translate(${t.c.x},${t.c.y})`" pointer-events="none">
                        <text text-anchor="middle" dy="5" font-size="14" fill="#f59e0b">▮</text>
                    </g>
                    <g
                        v-for="(m, k) in state.monsters"
                        :key="`m${k}`"
                        :transform="`translate(${drawn[`m${k}`]?.x ?? 0},${drawn[`m${k}`]?.y ?? 0})`"
                        class="cursor-pointer"
                        :data-monster="k"
                        @click.stop="send({ t: 'attack', target: Number(k) })"
                    >
                        <circle
                            :r="m.boss ? 20 : 13"
                            :fill="unitSpriteArt(m.u) ? 'transparent' : m.boss ? '#7f1d1d' : '#44403c'"
                            :stroke="m.marked ? '#fde047' : m.rooted ? '#4ade80' : unitSpriteArt(m.u) ? '#f8717166' : '#f87171'"
                            stroke-width="2.5"
                        />
                        <g v-if="unitSpriteArt(m.u)" :transform="`translate(0 ${SIZE * 0.35})`" pointer-events="none">
                            <SpriteFigure
                                :art="unitSpriteArt(m.u)!"
                                v-bind="figureFrame(`m${k}`, unitSpriteArt(m.u)!)"
                                colour="#ef4444"
                                :size="SPRITE"
                            />
                        </g>
                        <text v-else text-anchor="middle" dy="5" :font-size="m.boss ? 16 : 12" font-weight="700" fill="#fecaca" pointer-events="none">
                            {{ m.name.slice(0, 1) }}
                        </text>
                        <rect x="-14" :y="barY(m)" width="28" height="4" fill="#1e293b" pointer-events="none" />
                        <rect x="-14" :y="barY(m)" :width="28 * (m.hp / m.max)" height="4" fill="#f87171" pointer-events="none" />
                    </g>
                    <g
                        v-for="(p, k) in state.players"
                        :key="`p${k}`"
                        :transform="`translate(${drawn[`p${k}`]?.x ?? 0},${drawn[`p${k}`]?.y ?? 0})`"
                        :opacity="p.down ? 0.4 : p.away ? 0.5 : 1"
                        pointer-events="none"
                        :data-player="k"
                    >
                        <circle
                            r="14"
                            :fill="spriteArt(p.champion) ? 'none' : COLOURS[(Number(k) - 1) % 3]"
                            :stroke="Number(k) === seat ? '#fff' : spriteArt(p.champion) ? COLOURS[(Number(k) - 1) % 3] : '#020617'"
                            stroke-width="2.5"
                        />
                        <circle v-if="p.shield" r="18" fill="none" stroke="#38bdf8" stroke-width="2" />
                        <g v-if="spriteArt(p.champion)" :transform="`translate(0 ${SIZE * 0.35})`">
                            <SpriteFigure
                                :art="spriteArt(p.champion)!"
                                v-bind="figureFrame(`p${k}`, spriteArt(p.champion)!)"
                                :colour="COLOURS[(Number(k) - 1) % 3]"
                                :size="SPRITE"
                            />
                        </g>
                        <text v-else text-anchor="middle" dy="5" font-size="13" font-weight="700" fill="#0f172a" class="uppercase">
                            {{ p.title.slice(0, 1) }}
                        </text>
                        <rect x="-14" :y="playerBarY(p)" width="28" height="4" fill="#1e293b" />
                        <rect x="-14" :y="playerBarY(p)" :width="28 * (p.hp / p.max)" height="4" :fill="p.hp / p.max > 0.4 ? '#4ade80' : '#f87171'" />
                        <rect v-if="p.down" x="-14" y="18" width="28" height="3" fill="#1e293b" />
                        <rect v-if="p.down" x="-14" y="18" :width="28 * (p.revive / layout.revive_ticks)" height="3" fill="#38bdf8" />
                    </g>
                    <text
                        v-for="f in floaters"
                        :key="f.id"
                        :x="f.x"
                        :y="f.y"
                        text-anchor="middle"
                        font-size="13"
                        font-weight="700"
                        :class="f.cls"
                        pointer-events="none"
                    >
                        {{ f.text }}
                    </text>
                </svg>
                <p
                    class="pointer-events-none absolute left-3 top-2 rounded-sm bg-slate-950/80 px-2 py-0.5 text-sm font-semibold text-slate-100"
                    data-testid="delve-floor"
                >
                    Floor {{ state.floor }}
                </p>
                <div v-if="state.over" class="absolute inset-0 grid place-items-center rounded-sm bg-slate-950/80" data-testid="delve-over">
                    <div class="text-center">
                        <p class="text-xl font-bold text-rose-200">The party fell on floor {{ state.floor }}</p>
                        <button class="mt-3 min-h-10 rounded-sm border border-slate-400 px-4 text-slate-100" @click="leave">Back</button>
                    </div>
                </div>

                <div class="mt-2 flex flex-wrap items-stretch gap-2" data-testid="delve-bar">
                    <button
                        v-for="(s, i) in me.slots"
                        :key="s.id"
                        class="relative min-h-14 min-w-28 overflow-hidden rounded-sm border border-slate-600 bg-slate-900 px-3 py-1 text-left text-sm text-slate-100"
                        :data-testid="`delve-slot-${i + 1}`"
                        :title="fill(layout.abilities[s.id].text, layout.abilities[s.id].effects)"
                        @click="cast(i + 1)"
                    >
                        <span class="absolute inset-y-0 left-0 bg-cyan-500/20" :style="{ width: `${ready(s) * 100}%` }"></span>
                        <span class="relative block text-xs text-slate-300">{{ i + 1 }}</span>
                        <span class="relative block font-semibold">{{ layout.abilities[s.id].name }}</span>
                    </button>
                    <button
                        class="min-h-14 rounded-sm border px-3 text-sm"
                        :class="me.points ? 'border-amber-400 bg-amber-400/15 text-amber-100' : 'border-slate-600 text-slate-200'"
                        data-testid="delve-tree-open"
                        @click="showTree = !showTree"
                    >
                        Skills (Tab){{ me.points ? ` · ${me.points} point${me.points > 1 ? 's' : ''}` : '' }}
                    </button>
                </div>

                <section
                    v-if="showTree && extra"
                    class="absolute inset-x-0 top-0 z-10 max-h-full overflow-auto rounded-sm border border-slate-600 bg-slate-950/95 p-4"
                    data-testid="delve-tree"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="font-semibold text-slate-100">
                            Skills <span class="text-sm font-normal text-amber-200">{{ me.points }} to spend</span>
                        </h2>
                        <button class="rounded-sm border border-slate-600 px-2 py-1 text-sm text-slate-200" @click="showTree = false">Close</button>
                    </div>
                    <div class="mt-3 grid gap-3 md:grid-cols-4">
                        <div v-for="b in extra.tree" :key="b.id">
                            <h3 class="text-sm font-semibold text-slate-100">{{ b.name }}</h3>
                            <p class="text-xs text-slate-300">{{ b.text }}</p>
                            <ul class="mt-2 space-y-1.5">
                                <li v-for="n in b.nodes" :key="n.id">
                                    <button
                                        class="w-full rounded-sm border p-2 text-left text-xs disabled:cursor-default"
                                        :class="
                                            learned.has(n.id)
                                                ? 'border-emerald-500 bg-emerald-950/40 text-emerald-100'
                                                : canLearn(b.id, n)
                                                  ? 'border-amber-400 text-slate-100 hover:bg-amber-400/10'
                                                  : 'border-slate-700 text-slate-300'
                                        "
                                        :disabled="!canLearn(b.id, n)"
                                        :data-testid="`delve-node-${n.id}`"
                                        @click="learn(n)"
                                    >
                                        <span class="block font-semibold">{{ n.tier }} · {{ n.name }}</span>
                                        <span class="block">{{ n.text }}</span>
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="space-y-3 text-sm">
                <section class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                    <h2 class="font-semibold text-slate-100">Party</h2>
                    <ul class="mt-1 space-y-1" data-testid="delve-party">
                        <li v-for="(p, k) in state.players" :key="k" class="flex items-center gap-2">
                            <span class="size-2.5 rounded-full" :style="{ background: COLOURS[(Number(k) - 1) % 3] }" aria-hidden="true"></span>
                            <span :class="Number(k) === seat ? 'font-semibold text-amber-200' : 'text-slate-100'">{{ p.name }}</span>
                            <span class="ml-auto text-xs capitalize text-slate-300">{{ p.title }} · {{ p.down ? 'down' : `${p.hp}/${p.max}` }}</span>
                        </li>
                    </ul>
                </section>
                <section class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                    <ul class="space-y-0.5 text-slate-200" data-testid="delve-feed" aria-live="polite">
                        <li v-for="(l, i) in lines" :key="i">{{ l }}</li>
                        <li v-if="!lines.length" class="text-slate-300">Walk east through the doors. Rooms wake when you enter them.</li>
                    </ul>
                </section>
                <p class="text-xs text-slate-300" data-testid="delve-stats">tick {{ state.tick }} · {{ rtt }} ms round trip</p>
                <button class="min-h-9 rounded-sm border border-slate-600 px-3 text-slate-300 hover:bg-slate-800" @click="leave">Leave</button>
            </aside>
        </div>
    </div>
</template>
