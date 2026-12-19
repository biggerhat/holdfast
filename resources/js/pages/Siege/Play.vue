<script setup lang="ts">
/** what makes an enemy different, as the next-wave list says it */
const AIM: Record<string, { name: string; text: string }> = {
    first: { name: 'Nearest the core', text: 'The default: whoever is closest to getting through.' },
    last: { name: 'Farthest back', text: 'Whoever has only just come in.' },
    strongest: { name: 'Toughest', text: 'The one with the most health left.' },
    weakest: { name: 'Frailest', text: 'The one with the least health left: finish them off.' },
    flyers: { name: 'Fliers first', text: 'Fliers if there are any, then the nearest.' },
};
const isShooter = (kind: StructureKind) => kind === 'post' || props.catalogue[kind].levels[0]?.every !== undefined;
const TRAIT: Record<string, string> = {
    leap: 'vaults barricades',
    fly: 'flies',
    break: 'breaks barricades',
    heal: 'mends',
    rally: 'rallies',
    ladder: 'bridges walls',
    tunnel: 'digs in',
    artillery: 'shells towers',
};
const TRAIT_TEXT: Record<string, string> = {
    leap: 'Jumps barricades, but towers and other buildings still have to be broken or walked round.',
    ladder: 'Docks against a wall and bridges it: everyone crosses for a few seconds.',
    tunnel: 'Surfaces a while after the rest, beside your thickest defences.',
    artillery: 'Stops within a few tiles of your biggest knot of towers and shells it.',
    fly: 'Goes over barricades and towers.',
    break: 'Goes for walls and towers: stops to hammer one down, and it stays rubble for a while.',
    heal: 'Mends the enemies near it every couple of seconds.',
    rally: 'Enemies beside it walk faster.',
};
import QuitButton from '@/components/game/QuitButton.vue';
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import UnitIcon from '@/components/gauntlet/UnitIcon.vue';
import SiegeBoard from '@/components/siege/SiegeBoard.vue';
import { useGameSync } from '@/composables/useGameSync';
import { siegeArt } from '@/lib/siegeArt';
import { play, soundOn } from '@/lib/sound';
import SiteLayout from '@/components/site/SiteLayout.vue';
import type { SiegeBoardData, SiegeCatalogue, SiegeState, SiegeWave, StructureKind } from '@/types/siege';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

defineOptions({ layout: SiteLayout });

const props = defineProps<{
    siege: SiegeState;
    /** the last wave's replay: its own prop, so a reload need not carry it (see `SiegeController::show`) */
    last: SiegeWave | null;
    /** the version alone, which a poll asks for */
    sync: { version: number };
    board: SiegeBoardData;
    catalogue: SiegeCatalogue;
}>();
const page = usePage();
const error = computed(() => (page.props.errors as Record<string, string> | undefined)?.action ?? null);

const selected = ref<string | null>(null);
/** the site's own header is sticky too: the strip with the lives and gold hangs beneath it on a small screen */
const headerH = ref(56);
const measureHeader = () => (headerH.value = Math.round(document.querySelector('header')?.getBoundingClientRect().height ?? 56));
/** the Barricade button was pressed: the edges round the selected tile are lit to pick one */
const picking = ref(false);
/** a barricade stands on the edge between two tiles: the edge picked, or a standing barricade */
const edge = ref<[string, string] | null>(null);
const boardView = ref<InstanceType<typeof SiegeBoard> | null>(null);
/** what the enemy has in mind, drawn on the board: nothing, the routes each kind will take, or what every tile costs them */
const overlay = ref<'off' | 'routes' | 'cost'>('off');
const overlayKind = ref('walk');
const OVERLAYS = [
    { id: 'off', name: 'Off' },
    { id: 'routes', name: 'Routes' },
    { id: 'cost', name: 'Cost map' },
] as const;
const KIND_NAMES: Record<string, string> = { walk: 'Infantry', break: 'Rams', leap: 'Skirmishers', fly: 'Fliers' };
const overlayKinds = computed(() => Object.keys(props.siege.next?.flow ?? {}));
const sheetOpen = computed(() => !!selected.value || !!edge.value);
/** on a small screen the sheet covers the foot of the page: scroll so the picked tile (or edge) stays above it */
const reveal = async () => {
    if (!small() || !sheetOpen.value) return;
    await nextTick();
    await new Promise((r) => setTimeout(r, 60));
    const sheet = document.querySelector('[data-testid="siege-tile"]')?.getBoundingClientRect();
    const target = (
        (edge.value ? document.querySelector(`[data-edge="${edgeId.value}"], [data-barricade="${edgeId.value}"]`) : null) ??
        document.querySelector(`[data-hex="${selected.value}"]`)
    )?.getBoundingClientRect();
    if (!sheet || !target) return;
    const over = target.bottom - (sheet.top - 12);
    const under = headerH.value + 52 - target.top; // not behind the site header and the sticky strip at the top either
    if (over > 0) window.scrollBy({ top: over, behavior: 'smooth' });
    else if (under > 0) window.scrollBy({ top: -under, behavior: 'smooth' });
};
watch([selected, edge, picking], reveal);
const closeSheet = () => {
    selected.value = null;
    edge.value = null;
    picking.value = false;
};
const busy = ref(false);
const ACTION_SOUND: Record<string, Parameters<typeof play>[0]> = {
    build: 'buy',
    build_wall: 'buy',
    upgrade_wall: 'level',
    repair: 'place',
    repair_all: 'place',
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
        // the replay is the big part of the page and only a wave changes it
        only: action.type === 'start_wave' ? ['siege', 'last', 'sync'] : ['siege', 'sync'],
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            busy.value = false;
            after?.();
        },
    });
};

