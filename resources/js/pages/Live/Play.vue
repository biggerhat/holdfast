<script setup lang="ts">
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useLiveRoom } from '@/composables/useLiveRoom';
import { boardBounds, distance, hexCenter, hexPoints, parseKey, type Point } from '@/lib/hex';
import type { LiveEvent } from '@/types/live';
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

defineOptions({ layout: SiteLayout });
const props = defineProps<{ socket: { url: string | null; port: number } }>();

const SIZE = 30;
const COLOURS = ['#fbbf24', '#e879f9', '#34d399', '#60a5fa'];
const { status, error, seat, layout, state, rtt, feed, join, send, leave } = useLiveRoom(props.socket);

const name = ref('');
const room = ref(new URLSearchParams(typeof location === 'undefined' ? '' : location.search).get('room') ?? 'main');
const start = () => join(name.value.trim(), room.value);

const cells = computed(() => {
    const r = layout.value?.radius ?? 0;
    const out: { key: string; q: number; r: number; c: Point }[] = [];
    for (let q = -r; q <= r; q++)
        for (let rr = Math.max(-r, -q - r); rr <= Math.min(r, -q + r); rr++) out.push({ key: `${q},${rr}`, q, r: rr, c: hexCenter(q, rr, SIZE) });
    return out;
});
const walls = computed(() => new Set(layout.value?.walls ?? []));
const bounds = computed(() => boardBounds(cells.value, SIZE));
const me = computed(() => state.value?.players[String(seat.value)] ?? null);
const others = computed(() => Object.entries(state.value?.players ?? {}).filter(([s]) => Number(s) !== seat.value));

// smooth walking: a figure glides from where it was drawn to its new tile over the time a step takes
const drawn = reactive<Record<string, Point>>({});
const glide: Record<string, { from: Point; to: Point; t0: number }> = {};
let raf = 0;
const stepMs = computed(() => (layout.value ? layout.value.step_ticks * layout.value.tick_ms : 300));
watch(state, (s) => {
    if (!s) return;
    const now = performance.now();
    for (const [seatKey, p] of Object.entries(s.players)) {
        const { q, r } = parseKey(p.hex);
        const to = hexCenter(q, r, SIZE);
        const here = drawn[seatKey];
        if (!here) {
            drawn[seatKey] = to;
            glide[seatKey] = { from: to, to, t0: now };
        } else if (glide[seatKey].to.x !== to.x || glide[seatKey].to.y !== to.y) {
            glide[seatKey] = { from: { ...here }, to, t0: now };
        }
    }
    for (const k of Object.keys(drawn)) if (!s.players[k]) delete drawn[k];
});
const frame = () => {
    const now = performance.now();
    clock.value = now;
    for (const [k, g] of Object.entries(glide)) {
        if (!drawn[k]) continue;
        const f = Math.min(1, (now - g.t0) / stepMs.value);
        drawn[k] = { x: g.from.x + (g.to.x - g.from.x) * f, y: g.from.y + (g.to.y - g.from.y) * f };
    }
    raf = requestAnimationFrame(frame);
};
onMounted(() => (raf = requestAnimationFrame(frame)));
onBeforeUnmount(() => cancelAnimationFrame(raf));

// a hit flashes the one hit for a moment
const flashing = ref<Record<string, number>>({});
watch(feed, (f) => {
    const last = f[f.length - 1];
    if (last?.event.e === 'hit') {
        const to = String(last.event.to);
        flashing.value = { ...flashing.value, [to]: performance.now() + 250 };
        setTimeout(() => {
            const next = { ...flashing.value };
            delete next[to];
            flashing.value = next;
        }, 260);
    }
});

const inReach = computed(() => {
    if (!me.value || !layout.value) return new Set<string>();
    return new Set(cells.value.filter((c) => distance(me.value!.hex, c.key) <= layout.value!.range && c.key !== me.value!.hex).map((c) => c.key));
});
const playerAt = (key: string) => Object.entries(state.value?.players ?? {}).find(([, p]) => p.hex === key && !p.down)?.[0] ?? null;
const clickTile = (key: string) => {
    if (!me.value || me.value.down || walls.value.has(key) || state.value?.winner) return;
    const there = playerAt(key);
    if (there !== null && Number(there) !== seat.value) send({ t: 'attack', target: Number(there) });
    else send({ t: 'move', to: key });
};
const attackNearest = () => {
    if (!me.value) return;
    const target = others.value.filter(([, p]) => !p.down).sort((a, b) => distance(me.value!.hex, a[1].hex) - distance(me.value!.hex, b[1].hex))[0];
    if (target) send({ t: 'attack', target: Number(target[0]) });
};
const onKey = (e: KeyboardEvent) => {
    if (e.target instanceof HTMLInputElement) return;
    if (e.key === 'a' || e.key === 'A' || e.key === ' ') {
        e.preventDefault();
        attackNearest();
    }
    if (e.key === 'Escape') send({ t: 'stop' });
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));

