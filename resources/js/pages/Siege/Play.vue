<script setup lang="ts">
/** what makes an enemy different, as the next-wave list says it */
const AIM: Record<string, { name: string; text: string }> = {
    first: { name: 'Nearest the core', text: 'The default: whoever is closest to getting through.' },
    last: { name: 'Farthest back', text: 'Whoever has only just come in.' },
    strongest: { name: 'Toughest', text: 'The one with the most health left.' },
    weakest: { name: 'Frailest', text: 'The one with the least health left: finish them off.' },
    flyers: { name: 'Fliers first', text: 'Fliers if there are any, then the nearest.' },
};
const isShooter = (kind: StructureKind) => kind === 'post' || props.siege.catalogue[kind].levels[0]?.every !== undefined;
const TRAIT: Record<string, string> = { leap: 'vaults barricades', fly: 'flies', break: 'breaks barricades', heal: 'mends', rally: 'rallies' };
const TRAIT_TEXT: Record<string, string> = {
    leap: 'Jumps barricades, but towers and other buildings still block it.',
    fly: 'Goes over barricades and towers.',
    break: 'Stops to hammer a barricade down; it stays wrecked.',
    heal: 'Mends the enemies near it every couple of seconds.',
    rally: 'Enemies beside it walk faster.',
};
import QuitButton from '@/components/game/QuitButton.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import SiegeBoard from '@/components/siege/SiegeBoard.vue';
import { useGameSync } from '@/composables/useGameSync';
import { play, soundOn } from '@/lib/sound';
import SiteLayout from '@/components/site/SiteLayout.vue';
import type { SiegeState, StructureKind } from '@/types/siege';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{ siege: SiegeState }>();
const page = usePage();
const error = computed(() => (page.props.errors as Record<string, string> | undefined)?.action ?? null);

const selected = ref<string | null>(null);
const busy = ref(false);
const ACTION_SOUND: Record<string, Parameters<typeof play>[0]> = {
    build: 'buy',
    build_wall: 'buy',
    upgrade: 'level',
    sell: 'sell',
    sell_wall: 'sell',
    place: 'place',
    pick_boon: 'relic',
    arm_ability: 'merge',
};
const send = (action: Record<string, string | null>, after?: () => void) => {
    if (busy.value) return;
    busy.value = true;
    const sound = ACTION_SOUND[String(action.type)];
    if (sound) play(sound);
    router.post(route('siege.actions', props.siege.uuid), action, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            busy.value = false;
            after?.();
        },
    });
};

// what stands on the selected tile
const tile = computed(() => props.siege.board.tiles.find((t) => t.hex === selected.value) ?? null);
const structure = computed(() => props.siege.structures.find((s) => s.hex === selected.value) ?? null);
const isPartner = computed(() => selected.value !== null && props.siege.partner?.hex === selected.value);
const isChampion = computed(() => selected.value !== null && props.siege.champion_hex === selected.value);
const ALL_KINDS: StructureKind[] = ['tower', 'post', 'frost', 'mortar', 'arc', 'depot', 'mine'];
const KINDS = computed(() => ALL_KINDS.filter((k) => !props.siege.allowed || props.siege.allowed.includes(k)));
const cost = (kind: StructureKind, level = 1) => props.siege.catalogue[kind].levels[level - 1]?.cost ?? 0;
const PERK_TEXT: Record<string, string> = {
    slow: 'Slows what it hits to half speed for two seconds.',
    blast: 'Hits the target and everyone beside it.',
    chain: 'Its bolt jumps to a second enemy beside the first for half damage.',
};
const GUIDE_KEY = 'siege.guide.hidden';
const readGuide = () => {
    try {
        return window.localStorage.getItem(GUIDE_KEY) === '1';
    } catch {
        return false;
    }
};
const guideHidden = ref(typeof window === 'undefined' ? true : readGuide());
const hideGuide = () => {
    guideHidden.value = true;
    try {
        window.localStorage.setItem(GUIDE_KEY, '1');
    } catch {
        /* nothing to keep it in */
    }
};
const showGuide = computed(() => !guideHidden.value && props.siege.wave === 0 && !props.siege.finished);
const levelText = (kind: StructureKind, level: number) => {
    const l = props.siege.catalogue[kind].levels[level - 1];
    if (!l) return '';
    if (l.damage !== undefined && l.range !== undefined) return `${l.damage} damage, range ${l.range}, every ${(l.every! / 10).toFixed(1)}s`;
    if (l.pct !== undefined) return `${l.pct}% of your Champion's damage, with its reach, rate and perk`;
    if (l.damage !== undefined) return `${l.damage} damage`;
    if (l.income !== undefined) return `+${l.income} gold a wave`;
    return '';
};