// what stands on the selected tile
const tile = computed(() => props.board.tiles.find((t) => t.hex === selected.value) ?? null);
const structure = computed(() => props.siege.structures.find((s) => s.hex === selected.value) ?? null);
const partnerHere = computed(() => (selected.value === null ? null : (props.siege.partners.find((p) => p.hex === selected.value) ?? null)));
const isChampion = computed(() => selected.value !== null && props.siege.champion_hex === selected.value);
const ALL_KINDS: StructureKind[] = ['tower', 'post', 'frost', 'mortar', 'arc', 'oil', 'moat', 'depot', 'mine'];
const KINDS = computed(() => ALL_KINDS.filter((k) => !props.siege.allowed || props.siege.allowed.includes(k)));
/** a small picture of a kind for the build buttons and the tile panel: a Post is the viewer's own Champion's, a structure on the tile its owner's */
const kindArt = (kind: string, seat?: number) => {
    const you = props.siege.coop?.you ?? 1;
    const id = !seat || seat === you ? props.siege.champion.id : props.siege.partners.find((p) => p.seat === seat)?.id;

    return siegeArt(kind, id);
};
const cost = (kind: StructureKind, level = 1) => props.catalogue[kind].levels[level - 1]?.cost ?? 0;
const PERK_TEXT: Record<string, string> = {
    slow: 'Slows what it hits to half speed for two seconds.',
    blast: 'Hits the target and everyone beside it.',
    chain: 'Its bolt jumps to a second enemy beside the first for half damage.',
    oil: 'Hurts only enemies that are breaking something down.',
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
    const l = props.catalogue[kind].levels[level - 1];
    if (!l) return '';
    if (l.damage !== undefined && l.range !== undefined)
        return `${l.damage} damage, range ${l.range}, every ${(l.every! / 10).toFixed(1)}s${l.hp ? `, ${l.hp} health` : ''}`;
    if (l.pct !== undefined) return `${l.pct}% of your Champion's damage, with its reach, rate and perk`;
    if (l.damage !== undefined) return `${l.damage} damage`;
    if (l.income !== undefined) return `+${l.income} gold a wave`;
    if (kind === 'barricade' && l.hp) return `${l.hp} health`;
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
    const w = props.last;
    if (!w) return;
    if (w.shots.some(([t]) => t > from && t <= to)) play('shot');
    // the horn goes up when they first strike a wall or tower: that is where they are breaking in
    if ((w.breaches ?? []).some(([t]) => t > from && t <= to)) play('horn');
    if ((w.fallen ?? []).some(([t]) => t > from && t <= to)) play('death');
    if ((w.smashes ?? []).some(([t]) => t > from && t <= to)) play('hit');
    for (const e of w.enemies) {
        const [t, how] = e.end ?? [-1, ''];
        if (t > from && t <= to) play(how === 'leaked' ? 'leak' : 'death');
    }
};
const frame = (now: number) => {
    const w = props.last;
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
    if (!props.last) return;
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
// co-op: the others' moves arrive by the game's channel, and a wave any of you sends is watched by all
if (props.siege.coop) useGameSync(props.siege.uuid, () => props.siege.version, ['siege'], 'sync');
// a co-op board grows when the host begins: the map this page was sent in the lobby is the old size, so fetch the new one
watch(
    () => props.siege.map_radius,
    (radius) => {
        if (radius !== props.board.radius) router.reload({ only: ['board'] });
    },
);
// a wave was fought (here or by the others): the reload that said so left the replay out, so fetch it
watch(
    () => props.siege.last_wave,
    (wave) => {
        if (wave && wave !== props.last?.wave) router.reload({ only: ['last'] });
    },
);
const startWave = () => {
    if (iAmReady.value) {
        send({ type: 'unready' });
        return;
    }
    if (needsVote.value) return;
    play('horn');
    send({ type: 'start_wave' }, props.siege.coop ? undefined : () => watchWave());
};
watch(
    () => props.last?.wave,
    (now, before) => {
        if (props.siege.coop && now && now !== before && !replaying.value) watchWave();
    },
);
const iAmReady = computed(() => !!props.siege.coop && props.siege.coop.ready.includes(props.siege.coop.you));
/** a co-op siege is in its lobby until the host begins it: nobody builds, and the board is laid out for who came */
const lobby = computed(() => !!props.siege.coop?.open);
const waitingFor = computed(() => (props.siege.coop ? props.siege.coop.present - props.siege.coop.ready.length : 0));
const readyLabel = computed(() => {
    if (!iAmReady.value && needsVote.value) return 'Vote first';
    if (!iAmReady.value) return props.siege.coop && props.siege.coop.present > 1 ? 'Ready' : 'Send it';
    return waitingFor.value === 1 ? 'Waiting for 1 more · take back' : `Waiting for ${waitingFor.value} more · take back`;
});
const begin = () => send({ type: 'begin' });
/** The Lapse: your role, the vote and a plant's sabotage. A defender voted out or gone watches. */
const lapse = computed(() => props.siege.lapse);
const isPlant = computed(() => lapse.value?.you === 'plant');
/** voted out, you are a ghost: no Champion and no say on the wave, but you keep your purse, build and vote on boons */
const ghost = computed(() => !!lapse.value?.ghost);
const idle = computed(() => lobby.value || ghost.value);
/** the table votes before this wave (every third): everyone names someone or abstains before they may ready up */
const voteWave = computed(() => !!lapse.value?.vote_wave && !lobby.value && !props.siege.finished);
const iVoted = computed(() => !!lapse.value?.voted);
const needsVote = computed(() => voteWave.value && !iVoted.value && !ghost.value);
const votedSeats = computed(() => new Set([...Object.keys(lapse.value?.ballots ?? {}).map(Number), ...(lapse.value?.abstained ?? [])]));
const seatsVoting = computed(() => 1 - Number(ghost.value) + props.siege.partners.filter((p) => !p.out).length);
const votesFor = (seat: number) => Object.values(lapse.value?.ballots ?? {}).filter((s) => s === seat).length;
const myVote = computed(() => lapse.value?.ballots[String(props.siege.coop?.you)] ?? 0);
const vote = (seat: number) => send({ type: 'vote', seat: String(myVote.value === seat ? 0 : seat) });
const abstain = () => send({ type: 'abstain' });
/** the sale is the builder's: at a table of several nobody else may sell what you built */
const canSell = (owner: number | null) => !props.siege.coop || owner === null || owner === props.siege.coop.you;
const ownerName = (owner: number | null) =>
    owner === null ? '' : owner === props.siege.coop?.you ? 'you' : props.siege.partners.find((p) => p.seat === owner)?.player || `defender ${owner}`;
/** the boons: your vote, and what each has so far */
const myBoonVote = computed(() => props.siege.my_boon_vote);
const boonVotesCast = computed(() => (props.siege.offer ?? []).reduce((n, b) => n + (b.votes?.length ?? 0), 0) + props.siege.skip_votes.length);
/** who the table is naming: each name with the people who voted for them */
const ballotLines = computed(() => {
    const name = (seat: number) =>
        seat === props.siege.coop?.you ? 'You' : props.siege.partners.find((p) => p.seat === seat)?.player || `Defender ${seat}`;
    const byTarget = new Map<number, number[]>();
    for (const [by, target] of Object.entries(lapse.value?.ballots ?? {})) byTarget.set(target, [...(byTarget.get(target) ?? []), Number(by)]);
    return [...byTarget.entries()]
        .sort((x, y) => y[1].length - x[1].length)
        .map(([target, voters]) => ({ target, name: name(target), voters: voters.map(name) }));
});
/** the host takes a silent defender off a plain co-op siege: the first press asks, the second does it */
const removing = ref<number | null>(null);
const removeDefender = (seat: number) => {
    if (removing.value !== seat) {
        removing.value = seat;
        return;
    }
    removing.value = null;
    send({ type: 'remove', seat: String(seat) });
};
const skim = (seat: number) => send({ type: 'skim', seat: String(seat) });
const SHOOTERS = ['tower', 'post', 'frost', 'mortar', 'arc'];
const roleName = (r: string | null) => (r === 'plant' ? 'a plant' : r === 'defender' ? 'a defender' : null);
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
    if (e.key === ' ' && !replaying.value && !props.siege.finished && !idle.value && !needsVote.value) {
        e.preventDefault();
        startWave();
    }
};
onMounted(() => {
    window.addEventListener('keydown', onKey);
    window.addEventListener('resize', measureHeader);
    measureHeader();
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    window.removeEventListener('resize', measureHeader);
    cancelAnimationFrame(raf);
});