const who = (s: number) => state.value?.players[String(s)]?.name ?? `Player ${s}`;
const line = (e: LiveEvent): string | null =>
    e.e === 'hit'
        ? `${who(e.from)} hit ${who(e.to)} (${e.hp} left)`
        : e.e === 'down'
          ? `${who(e.seat)} was downed by ${who(e.by)}`
          : e.e === 'win'
            ? `${who(e.seat)} wins!`
            : e.e === 'up'
              ? `${who(e.seat)} is back`
              : null;
const lines = computed(() =>
    feed.value
        .map((f) => line(f.event))
        .filter((l): l is string => l !== null)
        .slice(-6)
        .reverse(),
);
// the room's clock, estimated between updates (the server only sends when something changed)
const clock = ref(0);
const tickNow = computed(() => (state.value ? state.value.tick + (clock.value - heard.value) / (layout.value?.tick_ms ?? 100) : 0));
const heard = ref(0);
watch(state, () => (heard.value = performance.now()));
const ready = computed(() =>
    me.value && layout.value ? Math.min(1, Math.max(0, 1 - (me.value.ready_at - tickNow.value) / layout.value.attack_ticks)) : 1,
);
const newRoom = () => {
    leave();
    room.value = `r${Math.random().toString(36).slice(2, 8)}`;
    start();
};
</script>