// the replay of the wave just fought: the numbers at the top stay as they were until it ends
const replaying = ref(false);
const tick = ref(0);
const speed = ref(1);
let raf = 0;
let lastFrame = 0;
/** the replay's sounds: what happened between the last frame and this one */
const soundsBetween = (from: number, to: number) => {
    const w = props.siege.last;
    if (!w) return;
    if (w.shots.some(([t]) => t > from && t <= to)) play('shot');
    for (const e of w.enemies) {
        const [t, how] = e.end ?? [-1, ''];
        if (t > from && t <= to) play(how === 'leaked' ? 'leak' : 'death');
    }
};
const frame = (now: number) => {
    const w = props.siege.last;
    if (!replaying.value || !w) return;
    const before = tick.value;
    tick.value += ((now - lastFrame) / props.siege.tick_ms) * speed.value;
    lastFrame = now;
    soundsBetween(before, tick.value);
    if (tick.value >= w.ticks + 5) {
        replaying.value = false;
        if (props.siege.finished) play(props.siege.won ? 'win' : 'lose');
        return;
    }
    raf = requestAnimationFrame(frame);
};
const watchWave = () => {
    if (!props.siege.last) return;
    selected.value = null;
    tick.value = 0;
    replaying.value = true;
    lastFrame = performance.now();
    raf = requestAnimationFrame(frame);
};
const skip = () => {
    replaying.value = false;
    cancelAnimationFrame(raf);
};
// co-op: the partner's moves arrive by the game's channel, and a wave either of you sends is watched by both
if (props.siege.coop) useGameSync(props.siege.uuid, () => props.siege.version, ['siege']);
const startWave = () => {
    play('horn');
    send({ type: 'start_wave' }, props.siege.coop ? undefined : () => watchWave());
};
watch(
    () => props.siege.last?.wave,
    (now, before) => {
        if (props.siege.coop && now && now !== before && !replaying.value) watchWave();
    },
);
const iAmReady = computed(() => !!props.siege.coop && props.siege.coop.ready.includes(props.siege.coop.you));
const inviteCopied = ref(false);
const copyInvite = async () => {
    try {
        await navigator.clipboard.writeText(props.siege.coop?.invite ?? '');
        inviteCopied.value = true;
        setTimeout(() => (inviteCopied.value = false), 2500);
    } catch {
        /* the link is shown */
    }
};
watch(
    () => props.siege.uuid,
    () => skip(),
);
const onKey = (e: KeyboardEvent) => {
    if (e.target instanceof HTMLInputElement || e.target instanceof HTMLTextAreaElement) return;
    if (e.key === 'Escape') {
        if (replaying.value) skip();
        else if (edge.value) edge.value = null;
        else if (picking.value) picking.value = false;
        else selected.value = null;
    }
    if ((e.key === 'm' || e.key === 'M') && !e.ctrlKey && !e.metaKey) soundOn.value = !soundOn.value;
    if (e.key === ' ' && !replaying.value && !props.siege.finished) {
        e.preventDefault();
        startWave();
    }
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    cancelAnimationFrame(raf);
});