const shown = computed(() =>
    replaying.value && props.last
        ? {
              lives: props.last.before.lives,
              gold: props.last.before.gold,
              wave: props.last.wave - 1,
              kills: props.siege.kills - props.last.kills,
          }
        : { lives: props.siege.lives, gold: props.siege.gold, wave: props.siege.wave, kills: props.siege.kills },
);
const report = computed(() => (!replaying.value && props.last ? props.last : null));
const over = computed(() => props.siege.finished && !replaying.value);
/** who the last wave's vote sent away: a name, or "You" */
const expelledWho = computed(() => {
    const gone = report.value?.expelled;
    if (!gone) return '';
    return props.siege.partners.find((p) => p.seat === gone.seat)?.player || (gone.seat === props.siege.coop?.you ? 'You' : 'A defender');
});
const LANE_NAMES = ['north-east', 'east', 'south', 'south-west', 'west', 'north'];
const pick = (hex: string) => {
    if (replaying.value) return;
    edge.value = null;
    picking.value = false;
    selected.value = selected.value === hex ? null : hex;
};
// a barricade stands on the edge between two tiles: pick one of the edges round the selected tile (or a standing barricade)
const edgeId = computed(() => (edge.value ? (edge.value[0] <= edge.value[1] ? edge.value.join('|') : `${edge.value[1]}|${edge.value[0]}`) : null));
const standing = computed(() => props.siege.barricades.find((b) => b.edge === edgeId.value) ?? null);
const pickEdge = (a: string, b: string) => {
    if (replaying.value) return;
    edge.value = edgeId.value === (a <= b ? `${a}|${b}` : `${b}|${a}`) ? null : [a, b];
};
const wallCost = computed(() => cost('barricade'));
const wallRepair = computed(() => standing.value?.repair ?? 0);
const warnText = (w: { kind: string; count: number; tile: string | null; seconds: number | null }) =>
    w.kind === 'tunnel'
        ? `${w.count} Tunneler${w.count > 1 ? 's' : ''} will surface at ${w.tile ?? 'a tile beside your defences'} about ${w.seconds}s in (marked on the board).`
        : w.kind === 'ladder'
          ? `${w.count} Siege Tower${w.count > 1 ? 's' : ''}: a wall they dock against can be crossed for ${w.seconds}s.`
          : `${w.count} Catapult${w.count > 1 ? 's' : ''} will shell the knot of towers around ${w.tile ?? 'your defences'}.`;