<template>
    <Head title="Live arena" />
    <PageMeta description="A real-time hex arena: a spike of live play." />
    <div class="mx-auto max-w-5xl px-3 py-6">
        <h1 class="text-2xl font-bold text-slate-100">Live arena <span class="text-sm font-normal text-slate-300">(a spike)</span></h1>
        <p class="mt-1 text-slate-300">
            Up to four players on one board, moving and fighting in real time. Click a tile to walk, click someone in reach to strike (or press A).
            First to {{ layout?.win_kills ?? 5 }} downs wins.
        </p>

        <form v-if="status === 'idle' || status === 'closed'" class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="start">
            <label class="text-sm text-slate-200"
                >Name
                <input
                    v-model="name"
                    maxlength="20"
                    placeholder="Guest"
                    class="mt-1 block rounded-sm border border-slate-600 bg-slate-950 px-2 py-1.5 text-slate-100"
                    data-testid="live-name"
                />
            </label>
            <label class="text-sm text-slate-200"
                >Room
                <input
                    v-model="room"
                    maxlength="24"
                    pattern="[a-z0-9\-]{1,24}"
                    class="mt-1 block rounded-sm border border-slate-600 bg-slate-950 px-2 py-1.5 text-slate-100"
                    data-testid="live-room"
                />
            </label>
            <button
                class="min-h-10 rounded-sm border border-cyan-400 bg-cyan-400/15 px-4 font-semibold text-cyan-100 hover:bg-cyan-400/25"
                data-testid="live-join"
            >
                {{ status === 'closed' ? 'Join again' : 'Join' }}
            </button>
            <p v-if="error" class="basis-full text-rose-300" role="alert" data-testid="live-error">{{ error }}</p>
            <p v-else-if="status === 'closed'" class="basis-full text-slate-300">The connection closed.</p>
        </form>
        <p v-else-if="status === 'connecting'" class="mt-4 text-slate-300">Connecting…</p>

        <div v-if="status === 'live' && layout && state" class="mt-4 grid gap-4 lg:grid-cols-[1fr_16rem]">
            <svg
                :viewBox="`${bounds.x - 4} ${bounds.y - 4} ${bounds.w + 8} ${bounds.h + 8}`"
                class="w-full rounded-sm border border-slate-800 bg-slate-950"
                role="img"
                aria-label="The arena"
                data-testid="live-board"
            >
                <g v-for="c in cells" :key="c.key" :transform="`translate(${c.c.x},${c.c.y})`" :data-hex="c.key" @click="clickTile(c.key)">
                    <polygon
                        :points="hexPoints(SIZE - 1)"
                        :fill="walls.has(c.key) ? '#1e293b' : inReach.has(c.key) ? '#16324a' : '#0f172a'"
                        :stroke="walls.has(c.key) ? '#475569' : inReach.has(c.key) ? '#38bdf8' : '#1e293b'"
                        :stroke-opacity="inReach.has(c.key) ? 0.6 : 1"
                        :class="walls.has(c.key) ? '' : 'cursor-pointer'"
                    />
                    <text v-if="walls.has(c.key)" text-anchor="middle" dy="5" font-size="14" fill="#64748b" pointer-events="none">▲</text>
                </g>
                <g
                    v-for="[s, p] in Object.entries(state.players)"
                    :key="s"
                    :transform="`translate(${drawn[s]?.x ?? 0},${drawn[s]?.y ?? 0})`"
                    :opacity="p.down ? 0.25 : p.away ? 0.5 : 1"
                    pointer-events="none"
                    :data-player="s"
                >
                    <circle r="14" :fill="COLOURS[(Number(s) - 1) % 4]" :stroke="Number(s) === seat ? '#fff' : '#020617'" stroke-width="2.5" />
                    <circle v-if="flashing[s]" r="18" fill="none" stroke="#f43f5e" stroke-width="3" />
                    <text text-anchor="middle" dy="5" font-size="13" font-weight="700" fill="#0f172a">{{ p.name.slice(0, 1).toUpperCase() }}</text>
                    <rect x="-14" y="-24" width="28" height="4" fill="#1e293b" />
                    <rect x="-14" y="-24" :width="28 * (p.hp / layout.hp)" height="4" :fill="p.hp / layout.hp > 0.4 ? '#4ade80' : '#f87171'" />
                </g>
            </svg>

            <aside class="space-y-3 text-sm">
                <section v-if="state.winner" class="rounded-sm border border-emerald-600 bg-emerald-950/40 p-3" data-testid="live-over">
                    <p class="text-lg font-bold text-emerald-100">{{ who(state.winner) }} wins!</p>
                    <button
                        class="mt-2 min-h-10 rounded-sm border border-emerald-400 px-3 text-emerald-100"
                        data-testid="live-again"
                        @click="newRoom"
                    >
                        New room
                    </button>
                </section>
                <section class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                    <h2 class="font-semibold text-slate-100">Players</h2>
                    <ul class="mt-1 space-y-1" data-testid="live-players">
                        <li v-for="[s, p] in Object.entries(state.players)" :key="s" class="flex items-center gap-2">
                            <span class="size-2.5 rounded-full" :style="{ background: COLOURS[(Number(s) - 1) % 4] }" aria-hidden="true"></span>
                            <span :class="Number(s) === seat ? 'font-semibold text-amber-200' : 'text-slate-100'">{{ p.name }}</span>
                            <span class="ml-auto text-xs text-slate-300">{{ p.down ? 'down' : `${p.hp} hp` }} · {{ p.kills }} downs</span>
                        </li>
                    </ul>
                </section>
                <section v-if="me" class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                    <p class="text-slate-300">Strike</p>
                    <div
                        class="mt-1 h-2 overflow-hidden rounded-sm bg-slate-800"
                        role="progressbar"
                        :aria-valuenow="Math.round(ready * 100)"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-label="Strike ready"
                    >
                        <div class="h-full bg-cyan-400" :style="{ width: `${ready * 100}%` }"></div>
                    </div>
                    <button
                        class="mt-2 min-h-10 w-full rounded-sm border border-slate-600 px-3 text-slate-100 hover:bg-slate-800"
                        data-testid="live-strike"
                        @click="attackNearest"
                    >
                        Strike nearest (A)
                    </button>
                </section>
                <section class="rounded-sm border border-slate-800 bg-slate-900/60 p-3">
                    <ul class="space-y-0.5 text-slate-200" data-testid="live-feed" aria-live="polite">
                        <li v-for="(l, i) in lines" :key="i">{{ l }}</li>
                        <li v-if="!lines.length" class="text-slate-300">Nothing has happened yet.</li>
                    </ul>
                </section>
                <p class="text-xs text-slate-300" data-testid="live-stats">tick {{ state.tick }} · {{ rtt }} ms round trip</p>
                <button class="min-h-9 rounded-sm border border-slate-600 px-3 text-slate-300 hover:bg-slate-800" @click="leave">Leave</button>
            </aside>
        </div>
    </div>
</template>