const shown = computed(() =>
    replaying.value && props.siege.last
        ? {
              lives: props.siege.last.before.lives,
              gold: props.siege.last.before.gold,
              wave: props.siege.last.wave - 1,
              kills: props.siege.kills - props.siege.last.kills,
          }
        : { lives: props.siege.lives, gold: props.siege.gold, wave: props.siege.wave, kills: props.siege.kills },
);
const report = computed(() => (!replaying.value && props.siege.last ? props.siege.last : null));
const over = computed(() => props.siege.finished && !replaying.value);
const LANE_NAMES = ['north-east', 'east', 'south', 'south-west', 'west', 'north'];
const pick = (hex: string) => {
    if (replaying.value) return;
    edge.value = null;
    picking.value = false;
    selected.value = selected.value === hex ? null : hex;
};
/** the Barricade button was pressed: the edges round the selected tile are lit to pick one */
const picking = ref(false);
// a barricade stands on the edge between two tiles: pick one of the edges round the selected tile (or a standing barricade)
const edge = ref<[string, string] | null>(null);
const edgeId = computed(() => (edge.value ? (edge.value[0] <= edge.value[1] ? edge.value.join('|') : `${edge.value[1]}|${edge.value[0]}`) : null));
const standing = computed(() => props.siege.barricades.find((b) => b.edge === edgeId.value) ?? null);
const pickEdge = (a: string, b: string) => {
    if (replaying.value) return;
    edge.value = edgeId.value === (a <= b ? `${a}|${b}` : `${b}|${a}`) ? null : [a, b];
};
const wallCost = computed(() => cost('barricade'));
const wallsFull = computed(() => props.siege.barricades.length >= props.siege.max_barricades);
</script>

