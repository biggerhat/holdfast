<script setup lang="ts">
import ReplayBoard from '@/components/gauntlet/ReplayBoard.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { effectsAt, lastTick, stateAt, TICKS_PER_SECOND, type BattleEvent, type SetupUnit } from '@/lib/replay';
import { seatColour } from '@/types/game';
import { Head, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface UnitInfo {
    id: string;
    name: string;
    tier: number;
    theme: string;
    traits: string[];
}

const props = defineProps<{
    units: UnitInfo[];
    a: string;
    b: string;
    wallSpec: string;
    cells: { key: string; q: number; r: number; terrain: string }[];
    walls: string[];
    setup: SetupUnit[];
    events: BattleEvent[];
    summary: { winner: 'a' | 'b' | 'draw'; ticks: number; survivors: { id: number; unit: string; star: number; hp: number }[] } | null;
    error: string | null;
}>();

const form = ref({ a: props.a, b: props.b, walls: props.wallSpec });
watch(
    () => [props.a, props.b, props.wallSpec],
    () => (form.value = { a: props.a, b: props.b, walls: props.wallSpec }),
);
const run = () =>
    router.get(route('gauntlet.replay'), { a: form.value.a, b: form.value.b, walls: form.value.walls || undefined }, { preserveState: false });
const add = (side: 'a' | 'b', id: string) => (form.value[side] = form.value[side].trim() ? `${form.value[side].trim()},${id}` : id);

// --- playback: `clock` runs from 0 to the end of the fight plus one tick; tick -1 is the board before anything happens ---
const end = computed(() => lastTick(props.events) + 1);
const clock = ref(0);
const playing = ref(false);
const speed = ref(1);
const tick = computed(() => Math.floor(clock.value) - 1);
const seconds = computed(() => (Math.max(0, tick.value) / TICKS_PER_SECOND).toFixed(1));
const finished = computed(() => clock.value >= end.value);

let frame = 0;
let last = 0;
function loop(now: number) {
    if (playing.value) {
        clock.value = Math.min(end.value, clock.value + ((now - last) / 1000) * TICKS_PER_SECOND * speed.value);
        if (clock.value >= end.value) playing.value = false;
    }
    last = now;
    frame = requestAnimationFrame(loop);
}
onMounted(() => {
    last = performance.now();
    frame = requestAnimationFrame(loop);
    if (props.events.length) playing.value = true;
});
onBeforeUnmount(() => cancelAnimationFrame(frame));
watch(
    () => props.events,
    () => {
        clock.value = 0;
        playing.value = props.events.length > 0;
    },
);

const toggle = () => {
    if (finished.value) clock.value = 0;
    playing.value = !playing.value;
};
const restart = () => {
    clock.value = 0;
    playing.value = true;
};
const scrub = (e: Event) => {
    playing.value = false;
    clock.value = Number((e.target as HTMLInputElement).value);
};

const state = computed(() => stateAt(props.setup, props.events, tick.value));
const fx = computed(() => effectsAt(props.events, clock.value - 1));
const list = computed(() => Object.values(state.value));
const themes = computed(() => Object.fromEntries(props.units.map((u) => [u.id, u.theme])));
const names = computed(() => Object.fromEntries(props.units.map((u) => [u.id, u.name])));
const side = (s: 'a' | 'b') => list.value.filter((u) => u.side === s);
const sideColour = (s: 'a' | 'b') => seatColour(s === 'a' ? 1 : 2);
const glideMs = computed(() => (playing.value ? Math.round(420 / speed.value) : 0));
const verdict = computed(() => {
    if (!props.summary) return '';
    const secs = (props.summary.ticks / TICKS_PER_SECOND).toFixed(1);
    if (props.summary.winner === 'draw') return `A draw after ${secs} seconds.`;
    return `Side ${props.summary.winner.toUpperCase()} wins after ${secs} seconds with ${props.summary.survivors.length} left.`;
});
</script>

<template>
    <Head title="Gauntlet fight replay" />
    <SiteLayout>
        <div class="mx-auto max-w-6xl space-y-6 px-4 py-8">
            <header>
                <h1 class="text-3xl font-bold uppercase tracking-wider">Gauntlet: fight replay</h1>
                <p class="mt-2 text-slate-300">
                    A test bench for the auto-battler's fights. Write each board as unit ids, <code>*2</code> or <code>*3</code> for stars, and walls
                    as <code>q,r|q,r</code> pairs. Side A deploys at the bottom, side B at the top.
                </p>
            </header>

            <form class="grid gap-3 rounded-lg border border-slate-700 bg-slate-900/60 p-4 md:grid-cols-[1fr_1fr_1fr_auto]" @submit.prevent="run">
                <label class="text-sm text-slate-300">
                    <span class="font-bold" :style="{ color: sideColour('a') }">Side A</span>
                    <input
                        v-model="form.a"
                        data-testid="board-a"
                        class="mt-1 w-full rounded-sm border border-slate-600 bg-slate-950 px-2 py-1 text-slate-100"
                    />
                </label>
                <label class="text-sm text-slate-300">
                    <span class="font-bold" :style="{ color: sideColour('b') }">Side B</span>
                    <input
                        v-model="form.b"
                        data-testid="board-b"
                        class="mt-1 w-full rounded-sm border border-slate-600 bg-slate-950 px-2 py-1 text-slate-100"
                    />
                </label>
                <label class="text-sm text-slate-300">
                    <span class="font-bold">Walls</span>
                    <input
                        v-model="form.walls"
                        data-testid="walls"
                        placeholder="0,1|0,0 1,0|1,-1"
                        class="mt-1 w-full rounded-sm border border-slate-600 bg-slate-950 px-2 py-1 text-slate-100"
                    />
                </label>
                <button
                    type="submit"
                    class="self-end rounded-sm bg-cyan-400 px-4 py-1.5 font-bold uppercase tracking-wide text-slate-950 hover:bg-cyan-300"
                    data-testid="run"
                >
                    Fight
                </button>
            </form>
            <p v-if="error" class="rounded-sm border border-rose-500/50 bg-rose-500/10 px-3 py-2 text-rose-200" role="alert" data-testid="error">
                {{ error }}
            </p>

            <div v-if="events.length" class="grid gap-6 lg:grid-cols-[1fr_18rem]">
                <section class="space-y-3">
                    <div class="mx-auto aspect-[4/3] max-h-[34rem] w-full rounded-lg border border-slate-800 bg-slate-950" data-testid="arena">
                        <ReplayBoard
                            :cells="cells"
                            :walls="walls"
                            :units="list"
                            :floaters="fx.floaters"
                            :strikes="fx.strikes"
                            :themes="themes"
                            :glide-ms="glideMs"
                        />
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            class="w-20 rounded-sm border border-slate-600 px-3 py-1 text-sm uppercase hover:bg-slate-800"
                            data-testid="play"
                            @click="toggle"
                        >
                            {{ playing ? 'Pause' : finished ? 'Replay' : 'Play' }}
                        </button>
                        <button
                            type="button"
                            class="rounded-sm border border-slate-600 px-3 py-1 text-sm uppercase hover:bg-slate-800"
                            @click="restart"
                        >
                            Restart
                        </button>
                        <input
                            type="range"
                            min="0"
                            :max="end"
                            step="1"
                            :value="Math.floor(clock)"
                            class="min-w-40 flex-1"
                            aria-label="Time in the fight"
                            data-testid="scrub"
                            @input="scrub"
                        />
                        <span class="hud-num w-14 text-right text-slate-200" data-testid="time">{{ seconds }}s</span>
                        <div class="flex gap-1" role="group" aria-label="Speed">
                            <button
                                v-for="s in [0.5, 1, 2, 4]"
                                :key="s"
                                type="button"
                                class="rounded-sm border px-2 py-1 text-xs hover:bg-slate-800"
                                :class="speed === s ? 'border-cyan-400 text-cyan-300' : 'border-slate-600 text-slate-300'"
                                @click="speed = s"
                            >
                                {{ s }}x
                            </button>
                        </div>
                    </div>
                    <p
                        v-if="finished && summary"
                        class="rounded-sm border border-slate-700 bg-slate-900/60 px-3 py-2 text-slate-200"
                        data-testid="verdict"
                    >
                        {{ verdict }}
                    </p>
                </section>

                <aside class="space-y-4" aria-label="Units in the fight">
                    <section v-for="s in ['a', 'b'] as const" :key="s">
                        <h2 class="text-sm font-bold uppercase tracking-wider" :style="{ color: sideColour(s) }">Side {{ s.toUpperCase() }}</h2>
                        <ul class="mt-1 space-y-1.5">
                            <li
                                v-for="u in side(s)"
                                :key="u.id"
                                class="text-sm"
                                :class="u.alive ? 'text-slate-200' : 'text-slate-500 line-through'"
                                :data-roster="u.id"
                            >
                                <div class="flex justify-between">
                                    <span
                                        >{{ names[u.unit] ?? u.unit }} <span class="text-amber-300">{{ '★'.repeat(u.star) }}</span></span
                                    >
                                    <span class="hud-num">{{ u.alive ? u.hp : 0 }}/{{ u.maxHp }}</span>
                                </div>
                                <div class="mt-0.5 h-1.5 bg-slate-800">
                                    <div class="h-full" :style="{ width: `${u.alive ? (100 * u.hp) / u.maxHp : 0}%`, background: sideColour(s) }" />
                                </div>
                                <div v-if="u.maxMana" class="mt-0.5 h-1 bg-slate-800">
                                    <div class="h-full bg-blue-400" :style="{ width: `${(100 * u.mana) / u.maxMana}%` }" />
                                </div>
                            </li>
                        </ul>
                    </section>
                </aside>
            </div>

            <section>
                <h2 class="text-xl font-bold text-cyan-300">Units</h2>
                <table class="mt-2 w-full text-left text-sm">
                    <thead class="text-xs uppercase text-slate-400">
                        <tr>
                            <th class="py-1">Unit</th>
                            <th>Cost</th>
                            <th>Theme</th>
                            <th>Traits</th>
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="u in units" :key="u.id" class="border-t border-slate-800">
                            <td class="py-1">
                                <code class="text-slate-200">{{ u.id }}</code>
                            </td>
                            <td>{{ u.tier }}</td>
                            <td>{{ u.theme }}</td>
                            <td class="text-slate-400">{{ u.traits.join(', ') }}</td>
                            <td class="space-x-1 text-right">
                                <button
                                    type="button"
                                    class="rounded-sm border border-slate-600 px-2 text-xs hover:bg-slate-800"
                                    :aria-label="`Add ${u.id} to side A`"
                                    @click="add('a', u.id)"
                                >
                                    +A
                                </button>
                                <button
                                    type="button"
                                    class="rounded-sm border border-slate-600 px-2 text-xs hover:bg-slate-800"
                                    :aria-label="`Add ${u.id} to side B`"
                                    @click="add('b', u.id)"
                                >
                                    +B
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </SiteLayout>
</template>