const small = () => typeof window !== 'undefined' && window.matchMedia('(max-width: 1023px)').matches;
watch(picking, (on) => {
    if (on && selected.value && small()) boardView.value?.focusOn(selected.value);
});
const wallsFull = computed(() => props.siege.barricades.length >= props.siege.max_barricades);
</script>

<template>
    <Head :title="`Siege · wave ${shown.wave + 1}`" />
    <h1 class="sr-only">Siege</h1>
    <div class="mx-auto grid max-w-6xl gap-4 px-3 py-4 max-lg:pb-28 lg:grid-cols-[1fr_20rem]">
        <section class="min-w-0">
            <div
                class="mb-2 flex flex-wrap items-center gap-x-5 gap-y-1 text-sm max-lg:sticky max-lg:z-10 max-lg:-mx-3 max-lg:bg-slate-950/95 max-lg:px-3 max-lg:py-1.5"
                :style="{ top: `${headerH}px` }"
                data-testid="siege-hud"
            >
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
                <p v-if="lobby" class="font-semibold text-amber-100">
                    <template v-if="lapse"
                        >The Lapse needs {{ siege.coop.min }} to {{ siege.coop.max }} defenders, and some of them are not what they seem.
                    </template>
                    Gathering defenders: {{ siege.coop.present }} of {{ siege.coop.max }}. The board is laid out when the host begins, and grows with
                    the number who came (this many: radius {{ siege.coop.radius }}).
                </p>
                <p v-else class="text-slate-200">
                    Co-op: you share the board and the lives, each with a Champion and a purse of your own.
                    {{ siege.coop.ready.length }} of {{ siege.coop.present }} ready for the next wave.
                </p>
                <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-slate-300" data-testid="siege-defenders">
                    <li>
                        <span class="font-semibold text-amber-200">You</span> · {{ siege.champion.name }} · {{ siege.gold }} gold
                        <span v-if="!lobby && iAmReady" class="text-emerald-300">✓ ready</span>
                    </li>
                    <li v-for="p in siege.partners" :key="p.seat" :class="{ 'opacity-60': p.out }">
                        <span class="font-semibold text-fuchsia-200">{{ p.player || `Defender ${p.seat}` }}</span> · {{ p.name }}
                        <template v-if="!lobby && !p.out && p.gold !== null">· {{ p.gold }} gold</template>
                        <span v-if="!lobby && p.ready" class="text-emerald-300">✓ ready</span>
                        <span v-if="p.role" class="text-amber-200" :data-testid="`siege-role-${p.seat}`">
                            · {{ p.out ? 'out' : '' }} {{ roleName(p.role) }}
                        </span>
                        <span v-else-if="p.out" class="text-slate-400">· off the siege</span>
                        <button
                            v-if="!lapse && siege.coop.host && !p.out && !over"
                            type="button"
                            class="ml-1 min-h-8 rounded-sm border px-2 text-xs"
                            :class="removing === p.seat ? 'border-rose-400 bg-rose-400/20 text-rose-100' : 'border-slate-600 text-slate-300'"
                            :disabled="busy"
                            :data-testid="`siege-remove-${p.seat}`"
                            @click="removeDefender(p.seat)"
                        >
                            {{ removing === p.seat ? 'Sure? Remove them' : 'Remove' }}
                        </button>
                        <span v-if="voteWave && !p.out && votedSeats.has(p.seat)" class="ml-1 text-slate-300" :data-testid="`siege-voted-${p.seat}`">
                            · voted
                        </span>
                        <template v-if="lapse && !lobby && !p.out && !ghost && !over">
                            <button
                                v-if="voteWave"
                                type="button"
                                class="ml-1 min-h-8 rounded-sm border px-2 text-xs"
                                :class="myVote === p.seat ? 'border-rose-400 bg-rose-400/20 text-rose-100' : 'border-slate-600 text-slate-200'"
                                :disabled="busy"
                                :data-testid="`siege-vote-${p.seat}`"
                                @click="vote(p.seat)"
                            >
                                {{ myVote === p.seat ? 'Voted out' : 'Vote out'
                                }}<template v-if="votesFor(p.seat)"> · {{ votesFor(p.seat) }}</template>
                            </button>
                            <button
                                v-if="isPlant && lapse.sabotage"
                                type="button"
                                class="ml-1 min-h-8 rounded-sm border border-rose-500/70 px-2 text-xs text-rose-200"
                                :disabled="busy"
                                :data-testid="`siege-skim-${p.seat}`"
                                @click="skim(p.seat)"
                            >
                                Skim {{ lapse.skim_gold }}
                            </button>
                        </template>
                    </li>
                </ul>
                <div
                    v-if="voteWave"
                    class="mt-2 flex flex-wrap items-center gap-2 rounded-sm border border-rose-500/50 bg-rose-500/10 px-3 py-2 text-rose-100"
                    data-testid="siege-vote-banner"
                >
                    <span>
                        The table votes before wave {{ siege.wave + 1 }}: name someone, or abstain. {{ votedSeats.size }} of {{ seatsVoting }} have
                        voted.
                    </span>
                    <button
                        v-if="!ghost"
                        type="button"
                        class="min-h-8 rounded-sm border px-2 text-xs"
                        :class="iVoted && !myVote ? 'border-slate-300 bg-slate-300/20 text-slate-50' : 'border-slate-500 text-slate-200'"
                        :disabled="busy"
                        data-testid="siege-abstain"
                        @click="abstain"
                    >
                        {{ iVoted && !myVote ? 'Abstaining' : 'Abstain' }}
                    </button>
                </div>
                <p v-if="lapse && ballotLines.length" class="mt-1 text-slate-300" data-testid="siege-ballots">
                    Named so far:
                    <template v-for="(b, i) in ballotLines" :key="b.target">
                        <span v-if="i"> · </span><span class="font-semibold text-rose-200">{{ b.name }}</span> ← {{ b.voters.join(', ') }}
                    </template>
                    (more than half of the table sends one away when the wave goes, whatever they are)
                </p>
                <details v-if="siege.log.length" class="mt-2 text-slate-300" data-testid="siege-log">
                    <summary class="cursor-pointer text-slate-200">Table log</summary>
                    <ul class="mt-1 space-y-0.5">
                        <li v-for="(l, i) in siege.log" :key="i">
                            <span class="text-slate-400">Wave {{ l.wave }}:</span> {{ l.text }}
                        </li>
                    </ul>
                </details>
                <div
                    v-if="lapse && !lobby"
                    class="mt-2 rounded-sm border px-3 py-2"
                    :class="isPlant ? 'border-rose-500/60 bg-rose-500/10 text-rose-100' : 'border-slate-600 bg-slate-950/50 text-slate-200'"
                    data-testid="siege-role"
                >
                    <template v-if="lapse.ghost">
                        <p class="font-semibold">You were voted out: you are a ghost.</p>
                        <p>
                            You have no Champion on the board and no say on when a wave goes or who is named, but you keep your purse and what you
                            built: build, mend and upgrade, and vote on the boons.
                        </p>
                    </template>
                    <template v-else-if="lapse.out_of_it">You are off the siege.</template>
                    <template v-else-if="isPlant">
                        <p class="font-semibold">You are a plant.</p>
                        <p>
                            Let the core fall, and do not get caught: you win when the plants are as many as the defenders left. Once a wave you may
                            jam a tower (it holds its fire; the table is only told that one went quiet) or skim {{ lapse.skim_gold }} gold from a
                            defender.
                            <template v-if="lapse.plants && lapse.plants.length > 1">
                                The other plant{{ lapse.plants.length > 2 ? 's are' : ' is' }}
                                {{
                                    lapse.plants
                                        .filter((s) => s !== siege.coop!.you)
                                        .map((s) => siege.partners.find((p) => p.seat === s)?.player || `defender ${s}`)
                                        .join(', ')
                                }}.
                            </template>
                        </p>
                    </template>
                    <template v-else>
                        <p class="font-semibold">You are a defender.</p>
                        <p>
                            Some of you are plants. Watch what is built and who loses gold. Every {{ lapse.vote_every }} waves, before it is sent, the
                            whole table must vote (or abstain): more than half naming one seat sends them away, plant or not, and everyone learns what
                            they were. Catch a plant and every defender is paid {{ lapse.expel_bonus }} gold; send away a defender and you are one
                            short.
                        </p>
                    </template>
                    <p v-if="lapse.skimmed" class="mt-1 text-amber-200" data-testid="siege-skimmed">
                        Someone skimmed {{ lapse.skimmed }} gold from your purse.
                    </p>
                    <p v-if="isPlant && lapse.jammed.length" class="mt-1">You have jammed {{ lapse.jammed.join(', ') }} for the next wave.</p>
                </div>
                <template v-if="siege.coop.invite">
                    <p class="mt-2 text-slate-200">Send this link to the others:</p>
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
                <div v-if="lobby" class="mt-2">
                    <button
                        v-if="siege.coop.host"
                        type="button"
                        class="min-h-10 rounded-sm border border-amber-400 bg-amber-400/15 px-4 font-semibold uppercase tracking-wide text-amber-100 hover:bg-amber-400/25 disabled:opacity-50"
                        :disabled="busy || siege.coop.present < siege.coop.min"
                        data-testid="siege-begin"
                        @click="begin"
                    >
                        Begin the siege ({{ siege.coop.present }} {{ siege.coop.present === 1 ? 'defender' : 'defenders' }})
                    </button>
                    <p v-else class="text-slate-300">Waiting for the host to begin…</p>
                    <p v-if="siege.coop.host && siege.coop.present < siege.coop.min" class="mt-1 text-slate-300">
                        {{ siege.coop.min - siege.coop.present }} more needed before you can begin.
                    </p>
                </div>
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
                        The glowing corners are where the next wave comes in, and the line shows the way they will walk. Barricades go on the edges
                        between tiles and make them walk further.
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
            <div v-if="siege.next && !replaying && !over" class="mb-1 flex flex-wrap items-center gap-1 text-xs" data-testid="siege-overlay">
                <span class="text-slate-300">Enemy plans</span>
                <button
                    v-for="o in OVERLAYS"
                    :key="o.id"
                    type="button"
                    class="min-h-9 rounded-sm border px-2"
                    :class="overlay === o.id ? 'border-amber-300 bg-amber-400/15 text-amber-100' : 'border-slate-600 text-slate-200'"
                    :aria-pressed="overlay === o.id"
                    :data-testid="`siege-overlay-${o.id}`"
                    @click="overlay = o.id"
                >
                    {{ o.name }}
                </button>
                <template v-if="overlay === 'cost'">
                    <button
                        v-for="k in overlayKinds"
                        :key="k"
                        type="button"
                        class="min-h-9 rounded-sm border px-2"
                        :class="overlayKind === k ? 'border-sky-300 bg-sky-400/15 text-sky-100' : 'border-slate-600 text-slate-200'"
                        :aria-pressed="overlayKind === k"
                        @click="overlayKind = k"
                    >
                        {{ KIND_NAMES[k] ?? k }}
                    </button>
                </template>
                <span v-if="overlay === 'routes'" class="text-slate-300"
                    >Each kind of walker's way in. A red <b class="text-rose-300">!</b> is where they will break through.</span
                >
                <span v-else-if="overlay === 'cost'" class="text-slate-300">Greener is quicker for them. Zoom in to read the numbers.</span>
            </div>
            <div class="rounded-sm border border-slate-800 bg-slate-950 p-1">
                <SiegeBoard
                    ref="boardView"
                    :overlay="overlay"
                    :overlay-kind="overlayKind"
                    :siege="siege"
                    :board="board"
                    :selected="selected"
                    :edge="edgeId"
                    :picking="picking"
                    :replay="replaying ? last : null"
                    :last="last"
                    :tick="tick"
                    @pick="pick"
                    @edge="pickEdge"
                />
            </div>
            <div v-if="replaying" class="mt-2 flex flex-wrap items-center gap-2 text-sm" data-testid="siege-replay">
                <span class="text-amber-200">Wave {{ last?.wave }} is coming in…</span>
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
                <button type="button" class="min-h-9 rounded-sm border border-slate-700 px-3 text-slate-200" data-testid="siege-skip" @click="skip">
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
                <h2 v-if="lapse" class="text-lg font-bold">{{ siege.won ? 'Your side won!' : 'Your side lost' }}</h2>
                <h2 v-else class="text-lg font-bold">{{ siege.won ? 'The core held!' : 'The core has fallen' }}</h2>
                <p v-if="lapse" class="mt-1 text-slate-300">{{ siege.lives > 0 ? 'The core stood' : 'The core fell' }}.</p>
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
                        :class="myBoonVote === b.id ? 'bg-fuchsia-400/20 ring-1 ring-fuchsia-300' : ''"
                        :disabled="busy"
                        :data-testid="`siege-boon-${b.id}`"
                        @click="send({ type: 'pick_boon', boon: b.id })"
                    >
                        <span class="block font-semibold text-fuchsia-100"
                            >{{ b.name
                            }}<template v-if="siege.coop && b.votes?.length"> · {{ b.votes.length }} vote{{ b.votes.length > 1 ? 's' : '' }}</template
                            ><template v-if="myBoonVote === b.id"> · yours</template></span
                        >
                        <span class="block text-sm text-slate-300">{{ b.text }}</span>
                    </button>
                    <button
                        type="button"
                        class="min-h-10 rounded-sm border border-slate-600 px-3 text-slate-200"
                        :disabled="busy"
                        data-testid="siege-boon-skip"
                        @click="send({ type: 'skip_boon' })"
                    >
                        Take none · +{{ siege.skip_gold }} gold<template v-if="siege.coop && siege.skip_votes.length">
                            · {{ siege.skip_votes.length }} vote{{ siege.skip_votes.length > 1 ? 's' : '' }}</template
                        ><template v-if="myBoonVote === ''"> · yours</template>
                    </button>
                    <p v-if="siege.coop" class="text-sm text-slate-300" data-testid="siege-boon-votes">
                        The table chooses: more than half of {{ siege.boon_voters }} wins, or the most wanted once all have voted.
                        {{ boonVotesCast }} of {{ siege.boon_voters }} have voted.
                    </p>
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
                <p v-if="report.jammed?.length" class="text-rose-200" data-testid="siege-jammed">
                    {{ report.jammed.length === 1 ? 'A tower went quiet' : `${report.jammed.length} towers went quiet` }} at
                    {{ report.jammed.join(', ') }}.
                </p>
                <p v-if="report.expelled" class="text-amber-200" data-testid="siege-expelled">
                    {{ expelledWho }}
                    was voted out, and was {{ roleName(report.expelled.role) }}.
                </p>
                <button type="button" class="mt-1 text-amber-300 hover:underline" data-testid="siege-watch" @click="watchWave">Watch it again</button>
            </section>

            <section v-if="siege.next && !replaying && !over" class="rounded-sm border border-amber-800 bg-amber-950/20 p-3" data-testid="siege-next">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-semibold text-amber-200">Next: wave {{ siege.next.wave }}</h2>
                    <button
                        type="button"
                        class="min-h-10 rounded-sm border border-amber-400 bg-amber-400/15 px-4 font-semibold uppercase tracking-wide text-amber-100 hover:bg-amber-400/25 disabled:opacity-50"
                        :disabled="busy || !!siege.offer || idle || needsVote"
                        data-testid="siege-start"
                        @click="startWave"
                    >
                        {{ iAmReady || needsVote ? readyLabel : `${readyLabel} (Space)` }}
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
                <ul v-if="siege.next.special.length" class="mt-2 space-y-1" data-testid="siege-special">
                    <li
                        v-for="w in siege.next.special"
                        :key="w.kind"
                        class="rounded-sm border border-violet-500/60 bg-violet-500/10 px-2 py-1 text-violet-100"
                    >
                        {{ warnText(w) }}
                    </li>
                </ul>
                <p v-if="siege.next.routes.some((r) => r.breach && r.kind !== 'fly')" class="mt-2 text-rose-200" data-testid="siege-breach-note">
                    <b>Breach warning:</b> as it stands, they will go through the wall or tower marked <b class="text-rose-300">!</b> on the board
                    rather than walk round. Thicken it, put a shooter on it, or open a quieter way.
                </p>
                <button
                    v-if="siege.repair_all > 0"
                    type="button"
                    class="mt-2 min-h-10 w-full rounded-sm border border-emerald-500 px-3 py-1 text-left text-emerald-100 disabled:opacity-50"
                    :disabled="busy"
                    data-testid="siege-repair-all"
                    @click="send({ type: 'repair_all' })"
                >
                    <span class="block font-semibold">Mend what is worn · {{ siege.repair_all }} gold</span>
                    <span class="block text-xs text-slate-300">Walls and towers the last wave damaged stay worn until you do.</span>
                </button>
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
                        Scouts see wave {{ siege.next.after.wave }} coming from the {{ siege.next.after.lanes.map((l) => LANE_NAMES[l]).join(', ')
                        }}<template v-if="siege.next.after.mutator"> ({{ siege.next.after.mutator }})</template
                        ><template v-if="siege.next.after.boss">, led by {{ siege.next.after.boss }}</template
                        >.
                    </template>
                </p>
            </section>

            <fieldset
                v-if="!replaying && !over && !lobby"
                class="rounded-sm border border-slate-800 bg-slate-900/60 p-3 max-lg:fixed max-lg:inset-x-0 max-lg:bottom-16 max-lg:z-30 max-lg:max-h-[42vh] max-lg:overflow-y-auto max-lg:rounded-b-none max-lg:border-amber-500/60 max-lg:bg-slate-950 max-lg:shadow-[0_-8px_24px_rgba(0,0,0,0.6)]"
                :class="{ 'max-lg:hidden': !sheetOpen }"
                data-testid="siege-tile"
            >
                <button
                    type="button"
                    class="float-right -mt-1 mb-1 ml-2 min-h-10 min-w-10 rounded-sm border border-slate-600 text-lg text-slate-200 lg:hidden"
                    aria-label="Close"
                    data-testid="siege-sheet-close"
                    @click="closeSheet"
                >
                    ×
                </button>
                <template v-if="edge">
                    <p class="font-semibold">
                        Barricade
                        <span class="text-slate-400">{{ siege.barricades.length }} of {{ siege.max_barricades }} standing</span>
                    </p>
                    <p class="text-slate-300">{{ catalogue.barricade.text }}</p>
                    <p v-if="standing" class="mt-1 text-slate-200" data-testid="siege-wall-hp">
                        Level {{ standing.level }} · {{ standing.hp }} / {{ standing.max_hp }} health
                    </p>
                    <div v-if="standing" class="mt-2 flex flex-wrap gap-2">
                        <button
                            v-if="standing.upgrade !== null"
                            type="button"
                            class="min-h-10 rounded-sm border border-amber-500 px-3 text-amber-100 disabled:opacity-50"
                            :disabled="busy || siege.gold < standing.upgrade"
                            data-testid="siege-wall-upgrade"
                            @click="send({ type: 'upgrade_wall', hex: edge[0], to: edge[1] })"
                        >
                            Reinforce · {{ standing.upgrade }} gold
                            <span class="block text-xs text-slate-300">A stronger wall, mended too.</span>
                        </button>
                        <button
                            v-if="wallRepair > 0"
                            type="button"
                            class="min-h-10 rounded-sm border border-emerald-500 px-3 text-emerald-100 disabled:opacity-50"
                            :disabled="busy || siege.gold < wallRepair"
                            data-testid="siege-wall-repair"
                            @click="send({ type: 'repair', hex: edge[0], to: edge[1] })"
                        >
                            Mend · {{ wallRepair }} gold
                        </button>
                    </div>
                    <button
                        v-if="standing && canSell(standing.owner)"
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
                    <p class="flex items-center gap-2 font-semibold">
                        <img
                            v-if="kindArt(structure.kind, structure.owner)"
                            :src="kindArt(structure.kind, structure.owner)"
                            alt=""
                            class="h-12 w-12 object-contain"
                        />
                        {{ catalogue[structure.kind].name }}
                        <span v-if="catalogue[structure.kind].levels.length > 1" class="text-slate-400">level {{ structure.level }}</span>
                    </p>
                    <p class="text-slate-300">{{ catalogue[structure.kind].text }}</p>
                    <p class="mt-1 text-slate-200">{{ levelText(structure.kind, structure.level) }}</p>
                    <p v-if="structure.max_hp" class="text-slate-300" data-testid="siege-structure-hp">
                        {{ structure.hp }} / {{ structure.max_hp }} health<template v-if="structure.hp < structure.max_hp"> · worn</template>
                    </p>
                    <p v-if="PERK_TEXT[catalogue[structure.kind].levels[structure.level - 1]?.perk ?? '']" class="text-xs text-slate-300">
                        {{ PERK_TEXT[catalogue[structure.kind].levels[structure.level - 1]?.perk ?? ''] }}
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
                            v-if="structure.level < catalogue[structure.kind].levels.length"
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
                            v-if="structure.repair > 0"
                            type="button"
                            class="min-h-10 rounded-sm border border-emerald-500 px-3 text-emerald-100 disabled:opacity-50"
                            :disabled="busy || siege.gold < structure.repair"
                            data-testid="siege-repair"
                            @click="send({ type: 'repair', hex: selected })"
                        >
                            Mend · {{ structure.repair }} gold
                        </button>
                        <button
                            v-if="canSell(structure.owner)"
                            type="button"
                            class="min-h-10 rounded-sm border border-slate-600 px-3 text-slate-200"
                            :disabled="busy"
                            data-testid="siege-sell"
                            @click="send({ type: 'sell', hex: selected }, () => (selected = null))"
                        >
                            Sell · +{{ structure.refund }}
                        </button>
                        <p v-else class="self-center text-slate-300" data-testid="siege-not-yours">
                            Built by {{ ownerName(structure.owner) }}: only they can sell it.
                        </p>
                        <button
                            v-if="isPlant && lapse?.sabotage && SHOOTERS.includes(structure.kind)"
                            type="button"
                            class="min-h-10 rounded-sm border border-rose-500/70 px-3 text-rose-200"
                            :disabled="busy"
                            data-testid="siege-jam"
                            @click="send({ type: 'jam', hex: selected })"
                        >
                            Jam it
                            <span class="block text-xs text-rose-300/80">It holds its fire next wave</span>
                        </button>
                    </div>
                </template>
                <template v-else-if="partnerHere">
                    <p class="font-semibold">
                        {{ partnerHere.name }} <span class="text-fuchsia-200">({{ partnerHere.player || 'another defender' }}'s Champion)</span>
                    </p>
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
                        Tile {{ selected }}<span v-if="tile.terrain !== 'plain'" class="text-slate-400"> · {{ tile.terrain.replace('_', ' ') }}</span>
                    </p>
                    <div class="mt-2 grid grid-cols-2 gap-2 max-lg:grid-cols-3">
                        <button
                            v-for="k in KINDS"
                            :key="k"
                            type="button"
                            class="min-h-12 rounded-sm border border-slate-600 px-2 py-1 text-left hover:border-amber-400 disabled:opacity-50 max-lg:min-h-11 max-lg:text-xs"
                            :disabled="busy || siege.gold < cost(k)"
                            :title="catalogue[k].text"
                            :data-testid="`siege-build-${k}`"
                            @click="send({ type: 'build', kind: k, hex: selected })"
                        >
                            <span class="flex items-center gap-1.5">
                                <img v-if="kindArt(k)" :src="kindArt(k)" alt="" class="h-9 w-9 shrink-0 object-contain max-lg:h-7 max-lg:w-7" />
                                <span class="min-w-0">
                                    <span class="block font-semibold">{{ catalogue[k].name }}</span>
                                    <span class="block text-xs text-amber-200">{{ cost(k) }} gold</span>
                                </span>
                            </span>
                        </button>
                    </div>
                    <button
                        v-if="!ghost"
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
            </fieldset>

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
                    The enemy comes in at the red corners and heads for the Reactor Core by the cheapest way, counted in time: Forest takes twice as
                    long to cross, and a wall or tower in the way is not a stop sign but a price (how long to break it down), plus a price for the
                    fire it would walk through. If walking round costs more than breaking through, they break through: a red <b>!</b> on the board
                    marks where. Rams go straight for walls, infantry weigh both, skirmishers run the open way, and fliers ignore it all. Walls and
                    towers have health and stay worn until you mend them; what falls is rubble for a couple of waves. Each enemy that gets through
                    costs lives (more for the strong ones and bosses). Towers and your Champion shoot the enemy nearest the core. Siege Towers bridge
                    a wall, Tunnelers surface beside your defences (you are told where), Catapults shell your towers, Field Medics mend and Standard
                    Bearers hurry the rest. Oil Cauldrons scald only what is breaking something down, and a Moat slows whoever wades through it.
                    Defeated enemies pay gold, and so does every wave you hold, less the upkeep of your walls. After every fifth wave you choose one
                    of three boons to keep.
                </p>
            </details>
        </aside>
    </div>
    <div
        v-if="!over && !idle"
        class="fixed inset-x-0 bottom-0 z-40 flex h-16 items-center gap-2 border-t border-slate-700 bg-slate-950/95 px-3 lg:hidden"
        data-testid="siege-bar"
    >
        <template v-if="replaying">
            <span class="min-w-0 flex-1 truncate text-sm text-amber-200">Wave {{ last?.wave }} is coming in…</span>
            <button
                type="button"
                class="min-h-11 rounded-sm border border-slate-600 px-3 text-slate-200"
                :class="speed > 1 ? 'border-amber-400 text-amber-200' : ''"
                @click="speed = speed >= 4 ? 1 : speed * 2"
            >
                {{ speed }}×
            </button>
            <button type="button" class="min-h-11 rounded-sm border border-slate-500 px-4 text-slate-100" data-testid="siege-skip-bar" @click="skip">
                Skip
            </button>
        </template>
        <template v-else>
            <span class="min-w-0 flex-1 text-sm text-slate-200">
                <span class="block truncate">
                    Wave {{ shown.wave + 1 }} · <span class="text-rose-300">{{ shown.lives }}♥</span> ·
                    <span class="text-amber-300">{{ shown.gold }}g</span>
                </span>
                <span class="block truncate text-xs text-slate-300">
                    {{ siege.next ? `From the ${siege.next.lanes.map((l) => LANE_NAMES[l]).join(', ')}` : '' }}
                </span>
            </span>
            <button
                v-if="siege.repair_all > 0"
                type="button"
                class="min-h-11 rounded-sm border border-emerald-500 px-2 text-sm text-emerald-100 disabled:opacity-50"
                :disabled="busy || siege.gold < 1"
                data-testid="siege-repair-all-bar"
                @click="send({ type: 'repair_all' })"
            >
                Mend {{ siege.repair_all }}g
            </button>
            <button
                type="button"
                class="min-h-11 rounded-sm border border-amber-400 bg-amber-400/15 px-4 font-semibold uppercase tracking-wide text-amber-100 disabled:opacity-50"
                :disabled="busy || !!siege.offer || idle || needsVote"
                data-testid="siege-start-bar"
                @click="startWave"
            >
                {{ iAmReady ? 'Waiting… (take back)' : readyLabel }}
            </button>
        </template>
    </div>
</template>