<template>
    <Head :title="`Siege · wave ${shown.wave + 1}`" />
    <SiteLayout>
        <h1 class="sr-only">Siege</h1>
        <div class="mx-auto grid max-w-6xl gap-4 px-3 py-4 lg:grid-cols-[1fr_20rem]">
            <section class="min-w-0">
                <div class="mb-2 flex flex-wrap items-center gap-x-5 gap-y-1 text-sm" data-testid="siege-hud">
                    <span
                        >Wave
                        <b class="text-lg text-amber-200" data-testid="siege-wave">{{
                            siege.endless ? shown.wave + 1 : Math.min(shown.wave + 1, siege.waves)
                        }}</b><template v-if="siege.endless"> · endless</template><template v-else> / {{ siege.waves }}</template></span
                    >
                    <span
                        >Lives <b class="text-lg text-rose-300" data-testid="siege-lives">{{ shown.lives }}</b></span
                    >
                    <span
                        >Gold <b class="text-lg text-amber-300" data-testid="siege-gold">{{ shown.gold }}</b></span
                    >
                    <span class="text-slate-300">Enemies defeated {{ shown.kills }}</span>
                    <button
                        type="button"
                        class="min-h-9 rounded-sm border border-slate-600 px-2 text-slate-200 hover:bg-slate-800"
                        :aria-pressed="soundOn"
                        :title="soundOn ? 'Sound on (M)' : 'Sound off (M)'"
                        data-testid="siege-sound"
                        @click="soundOn = !soundOn"
                    >
                        <span class="sr-only">Sound</span>
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M4 9v6h4l5 4V5L8 9H4z" fill="currentColor" stroke="none" />
                            <template v-if="soundOn">
                                <path d="M16 9a4 4 0 0 1 0 6" />
                                <path d="M18.5 6.5a8 8 0 0 1 0 11" />
                            </template>
                            <path v-else d="M16 9l5 6M21 9l-5 6" />
                        </svg>
                    </button>
                    <QuitButton
                        v-if="!siege.finished"
                        :uuid="siege.uuid"
                        what="The keep falls here. The waves you have held so far are your score."
                        class="ml-auto"
                    />
                </div>
                <section
                    v-if="siege.coop"
                    class="mb-2 rounded-sm border border-slate-700 bg-slate-900/60 px-3 py-2 text-sm"
                    data-testid="siege-coop-panel"
                >
                    <template v-if="siege.coop.invite">
                        <p class="text-slate-200">You are defending alone until a partner joins. Send them this link:</p>
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <input
                                :value="siege.coop.invite"
                                readonly
                                aria-label="Invite link"
                                data-testid="siege-invite"
                                class="min-w-0 flex-1 rounded-sm border border-slate-700 bg-slate-950 px-2 py-1 text-xs"
                                @focus="($event.target as HTMLInputElement).select()"
                            />
                            <button type="button" class="min-h-9 rounded-sm border border-amber-400 px-3 text-amber-100" @click="copyInvite">
                                {{ inviteCopied ? 'Copied!' : 'Copy' }}
                            </button>
                        </div>
                    </template>
                    <p v-else class="text-slate-200">
                        Co-op: you and your partner share the board and the lives, each with a Champion and a purse of their own. Their
                        {{ siege.partner?.name }} has {{ siege.partner?.gold }} gold. {{ siege.coop.ready.length }} of {{ siege.coop.present }} ready
                        for the next wave.
                    </p>
                </section>
                <p
                    v-if="siege.twist"
                    class="mb-2 rounded-sm border border-fuchsia-500/60 bg-fuchsia-500/10 px-3 py-2 text-sm text-fuchsia-100"
                    data-testid="siege-twist"
                >
                    <span class="font-semibold">This week: {{ siege.twist.name }}.</span> {{ siege.twist.text }}
                </p>
                <section
                    v-if="showGuide"
                    class="mb-2 rounded-sm border border-amber-400/50 bg-amber-400/10 p-3 text-sm text-slate-100"
                    data-testid="siege-guide"
                    aria-label="How a siege works"
                >
                    <p class="font-semibold text-amber-200">Your first siege</p>
                    <ol class="mt-1 list-decimal space-y-1 pl-5">
                        <li>Pick a tile near the way in and set your Champion down: they shoot, and they can move between waves for free.</li>
                        <li>Pick other tiles and build shooters. Towers are the all-rounder.</li>
                        <li>
                            The glowing corners are where the next wave comes in, and the line shows the way they will walk. Barricades go on the
                            edges between tiles and make them walk further.
                        </li>
                        <li>Read the next-wave panel: it says what is coming, and any twist the wave has. Then press "Send it" (or Space).</li>
                        <li>Gold from kills and a bonus each wave pay for upgrades. Keep the core alive to the last wave.</li>
                    </ol>
                    <button
                        type="button"
                        class="mt-2 min-h-9 rounded-sm border border-amber-400 px-3 text-amber-100"
                        data-testid="siege-guide-hide"
                        @click="hideGuide"
                    >
                        Got it, hide this
                    </button>
                </section>
                <div class="rounded-sm border border-slate-800 bg-slate-950 p-1">
                    <SiegeBoard
                        :siege="siege"
                        :selected="selected"
                        :edge="edgeId"
                        :picking="picking"
                        :replay="replaying ? siege.last : null"
                        :tick="tick"
                        @pick="pick"
                        @edge="pickEdge"
                    />
                </div>
                <div v-if="replaying" class="mt-2 flex flex-wrap items-center gap-2 text-sm" data-testid="siege-replay">
                    <span class="text-amber-200">Wave {{ siege.last?.wave }} is coming in…</span>
                    <button
                        v-for="s in [1, 2, 4]"
                        :key="s"
                        type="button"
                        class="min-h-9 rounded-sm border px-3"
                        :class="speed === s ? 'border-amber-400 text-amber-200' : 'border-slate-700 text-slate-300'"
                        @click="speed = s"
                    >
                        {{ s }}×
                    </button>
                    <button
                        type="button"
                        class="min-h-9 rounded-sm border border-slate-700 px-3 text-slate-200"
                        data-testid="siege-skip"
                        @click="skip"
                    >
                        Skip (Esc)
                    </button>
                </div>
            </section>

            <aside class="flex min-w-0 flex-col gap-3 text-sm">
                <section
                    v-if="over"
                    class="rounded-sm border p-3"
                    :class="siege.won ? 'border-emerald-600 bg-emerald-950/40' : 'border-rose-700 bg-rose-950/40'"
                    data-testid="siege-over"
                >
                    <h2 class="text-lg font-bold">{{ siege.won ? 'The core held!' : 'The core has fallen' }}</h2>
                    <p class="mt-1 text-slate-300">
                        You held {{ siege.held }}<template v-if="!siege.endless"> of {{ siege.waves }}</template> waves and defeated
                        {{ siege.kills }} enemies.
                    </p>
                    <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                        <Link
                            :href="route('siege.result', siege.uuid)"
                            class="text-amber-300 underline underline-offset-4"
                            data-testid="siege-result-link"
                            >Full result, what to try next, and a link to share</Link
                        >
                        <Link :href="route('siege.index')" class="text-amber-300 underline underline-offset-4">Play again</Link>
                    </p>
                </section>

                <section
                    v-if="siege.offer && !replaying && !over"
                    class="rounded-sm border border-fuchsia-500 bg-fuchsia-950/30 p-3"
                    data-testid="siege-offer"
                >
                    <h2 class="font-semibold text-fuchsia-200">Choose a boon</h2>
                    <p class="text-slate-300">The boss wave is behind you. One of these stays with you for the rest of the siege.</p>
                    <div class="mt-2 grid gap-2">
                        <button
                            v-for="b in siege.offer"
                            :key="b.id"
                            type="button"
                            class="min-h-12 rounded-sm border border-fuchsia-400/70 px-3 py-1 text-left hover:bg-fuchsia-400/10 disabled:opacity-50"
                            :disabled="busy"
                            :data-testid="`siege-boon-${b.id}`"
                            @click="send({ type: 'pick_boon', boon: b.id })"
                        >
                            <span class="block font-semibold text-fuchsia-100">{{ b.name }}</span>
                            <span class="block text-sm text-slate-300">{{ b.text }}</span>
                        </button>
                        <button
                            type="button"
                            class="min-h-10 rounded-sm border border-slate-600 px-3 text-slate-200"
                            :disabled="busy"
                            data-testid="siege-boon-skip"
                            @click="send({ type: 'skip_boon' })"
                        >
                            Take none · +{{ siege.skip_gold }} gold
                        </button>
                    </div>
                </section>

                <section v-if="report" class="rounded-sm border border-slate-800 bg-slate-900/60 p-3" data-testid="siege-report">
                    <h2 class="font-semibold">Wave {{ report.wave }}</h2>
                    <p class="text-slate-300">
                        {{ report.kills }} defeated<template v-if="report.leaked"
                            >, {{ report.leaked }} got through (−{{ report.lives_lost }} lives)</template
                        >. +{{ report.earned }} gold<template v-if="report.income"> ({{ report.income }} from Depots)</template>.
                        <template v-if="report.life_back"> The Revenant reaped {{ report.life_back }} back.</template>
                    </p>
                    <button type="button" class="mt-1 text-amber-300 hover:underline" data-testid="siege-watch" @click="watchWave">
                        Watch it again
                    </button>
                </section>

                <section
                    v-if="siege.next && !replaying && !over"
                    class="rounded-sm border border-amber-800 bg-amber-950/20 p-3"
                    data-testid="siege-next"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-semibold text-amber-200">Next: wave {{ siege.next.wave }}</h2>
                        <button
                            type="button"
                            class="min-h-10 rounded-sm border border-amber-400 bg-amber-400/15 px-4 font-semibold uppercase tracking-wide text-amber-100 hover:bg-amber-400/25 disabled:opacity-50"
                            :disabled="busy || !!siege.offer || iAmReady"
                            data-testid="siege-start"
                            @click="startWave"
                        >
                            {{ iAmReady ? 'Waiting for your partner…' : siege.coop && siege.coop.present > 1 ? 'Ready (Space)' : 'Send it (Space)' }}
                        </button>
                    </div>
                    <p class="mt-1 text-slate-300">
                        From the {{ siege.next.lanes.map((l) => LANE_NAMES[l]).join(', ')
                        }}<template v-if="siege.next.boss">, led by {{ siege.next.boss }}</template
                        >. The dashed line is the way they will walk.
                    </p>
                    <button
                        v-if="siege.champion_hex"
                        type="button"
                        class="mt-2 min-h-10 w-full rounded-sm border px-3 py-1 text-left disabled:opacity-50"
                        :class="
                            siege.armed ? 'border-amber-300 bg-amber-400/15 text-amber-100' : 'border-slate-600 text-slate-100 hover:border-amber-400'
                        "
                        :disabled="busy || siege.ability_cd > 0"
                        :aria-pressed="siege.armed"
                        data-testid="siege-arm"
                        @click="send({ type: 'arm_ability' })"
                    >
                        <span class="block font-semibold"
                            >{{ siege.champion.ability.name }} ·
                            {{
                                siege.ability_cd > 0
                                    ? `resting ${siege.ability_cd} more wave${siege.ability_cd > 1 ? 's' : ''}`
                                    : siege.armed
                                      ? 'armed'
                                      : 'ready: arm it'
                            }}</span
                        >
                        <span class="block text-xs text-slate-300"
                            >{{ siege.champion.ability.text }} Goes off once, when {{ siege.champion.ability.min }} enemies (or a boss) are in
                            reach.</span
                        >
                    </button>
                    <p
                        v-if="siege.next.mutator"
                        class="mt-2 rounded-sm border border-fuchsia-500/60 bg-fuchsia-500/10 px-2 py-1 text-fuchsia-100"
                        data-testid="siege-mutator"
                    >
                        <span class="font-semibold">{{ siege.next.mutator.name }}.</span> {{ siege.next.mutator.text }}
                    </p>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        <li
                            v-for="g in siege.next.groups"
                            :key="g.unit"
                            class="flex items-center gap-1 rounded-sm border px-2 py-1"
                            :class="g.boss ? 'border-rose-500 text-rose-200' : 'border-slate-700 text-slate-200'"
                        >
                            <UnitIcon :id="g.unit" :size="16" /> {{ g.count }}× {{ g.name }}
                            <span
                                class="text-xs text-slate-300"
                                :title="`Each: ${g.hp} health, ${g.armor} armour, ${g.speed} tiles a second; ${g.leak} ${g.leak > 1 ? 'lives' : 'life'} if it gets through.`"
                                >· {{ g.hp }} hp<template v-if="g.armor"> · {{ g.armor }} armour</template> · {{ g.speed }}/s</span
                            >
                            <span
                                v-if="TRAIT[g.kind] ?? TRAIT[g.perk ?? '']"
                                class="text-xs text-amber-200"
                                :title="TRAIT_TEXT[g.kind] ?? TRAIT_TEXT[g.perk ?? '']"
                                >· {{ TRAIT[g.kind] ?? TRAIT[g.perk ?? ''] }}</span
                            >
                        </li>
                    </ul>
                    <p class="mt-2 text-slate-300" data-testid="siege-scout">
                        {{ siege.next.count }} enemies, {{ siege.next.total_hp.toLocaleString() }} health in all; {{ siege.next.at_stake }}
                        {{ siege.next.at_stake > 1 ? 'lives' : 'life' }} if every one got through.
                        <template v-if="siege.next.after">
                            Scouts see wave {{ siege.next.after.wave }} coming from the
                            {{ siege.next.after.lanes.map((l) => LANE_NAMES[l]).join(', ')
                            }}<template v-if="siege.next.after.mutator"> ({{ siege.next.after.mutator }})</template
                            ><template v-if="siege.next.after.boss">, led by {{ siege.next.after.boss }}</template
                            >.
                        </template>
                    </p>
                </section>

                <section v-if="!replaying && !over" class="rounded-sm border border-slate-800 bg-slate-900/60 p-3" data-testid="siege-tile">
                    <template v-if="edge">
                        <p class="font-semibold">
                            Barricade
                            <span class="text-slate-400">{{ siege.barricades.length }} of {{ siege.max_barricades }} standing</span>
                        </p>
                        <p class="text-slate-300">{{ siege.catalogue.barricade.text }}</p>
                        <button
                            v-if="standing"
                            type="button"
                            class="mt-2 min-h-10 rounded-sm border border-slate-600 px-3 text-slate-200"
                            :disabled="busy"
                            data-testid="siege-wall-sell"
                            @click="send({ type: 'sell_wall', hex: edge[0], to: edge[1] }, () => (edge = null))"
                        >
                            Sell · +{{ standing.refund }}
                        </button>
                        <button
                            v-else
                            type="button"
                            class="mt-2 min-h-10 rounded-sm border border-amber-500 px-3 text-amber-100 disabled:opacity-50"
                            :disabled="busy || siege.gold < wallCost || wallsFull"
                            data-testid="siege-wall-build"
                            @click="send({ type: 'build_wall', hex: edge[0], to: edge[1] }, () => (edge = null))"
                        >
                            Build here · {{ wallCost }} gold
                            <span v-if="wallsFull" class="block text-xs text-slate-300">{{
                                siege.max_barricades ? `Sell one first: only ${siege.max_barricades} may stand.` : 'No barricades this week.'
                            }}</span>
                        </button>
                    </template>
                    <template v-else-if="!selected">
                        <div class="flex items-center gap-3">
                            <ChampionPortrait :id="siege.champion.id" :size="44" colour="#fbbf24" />
                            <div>
                                <p class="font-semibold">{{ siege.champion.name }}</p>
                                <p class="text-slate-300">{{ siege.champion.text }}</p>
                            </div>
                        </div>
                        <p class="mt-2 text-slate-300">
                            {{
                                siege.champion_hex
                                    ? 'Pick a tile to build on it, or to move your Champion there.'
                                    : 'Pick a tile to set your Champion down.'
                            }}
                            Everything that stands on a tile blocks it, except a Mine; Barricades stand on the edges between tiles.
                        </p>
                    </template>
                    <template v-else-if="structure">
                        <p class="font-semibold">
                            {{ siege.catalogue[structure.kind].name }}
                            <span v-if="siege.catalogue[structure.kind].levels.length > 1" class="text-slate-400">level {{ structure.level }}</span>
                        </p>
                        <p class="text-slate-300">{{ siege.catalogue[structure.kind].text }}</p>
                        <p class="mt-1 text-slate-200">{{ levelText(structure.kind, structure.level) }}</p>
                        <p v-if="PERK_TEXT[siege.catalogue[structure.kind].levels[structure.level - 1]?.perk ?? '']" class="text-xs text-slate-300">
                            {{ PERK_TEXT[siege.catalogue[structure.kind].levels[structure.level - 1]?.perk ?? ''] }}
                        </p>
                        <div v-if="isShooter(structure.kind)" class="mt-2" data-testid="siege-aim">
                            <p class="text-xs text-slate-300">Aims at</p>
                            <div class="mt-1 flex flex-wrap gap-1" role="group" aria-label="What it aims at first">
                                <button
                                    v-for="m in siege.targeting"
                                    :key="m"
                                    type="button"
                                    class="min-h-9 rounded-sm border px-2 text-xs"
                                    :class="
                                        structure.target === m
                                            ? 'border-amber-300 bg-amber-400/15 text-amber-100'
                                            : 'border-slate-600 text-slate-200 hover:border-amber-400'
                                    "
                                    :aria-pressed="structure.target === m"
                                    :disabled="busy"
                                    :data-testid="`siege-aim-${m}`"
                                    :title="AIM[m]?.text"
                                    @click="send({ type: 'set_target', hex: selected, mode: m })"
                                >
                                    {{ AIM[m]?.name ?? m }}
                                </button>
                            </div>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <button
                                v-if="structure.level < siege.catalogue[structure.kind].levels.length"
                                type="button"
                                class="min-h-10 rounded-sm border border-amber-500 px-3 text-amber-100 disabled:opacity-50"
                                :disabled="busy || siege.gold < cost(structure.kind, structure.level + 1)"
                                data-testid="siege-upgrade"
                                @click="send({ type: 'upgrade', hex: selected })"
                            >
                                Upgrade · {{ cost(structure.kind, structure.level + 1) }} gold
                                <span class="block text-xs text-slate-300">{{ levelText(structure.kind, structure.level + 1) }}</span>
                            </button>
                            <button
                                type="button"
                                class="min-h-10 rounded-sm border border-slate-600 px-3 text-slate-200"
                                :disabled="busy"
                                data-testid="siege-sell"
                                @click="send({ type: 'sell', hex: selected }, () => (selected = null))"
                            >
                                Sell · +{{ structure.refund }}
                            </button>
                        </div>
                    </template>
                    <template v-else-if="isPartner && siege.partner">
                        <p class="font-semibold">{{ siege.partner.name }} <span class="text-fuchsia-200">(your partner's Champion)</span></p>
                        <p class="text-slate-300">They move it and arm its ability; you cannot. It shoots with the rest.</p>
                    </template>
                    <template v-else-if="isChampion">
                        <p class="font-semibold">{{ siege.champion.name }}</p>
                        <p class="text-slate-300">{{ siege.champion.text }} {{ siege.champion.damage }} damage, range {{ siege.champion.range }}.</p>
                        <p class="mt-1 text-slate-300">
                            <span class="text-amber-200">{{ siege.champion.ability.name }}:</span> {{ siege.champion.ability.text }}
                        </p>
                        <p class="mt-1 text-slate-400">Pick another tile to move there, free, between waves.</p>
                        <div class="mt-2" data-testid="siege-aim">
                            <p class="text-xs text-slate-300">Aims at</p>
                            <div class="mt-1 flex flex-wrap gap-1" role="group" aria-label="What it aims at first">
                                <button
                                    v-for="m in siege.targeting"
                                    :key="m"
                                    type="button"
                                    class="min-h-9 rounded-sm border px-2 text-xs"
                                    :class="
                                        siege.champion_target === m
                                            ? 'border-amber-300 bg-amber-400/15 text-amber-100'
                                            : 'border-slate-600 text-slate-200 hover:border-amber-400'
                                    "
                                    :aria-pressed="siege.champion_target === m"
                                    :disabled="busy"
                                    :data-testid="`siege-aim-${m}`"
                                    :title="AIM[m]?.text"
                                    @click="send({ type: 'set_target', hex: selected, mode: m })"
                                >
                                    {{ AIM[m]?.name ?? m }}
                                </button>
                            </div>
                        </div>
                    </template>
                    <template v-else-if="tile && tile.buildable">
                        <p class="font-semibold">
                            Tile {{ selected
                            }}<span v-if="tile.terrain !== 'plain'" class="text-slate-400"> · {{ tile.terrain.replace('_', ' ') }}</span>
                        </p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <button
                                v-for="k in KINDS"
                                :key="k"
                                type="button"
                                class="min-h-12 rounded-sm border border-slate-600 px-2 py-1 text-left hover:border-amber-400 disabled:opacity-50"
                                :disabled="busy || siege.gold < cost(k)"
                                :title="siege.catalogue[k].text"
                                :data-testid="`siege-build-${k}`"
                                @click="send({ type: 'build', kind: k, hex: selected })"
                            >
                                <span class="block font-semibold">{{ siege.catalogue[k].name }}</span>
                                <span class="block text-xs text-amber-200">{{ cost(k) }} gold</span>
                            </button>
                        </div>
                        <button
                            type="button"
                            class="mt-2 min-h-10 w-full rounded-sm border border-amber-500 px-3 text-amber-100"
                            :disabled="busy"
                            data-testid="siege-place"
                            @click="send({ type: 'place', hex: selected })"
                        >
                            {{ siege.champion_hex ? 'Move' : 'Set' }} {{ siege.champion.name }} here
                        </button>
                    </template>
                    <p v-else class="text-slate-300">Nothing can stand there.</p>
                    <div v-if="selected && !edge && tile && !replaying" class="mt-3 border-t border-slate-800 pt-3">
                        <button
                            type="button"
                            class="min-h-10 w-full rounded-sm border px-3 text-left disabled:opacity-50"
                            :class="
                                picking ? 'border-amber-300 bg-amber-400/15 text-amber-100' : 'border-slate-600 text-slate-100 hover:border-amber-400'
                            "
                            :disabled="busy || (wallsFull && !picking)"
                            data-testid="siege-wall-pick"
                            @click="picking = !picking"
                        >
                            <span class="block font-semibold">Barricade · {{ wallCost }} gold</span>
                            <span class="block text-xs text-slate-300">
                                {{
                                    picking
                                        ? 'Now click one of the bright edges round this tile.'
                                        : wallsFull
                                          ? `All ${siege.max_barricades} are standing: sell one first.`
                                          : `Goes on an edge between tiles (${siege.barricades.length} of ${siege.max_barricades} standing).`
                                }}
                            </span>
                        </button>
                    </div>
                    <p v-if="error" class="mt-2 text-rose-300" role="alert" data-testid="siege-error">{{ error }}</p>
                </section>

                <section v-if="siege.boons.length" class="rounded-sm border border-slate-800 bg-slate-900/60 p-3" data-testid="siege-boons">
                    <h2 class="font-semibold">Boons</h2>
                    <ul class="mt-1 space-y-0.5 text-slate-300">
                        <li v-for="b in siege.boons" :key="b.id">
                            <span class="text-fuchsia-200">{{ b.name }}</span> · {{ b.text }}
                        </li>
                    </ul>
                </section>

                <details class="rounded-sm border border-slate-800 p-3 text-slate-300">
                    <summary class="cursor-pointer text-slate-200">How it works</summary>
                    <p class="mt-1">
                        The enemy comes in at the red corners and walks the shortest way to the Reactor Core; Forest takes twice as long to cross.
                        Each one that gets through costs lives (more for the strong ones and bosses). Towers and your Champion shoot the enemy nearest
                        the core. Barricades stand on the edges between tiles (a few at a time) and make the way in longer, but never close it, and
                        not everyone walks round them: fliers go over, siege units hammer a barricade down (it stays wrecked), Field Medics mend the
                        enemy near them and Standard Bearers hurry it along. Defeated enemies pay gold, and so does every wave you hold. After every
                        fifth wave you choose one of three boons to keep.
                    </p>
                </details>
            </aside>
        </div>
    </SiteLayout>
</template>
