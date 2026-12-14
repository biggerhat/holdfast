<script setup lang="ts">
import QuitButton from '@/components/game/QuitButton.vue';
import SiteLinks from '@/components/SiteLinks.vue';
import CardFace from '@/components/game/CardFace.vue';
import CardFlash from '@/components/game/CardFlash.vue';
import GameLog from '@/components/game/GameLog.vue';
import QuickRules from '@/components/game/QuickRules.vue';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import HandCard from '@/components/game/HandCard.vue';
import HexBoard from '@/components/game/HexBoard.vue';
import KeywordText from '@/components/game/KeywordText.vue';
import PilePanel from '@/components/game/PilePanel.vue';
import ScoreStrip from '@/components/game/ScoreStrip.vue';
import SeatMark from '@/components/game/SeatMark.vue';
import StrugglePanel from '@/components/game/StrugglePanel.vue';
import { Button } from '@/components/ui/button';
import { useTurnAlert } from '@/composables/useTurnAlert';
import { clock } from '@/lib/clock';
import { areAdjacent, edgeKey } from '@/lib/hex';
import { type CardDef, type GameView, type MatchState } from '@/types/game';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{ game: GameView; watchLink?: string }>();
const copied = ref(false);
async function copyWatch() {
    if (!props.watchLink) return;
    await navigator.clipboard?.writeText(props.watchLink).catch(() => {});
    copied.value = true;
    setTimeout(() => (copied.value = false), 1800);
}
const m = computed(() => props.game.match as MatchState);
const signedIn = computed(() => !!(usePage().props.auth as { user?: unknown } | undefined)?.user);
const errors = computed(() => usePage().props.errors as Record<string, string>);

const you = computed(() => props.game.you);
const myPlayer = computed(() => m.value.players.find((p) => p.seat === you.value));
const isMyTurn = computed(() => you.value !== null && m.value.turn.active === you.value && props.game.status === 'active');
const pending = computed(() => m.value.pending);
/** every walk each seat has made, so the board can replay it tile by tile */
const moves = computed(() => {
    const out: Record<number, { id: number; path: string[] }[]> = {};
    for (const e of props.game.log ?? []) {
        if (e.type === 'champion_moved' && e.id !== undefined) (out[e.data.player] ??= []).push({ id: e.id, path: e.data.path });
    }
    return out;
});
/** I am the one being asked to answer a card (not to bid in a struggle) */
const amResponder = computed(() => pending.value?.stage === 'respond' && pending.value.responder === you.value && props.game.status === 'active');
const inStruggle = computed(() => pending.value?.stage === 'struggle');
const myBidTurn = computed(() => inStruggle.value && pending.value?.responder === you.value && props.game.status === 'active');
const emblems = computed(() => Object.fromEntries(props.game.seats.map((s) => [s.number, s.champion])) as Record<number, string>);
const seatNames = computed(() => Object.fromEntries(props.game.seats.map((s) => [s.number, s.name])) as Record<number, string>);
/** my turn, and nothing is waiting on anyone */
const canAct = computed(() => isMyTurn.value && pending.value === null);
const phase = computed(() => m.value.turn.phase);
const name = (seat: number) => props.game.seats.find((s) => s.number === seat)?.name ?? `Player ${seat}`;

const path = ref<string[]>([]);
const selected = ref<number | null>(null);
const busy = ref(false);

// hand cards and the signature cards on the Champion sheet are played the same way
const usable = computed(() => [...(m.value.mine?.hand ?? []), ...(m.value.mine?.signature ?? [])]);
const selectedCard = computed(() => usable.value.find((c) => c.instance === selected.value) ?? null);
const reachable = computed(() => new Set(canAct.value ? (m.value.mine?.reachable ?? []) : []));
const respawn = computed(() => new Set(isMyTurn.value ? (m.value.mine?.respawn ?? []) : []));
const cardHexes = computed(() => new Set([...(selectedCard.value?.options.hexes ?? []), ...(selectedCard.value?.options.drones ?? [])]));
const cardDrones = computed(() => new Set(selectedCard.value?.options.drones ?? []));
// Swarmkeeper: pick one of your drones to move, or choose to launch a new one, then click a neighbouring hex
const droneSel = ref<string | null>(null);
const STRUCTURE_TEXT = {
    tower: 'Tower: +1 Range while your Champion is within 2 tiles of it. Lost with the tile.',
    depot: 'Depot: +1 Energy at the start of your turn. Lost with the tile.',
    barricade: 'Barricade: a permanent wall on the edge of one of your tiles.',
} as const;
const launching = ref(false);
// Structures: pick what to build, then the tile (and for a barricade, the neighbour the wall faces)
const building = ref<'tower' | 'depot' | 'barricade' | 'capture' | 'dismantle' | null>(null);
// enemy structures left standing on tiles I now hold: I can pay what they cost to take them over or tear them down
const seized = computed(() =>
    Object.entries(m.value.structures ?? {})
        .filter(([key, s]) => s.owner !== you.value && (m.value.mine?.owned ?? []).includes(key))
        .map(([key]) => key),
);
const seizeCost = computed(() => Math.min(99, ...seized.value.map((k) => m.value.structure_costs?.[m.value.structures![k].kind] ?? 99)));
const buildTile = ref<string | null>(null);
const canBuild = computed(
    () => !!m.value.structure_costs && !m.value.built && canAct.value && phase.value === 'play' && (m.value.max_structures ?? 0) > 0,
);
const buildHint = computed(() =>
    !building.value
        ? ''
        : building.value === 'capture' || building.value === 'dismantle'
          ? `Click your tile holding an enemy structure to ${building.value} it for what it cost them.`
          : building.value === 'barricade'
            ? buildTile.value
                ? 'Now click the neighbouring tile the wall should face.'
                : 'Click one of your tiles, then the neighbour the wall should face.'
            : `Click one of your tiles to build a ${building.value} there.`,
);
const buildTargets = computed(() =>
    building.value === 'capture' || building.value === 'dismantle'
        ? new Set(seized.value)
        : building.value && !buildTile.value
          ? new Set(m.value.mine?.owned ?? [])
          : building.value === 'barricade' && buildTile.value
            ? wallFaces(buildTile.value)
            : new Set<string>(),
);
// the neighbours of a tile that a barricade can still face (on the board, no wall there already)
function wallFaces(from: string): Set<string> {
    return new Set(m.value.cells.map((c) => c.key).filter((k) => areAdjacent(from, k) && !m.value.walls.includes(edgeKey(from, k))));
}
const myDrones = computed(() => m.value.players.find((p) => p.seat === you.value)?.drones ?? []);
const hasSwarm = computed(() => !!myPlayer.value?.signature.passive?.text.includes('drones'));
const droneHint = computed(() =>
    launching.value
        ? 'Click an empty hex next to your Champion or a drone to launch one (1 movement).'
        : droneSel.value
          ? 'Click an adjacent hex to move this drone (1 movement per hex).'
          : '',
);
const cardSeats = computed(() => new Set(selectedCard.value?.options.players ?? []));
// what the board highlights as "click here": respawn tiles, a card's tiles, or nothing
// Coming back costs tiles: first pick where to return, then which other tiles to give up.
const returnTo = ref<string | null>(null);
const giveUp = ref<string[]>([]);
const cost = computed(() => m.value.mine?.respawn_cost ?? 0);
const targets = computed(() => {
    if (building.value) return buildTargets.value;
    if (phase.value !== 'respawn') return cardHexes.value;
    if (returnTo.value === null) return respawn.value;
    return new Set((m.value.mine?.owned ?? []).filter((k) => k !== returnTo.value));
});
const marked = computed(() =>
    building.value && buildTile.value
        ? new Set([buildTile.value])
        : new Set(phase.value === 'respawn' ? [...giveUp.value, ...(returnTo.value ? [returnTo.value] : [])] : []),
);

// anything the server changed under us (a new turn, someone else's action) invalidates a half-made plan
const receivedAt = ref(Date.now());
const tick = ref(Date.now());
let ticker: ReturnType<typeof setInterval> | undefined;
onMounted(() => (ticker = setInterval(() => (tick.value = Date.now()), 1000)));

watch(
    () => props.game.version,
    () => {
        // a refresh that lands while a path is being planned (e.g. the echo of my own last action) keeps it if it is still walkable
        if (!path.value.length || !path.value.every((k) => reachable.value.has(k))) path.value = [];
        selected.value = null;
        droneSel.value = null;
        launching.value = false;
        building.value = null;
        buildTile.value = null;
        returnTo.value = null;
        giveUp.value = [];
        receivedAt.value = Date.now();
    },
);

/** Seconds the player being waited on has left, counted down locally from what the server last said. */
const turnLeft = computed(() =>
    props.game.turn_hours && props.game.turn_seconds_left != null
        ? Math.max(0, props.game.turn_seconds_left - Math.floor((tick.value - receivedAt.value) / 1000))
        : null,
);
const secondsLeft = computed(() =>
    pending.value ? Math.max(0, pending.value.seconds_left - Math.floor((tick.value - receivedAt.value) / 1000)) : 0,
);

// If I have nothing I could play in answer, pass for me after a moment. The wait is the same whether or not I hold a Reaction,
// so it gives nothing away; it only saves a click.
let autoPass: ReturnType<typeof setTimeout> | undefined;
watch(
    () => [props.game.version, amResponder.value] as const,
    () => {
        clearTimeout(autoPass);
        // a contest is always an option worth a decision, so it is never skipped for the player
        if (amResponder.value && !pending.value?.can_contest && !usable.value.some((c) => c.options.playable)) {
            autoPass = setTimeout(() => send({ type: 'pass_reaction' }), 1200);
        }
    },
    { immediate: true },
);
// Bots play one move per pause so people can watch. Every browser at the table nudges the server; it ignores nudges that come too early.
let botNudge: ReturnType<typeof setInterval> | undefined;
watch(
    () => props.game.bot_turn,
    (on) => {
        clearInterval(botNudge);
        if (on && props.game.you !== null) {
            const nudge = () => router.post(route('games.bots.step', { game: props.game.uuid }), {}, { preserveScroll: true, preserveState: true });
            botNudge = setInterval(nudge, Math.max(150, props.game.bot_delay_ms));
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => {
    clearInterval(botNudge);
    clearInterval(ticker);
    clearTimeout(autoPass);
});

// The action in flight, and the version it was sent from. Its own reply (a redirect, then the page) often lands after
// the live refresh that already shows its result: once a newer version is on screen the controls are free again, and
// the late reply must not clear a card picked since.
let inFlight: { version: number } | null = null;
watch(
    () => props.game.version,
    (v) => {
        if (inFlight && v > inFlight.version) {
            inFlight = null;
            busy.value = false;
        }
    },
);

function send(payload: Record<string, any>) {
    if (busy.value) return;
    busy.value = true;
    const mine = { version: props.game.version };
    inFlight = mine;
    const done = () => {
        if (inFlight !== mine) return;
        inFlight = null;
        busy.value = false;
    };
    router.post(route('games.actions', { game: props.game.uuid }), payload, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            if (inFlight !== mine) return;
            path.value = [];
            selected.value = null;
        },
        // Inertia 3 skips onFinish for a visit another visit cancelled (a live refresh), so both clear the flag
        onFinish: done,
        onCancel: done,
    });
}

function onHex(key: string) {
    if (pending.value) {
        // the only thing to do during a window is answer it
        if (amResponder.value && selectedCard.value && cardHexes.value.has(key))
            send({ type: 'react', instance: selectedCard.value.instance, target_hex: key });
        return;
    }
    if (!isMyTurn.value || !myPlayer.value) return;
    if (phase.value === 'respawn') {
        if (cost.value === 0) {
            if (respawn.value.has(key)) send({ type: 'respawn', hex: key });
        } else if (key === returnTo.value) {
            returnTo.value = null;
            giveUp.value = [];
        } else if (returnTo.value === null) {
            if (respawn.value.has(key)) returnTo.value = key;
        } else if (giveUp.value.includes(key)) {
            giveUp.value = giveUp.value.filter((k) => k !== key);
        } else if (targets.value.has(key) && giveUp.value.length < cost.value) {
            giveUp.value = [...giveUp.value, key];
        }
        return;
    }
    if (selectedCard.value) {
        if (cardHexes.value.has(key)) send({ type: 'play_card', instance: selectedCard.value.instance, target_hex: key });
        return;
    }
    if (building.value) {
        const kind = building.value;
        if (kind === 'capture' || kind === 'dismantle') {
            building.value = null;
            if (seized.value.includes(key)) send({ type: 'take_structure', mode: kind, hex: key });
        } else if (kind !== 'barricade') {
            building.value = null;
            send({ type: 'build', kind, hex: key });
        } else if (!buildTile.value) {
            if ((m.value.mine?.owned ?? []).includes(key)) buildTile.value = key;
        } else if (key === buildTile.value) {
            buildTile.value = null;
        } else if (!buildTargets.value.has(key)) {
            if ((m.value.mine?.owned ?? []).includes(key)) buildTile.value = key;
        } else {
            const hex = buildTile.value;
            building.value = null;
            buildTile.value = null;
            send({ type: 'build', kind, hex, toward: key });
        }
        return;
    }
    if (launching.value) {
        launching.value = false;
        send({ type: 'deploy_drone', hex: key });
        return;
    }
    if (myDrones.value.includes(key)) {
        droneSel.value = droneSel.value === key ? null : key;
        return;
    }
    if (droneSel.value) {
        const from = droneSel.value;
        droneSel.value = null;
        send({ type: 'move_drone', from, hex: key });
        return;
    }
    if (reachable.value.size === 0) return;
    const last = path.value.at(-1) ?? myPlayer.value.hex;
    if (key === path.value.at(-1)) {
        path.value = path.value.slice(0, -1);
    } else if (
        last &&
        reachable.value.has(key) &&
        areAdjacent(last, key) &&
        (myPlayer.value.flies || !m.value.walls.includes(edgeKey(last, key))) &&
        !path.value.includes(key) &&
        path.value.length < m.value.turn.remaining_move
    ) {
        path.value = [...path.value, key];
    }
}

const destroying = computed(
    () =>
        !!selectedCard.value?.options.players.length &&
        m.value.cards[selectedCard.value.card].effect_types.some((t) => t === 'destroy_equipment' || t === 'steal_equipment'),
);
/** equipment an enemy has that the selected card could destroy */
const canDestroy = (seat: number) => !pending.value && destroying.value && cardSeats.value.has(seat);
const canPitch = computed(() => !busy.value && (m.value.mine?.pitches_left ?? 0) > 0);
const canUseOwn = computed(() => canAct.value && phase.value === 'play');
const cashable = (item: { card: string; charge: number; cashed?: boolean }) => {
    const cash = m.value.cards[item.card].equipment?.cash_in;
    return !!cash && item.charge >= cash.cost && !item.cashed;
};

function onChampion(seat: number) {
    // building on the tile you stand on: the token is in the way of the click, so it counts as clicking the tile
    const standing = m.value.players.find((p) => p.seat === seat)?.hex;
    if (building.value && standing) {
        onHex(standing);
        return;
    }
    if (!pending.value && selectedCard.value && cardSeats.value.has(seat) && !destroying.value)
        send({ type: 'play_card', instance: selectedCard.value.instance, target_player: seat });
}

function pick(instance: number) {
    path.value = [];
    selected.value = selected.value === instance ? null : instance;
}

const needsNoTarget = computed(
    () =>
        selectedCard.value &&
        selectedCard.value.options.hexes.length === 0 &&
        selectedCard.value.options.players.length === 0 &&
        ['none', 'self'].includes(m.value.cards[selectedCard.value.card].target),
);
const playSelected = () => selectedCard.value && send({ type: pending.value ? 'react' : 'play_card', instance: selectedCard.value.instance });
const skip = () => send({ type: 'skip_response' });
const contest = (bid: number, pitch: number[] = []) => send({ type: 'contest', bid, pitch });
const placeBid = (bid: number, pitch: number[] = []) => send({ type: 'bid', bid, pitch });
/** the cards in my hand that could be pitched into a bid */
const pitchable = computed(() =>
    (m.value.mine?.hand ?? [])
        .filter((c) => (m.value.cards[c.card]?.pitch ?? 0) >= 1)
        .map((c) => ({
            instance: c.instance,
            name: m.value.cards[c.card].name,
            pitch: m.value.cards[c.card].pitch,
            win: m.value.cards[c.card].struggle_win ?? null,
        })),
);
const concede = () => send({ type: 'concede' });
const cardName = (id: string) => m.value.cards[id]?.name ?? id;

const hint = computed(() => {
    if (props.game.status === 'finished') return '';
    if (inStruggle.value) return myBidTurn.value ? 'Raise the bid, or give up.' : `Waiting for ${name(pending.value!.responder)} to bid…`;
    if (pending.value) {
        if (amResponder.value) {
            if (selectedCard.value)
                return needsNoTarget.value
                    ? 'Press Play card to answer.'
                    : 'Pick a highlighted hex: click one of the glowing hexes on the board to retreat there. That plays the card.';
            return usable.value.some((c) => c.options.playable) ? 'Pick a Reaction to answer with, or pass.' : 'You have nothing to answer with.';
        }
        return `Waiting for ${name(pending.value.responder)} to respond…`;
    }
    if (!isMyTurn.value) return `Waiting for ${name(m.value.turn.active)}…`;
    if (phase.value === 'respawn') {
        if (cost.value === 0) return 'Your Champion was defeated. Pick one of your tiles to return to.';
        if (returnTo.value === null)
            return `Your Champion was defeated. Coming back costs ${cost.value} tile${cost.value > 1 ? 's' : ''}. First pick the tile to return to.`;
        return `Now pick ${cost.value} of your other tiles to give up (${giveUp.value.length} of ${cost.value}). Click the return tile to start over.`;
    }
    if (selectedCard.value)
        return destroying.value
            ? 'Choose which of their equipment to destroy.'
            : needsNoTarget.value
              ? 'Press Play card.'
              : 'Pick a highlighted target on the board.';
    if (path.value.length) return `Moving ${path.value.length} of ${m.value.turn.remaining_move}. Confirm, or click the last hex to undo.`;
    if (m.value.turn.remaining_move > 0)
        // walking left to spend, between cards or after them
        return `You can move up to ${m.value.turn.remaining_move} hex${m.value.turn.remaining_move > 1 ? 'es' : ''}: click the highlighted hexes beside your Champion, then confirm. Or play a card, or end your turn.`;
    return 'Play cards, then end your turn.';
});

// Practice matches: a short lesson for whatever is happening right now, so a first game teaches itself.
const lessonsOff = ref(typeof localStorage !== 'undefined' && localStorage.getItem('holdfast.lessons') === 'off');
const toggleLessons = () => {
    lessonsOff.value = !lessonsOff.value;
    localStorage.setItem('holdfast.lessons', lessonsOff.value ? 'off' : 'on');
};
const lesson = computed<{ title: string; body: string } | null>(() => {
    if (!props.game.practice || props.game.puzzle || props.game.status !== 'active') return null;
    const t = m.value.turn;
    if (inStruggle.value)
        return {
            title: 'Power Struggle',
            body: 'Both of you bid Energy to win a contested card. The higher bid wins the extra effect, and both of you pay what you bid. Bid when the card matters, and give up when it does not.',
        };
    if (pending.value)
        return amResponder.value
            ? {
                  title: 'Reactions',
                  body: 'You can answer a card with a Reaction: they cost Energy but can cancel it, shave damage, or step you out of range. Your hand shows which are usable. Passing is always fine.',
              }
            : { title: 'Waiting', body: 'Your card is open for an answer. Your opponent may react or pass, and then it resolves.' };
    if (!isMyTurn.value)
        return {
            title: "Your opponent's turn",
            body: 'Watch where they walk: every tile they step on becomes theirs. You can still react to their cards, and your Energy refills on your turn.',
        };
    if (phase.value === 'respawn')
        return {
            title: 'Defeated',
            body: 'Falling costs you tiles, and you come back at half Health on a tile you still own. Staying healthy matters as much as striking.',
        };
    const tail = [
        m.value.walls.length ? ' Walls on tile edges stop walking and aimed cards; a card that says it pierces walls ignores them.' : '',
        t.overload_from && t.round >= t.overload_from
            ? ' The Overload is on: whoever holds the fewest tiles takes damage each turn, so keep expanding.'
            : '',
    ].join('');
    return {
        title: 'Cards and Energy',
        body: `Cards cost Energy (shown on the card). Short of Energy? Pitch a card once a turn to gain the number printed on it. Attacks need an enemy in range: select a card to see its targets lit up. Walk whenever you like by clicking the lit hexes beside your Champion; every tile you step on becomes yours. When you are done, end your turn.${tail}`,
    };
});

// the map key floats over the board; once someone closes it, it stays closed
// the map key starts open on a big screen (until you close it), and closed on a phone, where it would cover the board
const keyOpen = ref(
    typeof localStorage === 'undefined' ||
        (localStorage.getItem('holdfast.key') ?? (window.matchMedia('(min-width: 1024px)').matches ? 'open' : 'closed')) === 'open',
);
const toggleKey = () => {
    keyOpen.value = !keyOpen.value;
    localStorage.setItem('holdfast.key', keyOpen.value ? 'open' : 'closed');
};

// --- telling people it is their move ------------------------------------------------------------
const needsMe = computed(
    () => props.game.status === 'active' && ((isMyTurn.value && pending.value === null) || amResponder.value || myBidTurn.value),
);
// Optional desktop/phone notification when the game needs you and this tab is in the background
const canNotify = typeof Notification !== 'undefined';
const notifyOn = ref(canNotify && Notification.permission === 'granted' && localStorage.getItem('hf_notify') === '1');
async function toggleNotify() {
    if (!canNotify) return;
    if (notifyOn.value) {
        notifyOn.value = false;
        localStorage.setItem('hf_notify', '0');
        return;
    }
    if (Notification.permission !== 'granted') await Notification.requestPermission();
    notifyOn.value = Notification.permission === 'granted';
    localStorage.setItem('hf_notify', notifyOn.value ? '1' : '0');
}
watch(needsMe, (now, before) => {
    if (now && !before && notifyOn.value && document.hidden) {
        new Notification('Holdfast: your move', {
            body: props.game.practice ? 'Your practice match is waiting.' : 'Your match is waiting for you.',
            tag: props.game.uuid,
        });
    }
});
const pageTitle = computed(
    () => `${needsMe.value ? '● Your move · ' : ''}${props.game.puzzle ? 'Puzzle' : props.game.practice ? 'Practice' : 'Match'}`,
);
const { sound, toggleSound } = useTurnAlert(needsMe);

// --- what the others just did -----------------------------------------------------------------------
const maxLogId = () => Math.max(0, ...(props.game.log ?? []).map((e) => e.id ?? 0));
let lastSeen = maxLogId();
const flash = ref<{ who: string; seat: number; verb: string; card: string | null } | null>(null);
let flashTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => props.game.log,
    (log) => {
        const fresh = (log ?? []).filter((e) => (e.id ?? 0) > lastSeen);
        if (!fresh.length) return;
        lastSeen = Math.max(lastSeen, ...fresh.map((e) => e.id ?? 0));
        const shown = [...fresh]
            .reverse()
            .find((e) => ['card_played', 'reaction_played', 'equipment_played', 'trap_set'].includes(e.type) && e.data.player !== you.value);
        if (!shown) return;
        const verb =
            { card_played: 'played', reaction_played: 'answered with', equipment_played: 'put into play', trap_set: 'set a trap' }[shown.type] ??
            'played';
        flash.value = { who: name(shown.data.player), seat: shown.data.player, verb, card: shown.data.card ?? null };
        clearTimeout(flashTimer);
        flashTimer = setTimeout(() => (flash.value = null), 2800);
    },
);
onBeforeUnmount(() => clearTimeout(flashTimer));

/** What happened since my last turn, so coming back to a game after a pause is not a puzzle. */
const recapOpenFor = ref<number | null>(null);
const recap = computed<string[]>(() => {
    if (!isMyTurn.value || pending.value || you.value === null) return [];
    const log = props.game.log ?? [];
    let from = -1;
    log.forEach((e, i) => {
        if (e.type === 'turn_ended' && e.data.player === you.value) from = i;
    });
    if (from < 0) return [];
    const played: Record<number, string[]> = {};
    let damage = 0;
    let lost = 0;
    for (const e of log.slice(from + 1)) {
        const d = e.data;
        if (['card_played', 'reaction_played', 'equipment_played'].includes(e.type) && d.player !== you.value)
            (played[d.player] ??= []).push(d.card ? cardName(d.card) : 'a face-down card');
        else if (e.type === 'damage_dealt' && d.target === you.value) damage += d.amount;
        else if (e.type === 'tile_claimed' && d.previous_owner === you.value) lost++;
    }
    const out: string[] = [];
    for (const [seat, cards] of Object.entries(played)) out.push(`${name(Number(seat))} played ${cards.join(', ')}.`);
    if (damage) out.push(`You took ${damage} damage.`);
    if (lost) out.push(`You lost ${lost} tile${lost > 1 ? 's' : ''}.`);
    return out;
});
const showRecap = computed(() => recap.value.length > 0 && recapOpenFor.value !== m.value.turn.round);

// --- piles, shortcuts, and a nudge before ending a turn ---------------------------------------------------------
const pile = ref<{ title: string; ids: string[] } | null>(null);
const helpOpen = ref(false);
const rulesOpen = ref(false);
const shared = ref(false);
async function shareResult() {
    await navigator.clipboard?.writeText(route('games.result', props.game.uuid)).catch(() => {});
    shared.value = true;
    setTimeout(() => (shared.value = false), 1800);
}
const nudge = computed(() => {
    if (!canAct.value || phase.value === 'respawn' || !myPlayer.value) return '';
    const playable = (m.value.mine?.hand ?? []).filter(
        (c) => c.options.playable && m.value.cards[c.card].cost <= myPlayer.value!.energy && m.value.cards[c.card].type !== 'reaction',
    ).length;
    return myPlayer.value.energy >= 1 && playable > 0
        ? `${myPlayer.value.energy} Energy and ${playable} playable card${playable > 1 ? 's' : ''} unused`
        : '';
});
const handIndex = computed(() => [...(m.value.mine?.hand ?? []), ...(m.value.mine?.signature ?? [])]);
function cancelAll() {
    selected.value = null;
    path.value = [];
    launching.value = false;
    building.value = null;
    buildTile.value = null;
    droneSel.value = null;
}
function onKey(e: KeyboardEvent) {
    const t = e.target as HTMLElement | null;
    if (e.ctrlKey || e.metaKey || e.altKey || (t && ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName)) || pile.value) return;
    const k = e.key;
    if (k === '?') {
        helpOpen.value = !helpOpen.value;
    } else if (k === 'Escape') {
        if (helpOpen.value) helpOpen.value = false;
        else cancelAll();
    } else if (/^[1-9]$/.test(k)) {
        const c = handIndex.value[Number(k) - 1];
        if (c?.options.playable) pick(c.instance);
    } else if (k === 'Enter') {
        if (canAct.value && path.value.length) send({ type: 'move', path: path.value });
        else if (needsNoTarget.value) playSelected();
    } else if ((k === 'Backspace' || k === 'u') && path.value.length) {
        path.value = path.value.slice(0, -1);
    } else if (k === 'e' && canAct.value && phase.value !== 'respawn') {
        send({ type: 'end_turn' });
    } else if (k === 'p' && amResponder.value) {
        send({ type: 'pass_reaction' });
    }
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));

const seatOf = (seat: number) => props.game.seats.find((s) => s.number === seat);
const teamOf = (seat: number) => props.game.seats.find((s) => s.number === seat)?.team ?? null;
const winner = computed(() => {
    if (!props.game.winner_seat) return null;
    const t = teamOf(props.game.winner_seat);
    return t === null ? name(props.game.winner_seat) : `Team ${t === 1 ? 'A' : 'B'}`;
});

// player panels: a quick-info row for everyone, rolled down on click (and open by itself when you must pick one of their items)
const OPEN_KEY = 'holdfast.openSeats';
const openSeats = ref<number[]>(
    (() => {
        try {
            return JSON.parse((typeof localStorage !== 'undefined' && localStorage.getItem(OPEN_KEY)) || '[]');
        } catch {
            return [];
        }
    })(),
);
const isOpen = (seat: number) => openSeats.value.includes(seat) || canDestroy(seat);
const toggleSeat = (seat: number) => {
    openSeats.value = openSeats.value.includes(seat) ? openSeats.value.filter((x) => x !== seat) : [...openSeats.value, seat];
    localStorage.setItem(OPEN_KEY, JSON.stringify(openSeats.value));
};
// the hand can be tucked away to give the board the whole screen (kept between visits)
const handOpen = ref(typeof localStorage === 'undefined' || localStorage.getItem('holdfast.hand') !== 'hidden');
const toggleHand = () => {
    handOpen.value = !handOpen.value;
    localStorage.setItem('holdfast.hand', handOpen.value ? 'shown' : 'hidden');
};
// the bar above the board is amber when something is waiting on me, calm when I am just watching
const needsAction = computed(() => {
    if (props.game.status === 'finished') return false;
    if (pending.value) return amResponder.value || myBidTurn.value;
    return isMyTurn.value;
});
// the Power Struggle panel can be folded away to use the board (a Reaction may need a hex); it opens again for each new decision
const struggleHidden = ref(false);
watch(
    () => `${pending.value?.source}:${pending.value?.card}:${inStruggle.value}:${myBidTurn.value}`,
    () => (struggleHidden.value = false),
);
watch(selectedCard, (c) => {
    if (c && pending.value) struggleHidden.value = true;
});
// the card that was just played, at full size on request
const viewCard = ref<CardDef | null>(null);
</script>

<template>
    <div class="flex min-h-screen flex-col bg-slate-950 text-slate-100 lg:h-screen lg:overflow-hidden">
        <Head :title="pageTitle" />
        <header class="flex flex-wrap items-center gap-x-6 gap-y-1 border-b border-slate-800 px-4 py-2 text-sm">
            <SiteLinks new-tab />
            <span class="font-semibold"
                >Round {{ m.turn.round }}<span v-if="m.turn.round_limit" class="font-normal text-slate-400"> / {{ m.turn.round_limit }}</span></span
            >
            <span
                v-if="m.turn.overload_from && m.turn.round >= m.turn.overload_from"
                class="rounded bg-red-900/60 px-2 py-0.5 text-xs text-red-200"
                title="Whoever holds the fewest tiles takes damage at the start of their turn"
                >Overload</span
            >
            <span class="flex items-center gap-2">
                <SeatMark :seat="m.turn.active" :size="16" />
                {{ isMyTurn ? 'Your turn' : `${name(m.turn.active)}'s turn` }}
                <span v-if="phase === 'respawn'" class="rounded bg-amber-900 px-2 py-0.5 text-xs uppercase tracking-wide text-amber-100"
                    >Respawn</span
                >
            </span>
            <span v-if="!game.puzzle" class="text-slate-400">First to {{ m.turn.tiles_to_win }} tiles wins</span>
            <span v-if="turnLeft !== null" class="rounded bg-slate-800 px-2 py-0.5 text-xs text-amber-200" data-testid="turn-clock"
                >{{ name(game.waiting_on ?? m.turn.active) }}: {{ clock(turnLeft) }} left</span
            >
            <span v-if="winner && !game.puzzle" class="ml-auto rounded bg-amber-500 px-3 py-1 font-bold text-slate-950">{{ winner }} wins!</span>
            <QuitButton
                v-if="game.status === 'active' && you !== null && !game.puzzle"
                :uuid="game.uuid"
                what="Your Champion, drones and every tile you hold leave the board, and the others play on. If you were the last of the others' rivals, they win."
                class="ml-auto"
            />
            <button
                v-if="canNotify && game.status === 'active' && you !== null"
                type="button"
                class="rounded border border-slate-700 px-2 py-0.5 text-xs text-slate-300 hover:bg-slate-800"
                data-testid="notify-toggle"
                :aria-pressed="notifyOn"
                @click="toggleNotify"
            >
                {{ notifyOn ? '🔔 Notifications on' : '🔕 Notify me' }}
            </button>
            <button
                v-if="game.status === 'finished' && !game.puzzle"
                type="button"
                class="rounded border border-slate-700 px-2 py-0.5 text-xs text-slate-300 hover:bg-slate-800"
                data-testid="share-result"
                @click="shareResult"
            >
                {{ shared ? 'Link copied' : 'Share result' }}
            </button>
            <template v-if="game.claimable">
                <Button v-if="signedIn" size="sm" variant="secondary" data-testid="claim" @click="router.post(route('games.claim', game.uuid))"
                    >Add to my history</Button
                >
                <Link v-else :href="route('register')" class="text-xs text-cyan-300 underline" data-testid="claim-signin"
                    >Sign up to keep this match in your history</Link
                >
            </template>
            <span v-if="you === null" class="rounded bg-slate-800 px-2 py-0.5 text-xs text-slate-300" data-testid="spectating">Watching</span>
            <span class="ml-auto flex items-center gap-3 text-xs text-slate-400">
                <button
                    v-if="watchLink && you !== null"
                    type="button"
                    class="hover:text-slate-100 hover:underline"
                    title="Anyone with this link can watch, without seeing any hands"
                    @click="copyWatch"
                >
                    {{ copied ? 'Link copied' : 'Copy watch link' }}
                </button>
                <button
                    type="button"
                    class="hover:text-slate-100 hover:underline"
                    :aria-pressed="sound"
                    title="A short beep when it is your move and this tab is in the background"
                    @click="toggleSound"
                >
                    Sound {{ sound ? 'on' : 'off' }}
                </button>
                <button type="button" class="hover:text-slate-100 hover:underline" data-testid="quick-rules-open" @click="rulesOpen = true">
                    Rules
                </button>
                <button type="button" class="hover:text-slate-100 hover:underline" aria-keyshortcuts="?" @click="helpOpen = true">Keys (?)</button>
            </span>
        </header>
        <ScoreStrip :match="m" :seats="game.seats" :you="you" />

        <CardFlash v-if="flash" :who="flash.who" :seat="flash.seat" :verb="flash.verb" :card="flash.card ? m.cards[flash.card] : null" />
        <PilePanel v-if="pile" :title="pile.title" :ids="pile.ids" :cards="m.cards" @close="pile = null" />
        <Teleport to="body">
            <QuickRules v-if="rulesOpen" :team="game.team_mode" @close="rulesOpen = false" />
            <div
                v-if="helpOpen"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 p-4"
                role="dialog"
                aria-modal="true"
                aria-label="Keyboard shortcuts"
                @click.self="helpOpen = false"
            >
                <div class="w-full max-w-sm rounded-lg border border-slate-700 bg-slate-900 p-4 text-sm text-slate-100">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="text-lg font-bold">Keyboard shortcuts</h2>
                        <button type="button" class="rounded border border-slate-600 px-3 py-1 hover:bg-slate-800" @click="helpOpen = false">
                            Close
                        </button>
                    </div>
                    <dl class="grid grid-cols-[5rem_1fr] gap-y-1.5">
                        <dt class="hud-num text-cyan-300">1 – 9</dt>
                        <dd>Select a card in your hand (the number is on the card)</dd>
                        <dt class="hud-num text-cyan-300">Enter</dt>
                        <dd>Confirm the planned move, or play the selected card</dd>
                        <dt class="hud-num text-cyan-300">U / Backspace</dt>
                        <dd>Undo the last planned step</dd>
                        <dt class="hud-num text-cyan-300">E</dt>
                        <dd>End your turn</dd>
                        <dt class="hud-num text-cyan-300">P</dt>
                        <dd>Pass when asked to answer a card</dd>
                        <dt class="hud-num text-cyan-300">Esc</dt>
                        <dd>Cancel a selection or a planned path</dd>
                        <dt class="hud-num text-cyan-300">?</dt>
                        <dd>Show or hide this list</dd>
                    </dl>
                </div>
            </div>
        </Teleport>

        <Dialog :open="viewCard !== null" @update:open="(o: boolean) => !o && (viewCard = null)">
            <DialogContent class="w-[26rem] max-w-[92vw] border-slate-700 bg-slate-950 p-6 pt-8 text-slate-100">
                <DialogTitle class="sr-only">{{ viewCard?.name }}</DialogTitle>
                <DialogDescription class="sr-only">Card details</DialogDescription>
                <div v-if="viewCard"><CardFace :card="viewCard" /></div>
            </DialogContent>
        </Dialog>
        <div class="grid flex-1 gap-4 p-4 lg:min-h-0 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <main class="flex min-w-0 flex-col gap-3 lg:min-h-0 lg:overflow-y-auto">
                <div
                    v-if="errors.action || droneHint || buildHint || hint"
                    class="sticky top-0 z-30 flex min-h-[3rem] items-center gap-3 rounded-lg border px-3 py-2 text-base font-medium shadow-lg"
                    :class="
                        errors.action
                            ? 'border-rose-400 bg-rose-950 text-rose-100'
                            : needsAction
                              ? 'border-amber-400 bg-amber-950 text-amber-50'
                              : 'border-slate-700 bg-slate-900 text-slate-300'
                    "
                    role="status"
                    data-testid="task-bar"
                >
                    <span class="shrink-0 text-lg" aria-hidden="true">{{ errors.action ? '⚠' : needsAction ? '➤' : '…' }}</span>
                    <span class="min-w-0 flex-1">{{ errors.action ?? (droneHint || buildHint || hint) }}</span>
                    <Button
                        v-if="selectedCard && !errors.action"
                        size="sm"
                        variant="outline"
                        class="shrink-0 border-amber-300/60 bg-transparent text-amber-50 hover:bg-amber-900 hover:text-white"
                        @click="selected = null"
                        >Cancel</Button
                    >
                </div>
                <div
                    class="relative h-[70vw] max-h-[34rem] min-h-[20rem] flex-1 rounded-lg border border-slate-800 bg-slate-900/60 p-2 lg:h-auto lg:max-h-none lg:min-h-[20rem]"
                >
                    <div class="absolute left-2 top-2 z-10 max-w-[15rem] text-xs">
                        <button
                            type="button"
                            class="rounded border border-slate-700 bg-slate-900/90 px-2 py-1 text-slate-300 hover:text-white"
                            :aria-expanded="keyOpen"
                            data-testid="map-key-toggle"
                            @click="toggleKey"
                        >
                            {{ keyOpen ? 'Hide key' : 'Map key' }}
                        </button>
                        <ul
                            v-if="keyOpen"
                            class="mt-1 space-y-1 rounded border border-slate-700 bg-slate-900/95 p-2 text-slate-300"
                            aria-label="Map key"
                        >
                            <li><span class="text-slate-100">▲ Mountain</span>: blocks movement and sight</li>
                            <li v-if="m.walls.length">
                                <span class="text-amber-200">▬ Wall</span>: nothing walks, is pushed or is aimed across it, unless a card pierces
                                walls
                            </li>
                            <li><span class="text-emerald-400">▲▲ Forest</span>: costs 2 to enter</li>
                            <li><span class="text-amber-400">◎ Reactor Core</span>: owner gains 1 Energy a turn</li>
                            <li><span class="text-cyan-400">◆ Energy Well</span>: first visit gains 2 Energy</li>
                            <li><span class="text-violet-400">⌒ Comms Array</span>: owner sees enemy traps within 3</li>
                        </ul>
                    </div>
                    <HexBoard
                        :cells="m.cells"
                        :walls="m.walls"
                        :moves="moves"
                        :players="m.players"
                        :active-seat="m.turn.active"
                        :reachable="reachable"
                        :path="path"
                        :targets="targets"
                        :marked="marked"
                        :target-seats="cardSeats"
                        :drone-targets="cardDrones"
                        :selected-drone="droneSel"
                        :you="you"
                        :emblems="emblems"
                        :structures="m.structures"
                        :traps="m.mine?.traps"
                        :spotted="m.mine?.spotted"
                        @hex="onHex"
                        @champion="onChampion"
                    />
                    <div
                        class="pointer-events-none absolute inset-x-2 bottom-2 z-20 flex flex-col gap-2 [&>*]:pointer-events-auto"
                        data-testid="board-overlay"
                    >
                        <StrugglePanel
                            v-if="pending && inStruggle && pending.struggle"
                            mode="bid"
                            :card="m.cards[pending.card]"
                            :attacker="pending.struggle.attacker"
                            :defender="pending.struggle.defender"
                            :struggle="pending.struggle"
                            :you="you"
                            :my-turn="myBidTurn"
                            :my-energy="myPlayer?.energy ?? 0"
                            :pitchable="pitchable"
                            :cards-left="
                                Math.max(
                                    0,
                                    (m.mine?.struggle_cards ?? 0) -
                                        (you === pending.struggle.attacker ? pending.struggle.attacker_cards : pending.struggle.defender_cards),
                                )
                            "
                            :my-credit="you === pending.struggle.attacker ? pending.struggle.attacker_credit : pending.struggle.defender_credit"
                            :names="seatNames"
                            :busy="busy"
                            :seconds-left="secondsLeft"
                            :collapsed="struggleHidden"
                            @toggle="struggleHidden = !struggleHidden"
                            @bid="placeBid"
                            @concede="concede"
                            @skip="skip"
                        />
                        <StrugglePanel
                            v-else-if="pending && amResponder && pending.can_contest"
                            mode="contest"
                            :card="m.cards[pending.card]"
                            :attacker="pending.source"
                            :defender="pending.responder"
                            :struggle="null"
                            :you="you"
                            :my-turn="true"
                            :my-energy="myPlayer?.energy ?? 0"
                            :pitchable="pitchable"
                            :cards-left="m.mine?.struggle_cards ?? 0"
                            :my-credit="0"
                            :names="seatNames"
                            :busy="busy"
                            :seconds-left="secondsLeft"
                            :collapsed="struggleHidden"
                            @toggle="struggleHidden = !struggleHidden"
                            @contest="contest"
                        />
                        <div
                            v-if="pending && !inStruggle"
                            role="status"
                            class="!pointer-events-none flex flex-wrap items-center gap-3 rounded-lg border px-3 py-2 text-sm shadow-lg backdrop-blur [&_button]:!pointer-events-auto"
                            :class="amResponder ? 'border-amber-400 bg-amber-950 text-amber-100' : 'border-slate-700 bg-slate-900 text-slate-300'"
                        >
                            <button
                                v-if="m.cards[pending.card]"
                                type="button"
                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-950/80 ring-1 ring-slate-500 hover:bg-slate-800"
                                :aria-label="`View ${cardName(pending.card)} full size`"
                                data-testid="pending-card"
                                @click="viewCard = m.cards[pending.card]"
                            >
                                <svg
                                    viewBox="0 0 24 24"
                                    class="h-4 w-4"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                            </button>
                            <span>
                                <strong>{{ name(pending.source) }}</strong> played <strong>{{ cardName(pending.card) }}</strong><template
                                    v-if="amResponder"
                                >
                                    and it affects you.</template
                                ><template v-else>. Waiting for {{ name(pending.responder) }}.</template>
                            </span>
                            <span class="text-xs tabular-nums opacity-70">{{ clock(secondsLeft) }}</span>
                            <Button v-if="amResponder" size="sm" variant="secondary" :disabled="busy" @click="send({ type: 'pass_reaction' })"
                                >Pass</Button
                            >
                            <Button
                                v-else-if="secondsLeft === 0"
                                size="sm"
                                variant="outline"
                                class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                                :disabled="busy"
                                @click="skip"
                                >Skip</Button
                            >
                        </div>

                        <div
                            v-if="showRecap"
                            class="flex items-start gap-3 rounded-md border border-sky-800 bg-sky-950/40 px-3 py-2 text-sm text-sky-100"
                            data-testid="recap"
                        >
                            <div class="flex-1"><span class="font-semibold">Since your last turn: </span>{{ recap.join(' ') }}</div>
                            <button type="button" class="text-xs text-sky-300 hover:underline" @click="recapOpenFor = m.turn.round">Dismiss</button>
                        </div>
                    </div>
                </div>

                <div
                    v-if="amResponder && selectedCard"
                    class="sticky bottom-0 z-10 -mx-4 flex flex-wrap gap-2 border-t border-slate-800 bg-slate-950/95 px-4 py-2 lg:static lg:mx-0 lg:border-0 lg:bg-transparent lg:p-0"
                >
                    <Button v-if="needsNoTarget" :disabled="busy" @click="playSelected">Play card</Button>
                    <span v-else class="self-center text-sm text-amber-300">Now click a glowing hex on the board.</span>
                    <Button
                        variant="outline"
                        class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                        @click="selected = null"
                        >Cancel</Button
                    >
                </div>

                <div
                    v-if="canAct"
                    class="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center gap-2 border-t border-slate-800 bg-slate-950/95 px-4 py-2 lg:static lg:mx-0 lg:border-0 lg:bg-transparent lg:p-0"
                    data-testid="actions"
                >
                    <Button
                        v-if="phase === 'respawn' && returnTo && giveUp.length === cost"
                        :disabled="busy"
                        @click="send({ type: 'respawn', hex: returnTo, lose: giveUp })"
                        >Return and give up {{ cost }} tile{{ cost > 1 ? 's' : '' }}</Button
                    >
                    <template v-if="canBuild && !selectedCard">
                        <Button
                            v-for="k in ['tower', 'depot', 'barricade'] as const"
                            :key="k"
                            variant="outline"
                            size="sm"
                            class="border-slate-600 bg-transparent capitalize text-slate-100 hover:bg-slate-800 hover:text-white"
                            :class="building === k ? 'ring-2 ring-cyan-400' : ''"
                            :disabled="busy || (myPlayer?.energy ?? 0) < (m.structure_costs?.[k] ?? 99)"
                            :data-testid="`build-${k}`"
                            :title="STRUCTURE_TEXT[k]"
                            @click="
                                building = building === k ? null : k;
                                buildTile = null;
                                path = [];
                            "
                            >{{ k }} {{ m.structure_costs?.[k] }}⚡</Button
                        >
                        <Button
                            v-for="k in seized.length ? (['capture', 'dismantle'] as const) : []"
                            :key="k"
                            variant="outline"
                            size="sm"
                            class="border-amber-500/60 bg-transparent capitalize text-amber-200 hover:bg-slate-800 hover:text-white"
                            :class="building === k ? 'ring-2 ring-amber-400' : ''"
                            :disabled="busy || (myPlayer?.energy ?? 0) < seizeCost"
                            :data-testid="`build-${k}`"
                            :title="`${k === 'capture' ? 'Make the enemy structure yours' : 'Tear the enemy structure down'}: costs what it cost to build.`"
                            @click="
                                building = building === k ? null : k;
                                buildTile = null;
                                path = [];
                            "
                            >{{ k }}</Button
                        >
                    </template>
                    <Button
                        v-if="hasSwarm && m.turn.remaining_move > 0 && !selectedCard"
                        variant="outline"
                        class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                        :disabled="busy"
                        @click="
                            launching = !launching;
                            droneSel = null;
                            path = [];
                        "
                        >{{ launching ? 'Cancel launch' : 'Launch drone' }}</Button
                    >
                    <Button v-if="path.length" :disabled="busy" @click="send({ type: 'move', path })">Confirm move ({{ path.length }})</Button>
                    <Button
                        v-if="path.length"
                        variant="outline"
                        class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                        @click="path = path.slice(0, -1)"
                        >Undo step</Button
                    >
                    <Button
                        v-if="path.length"
                        variant="outline"
                        class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                        @click="path = []"
                        >Clear path</Button
                    >
                    <Button v-if="needsNoTarget" :disabled="busy" @click="playSelected">Play card</Button>
                    <Button
                        v-if="selectedCard"
                        variant="outline"
                        class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                        @click="selected = null"
                        >Cancel</Button
                    >
                    <Button
                        v-if="phase !== 'respawn'"
                        :variant="nudge || selectedCard || path.length ? 'secondary' : 'default'"
                        class="ml-auto min-w-28 lg:ml-0"
                        :disabled="busy"
                        @click="send({ type: 'end_turn' })"
                        >End turn</Button
                    >
                    <span v-if="nudge" class="text-xs text-amber-300" data-testid="nudge">{{ nudge }}</span>
                </div>

                <section v-if="m.mine" aria-label="Your hand">
                    <div class="mb-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-400 [&>*]:whitespace-nowrap">
                        <span class="font-semibold uppercase tracking-wide">Your hand ({{ m.mine.hand.length }})</span>
                        <button
                            type="button"
                            class="rounded-sm border border-slate-700 px-2 py-0.5 text-xs uppercase tracking-wide text-slate-300 hover:bg-slate-800"
                            :aria-expanded="handOpen"
                            data-testid="hand-toggle"
                            @click="toggleHand"
                        >
                            {{ handOpen ? 'Hide' : 'Show' }}
                        </button>
                        <span v-if="myPlayer">⚡ {{ myPlayer.energy }}/{{ m.turn.energy_cap }} Energy</span>
                        <span v-if="myPlayer"
                            >Draw {{ myPlayer.draw_count }} ·
                            <span
                                role="button"
                                tabindex="0"
                                class="cursor-pointer underline decoration-dotted hover:text-slate-100"
                                @click="pile = { title: 'Your discard pile', ids: myPlayer.discard }"
                                @keydown.enter="pile = { title: 'Your discard pile', ids: myPlayer.discard }"
                                >Discard {{ myPlayer.discard.length }}</span
                            ></span
                        >
                    </div>
                    <p v-for="(ids, seat) in m.mine.seen_hands" :key="seat" data-testid="seen-hand" class="mb-1 text-sm text-amber-300">
                        {{ name(Number(seat)) }}'s hand:
                        <span v-if="!ids.length" class="ml-2 text-slate-400">empty</span>
                        <span v-for="(id, i) in ids" :key="i" class="ml-2 rounded-sm border border-amber-400/40 px-2 py-0.5">{{
                            m.cards[id]?.name ?? id
                        }}</span>
                    </p>
                    <p v-if="m.mine.peek.length" data-testid="peek" class="mb-1 text-sm text-cyan-300">
                        Top of your deck, next first:
                        <span v-for="(id, i) in m.mine.peek" :key="i" class="ml-2 rounded-sm border border-cyan-400/40 px-2 py-0.5">{{
                            m.cards[id]?.name ?? id
                        }}</span>
                    </p>
                    <div v-show="handOpen" class="flex snap-x gap-3 overflow-x-auto pb-3 pt-3">
                        <HandCard
                            v-for="(c, hi) in m.mine.hand"
                            :key="c.instance"
                            :hotkey="hi + 1"
                            :card="m.cards[c.card]"
                            :options="c.options"
                            :selected="selected === c.instance"
                            :can-pitch="canPitch"
                            @pick="pick(c.instance)"
                            @pitch="send({ type: 'pitch', instance: c.instance })"
                        />
                        <p v-if="!m.mine.hand.length" class="text-sm text-slate-400">No cards in hand.</p>
                        <div v-if="m.mine.signature.length" class="mx-1 w-px shrink-0 self-stretch bg-slate-700" aria-hidden="true" />
                        <HandCard
                            v-for="(c, si) in m.mine.signature"
                            :key="c.instance"
                            :hotkey="m.mine.hand.length + si + 1"
                            :card="m.cards[c.card]"
                            :options="c.options"
                            :selected="selected === c.instance"
                            signature
                            @pick="pick(c.instance)"
                        />
                    </div>
                </section>
            </main>

            <aside class="flex min-w-0 flex-col gap-4 lg:min-h-0 lg:overflow-y-auto">
                <section
                    v-if="game.puzzle"
                    class="rounded-md border px-3 py-3 text-sm"
                    :class="
                        game.puzzle.solved === true
                            ? 'border-emerald-600 bg-emerald-950/40'
                            : game.puzzle.solved === false
                              ? 'border-rose-700 bg-rose-950/40'
                              : 'border-cyan-900 bg-cyan-950/40'
                    "
                    aria-label="Puzzle"
                    data-testid="puzzle-panel"
                >
                    <p class="text-xs uppercase tracking-[0.2em] text-cyan-300">Puzzle</p>
                    <h2 class="text-lg font-bold">{{ game.puzzle.title }}</h2>
                    <p class="mt-1 text-slate-300">{{ game.puzzle.text }}</p>
                    <p class="mt-2 font-semibold text-slate-100" data-testid="puzzle-goal">{{ game.puzzle.goal }}</p>
                    <p v-if="game.puzzle.solved === true" class="mt-2 font-semibold text-emerald-300" data-testid="puzzle-result">✓ Solved!</p>
                    <p v-else-if="game.puzzle.solved === false" class="mt-2 font-semibold text-rose-300" data-testid="puzzle-result">
                        ✗ Not this time: the turn ended before the goal was met.
                    </p>
                    <details v-if="game.puzzle.solved !== true" class="mt-2 text-slate-300">
                        <summary class="cursor-pointer text-cyan-300 hover:underline" data-testid="puzzle-hint">Hint</summary>
                        <p class="mt-1">{{ game.puzzle.hint }}</p>
                    </details>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <Button size="sm" variant="secondary" data-testid="puzzle-retry" @click="router.post(route('puzzles.start', game.puzzle.id))">
                            {{ game.puzzle.solved === null ? 'Start over' : 'Try again' }}
                        </Button>
                        <Button
                            v-if="game.puzzle.solved === true && game.puzzle.next"
                            size="sm"
                            data-testid="puzzle-next"
                            @click="router.post(route('puzzles.start', game.puzzle.next))"
                            >Next puzzle</Button
                        >
                        <Link :href="route('puzzles.index')" class="self-center text-cyan-300 hover:underline" data-testid="puzzle-list"
                            >All puzzles</Link
                        >
                    </div>
                </section>
                <div
                    v-if="game.practice && !game.puzzle && game.status === 'active'"
                    class="rounded-md border border-cyan-900 bg-cyan-950/40 px-3 py-2 text-sm"
                    data-testid="lesson"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-cyan-200">{{ lessonsOff || !lesson ? 'Practice match' : `Lesson: ${lesson.title}` }}</span>
                        <button type="button" class="text-xs text-cyan-300 hover:underline" @click="toggleLessons">
                            {{ lessonsOff ? 'Show lessons' : 'Hide lessons' }}
                        </button>
                    </div>
                    <p v-if="!lessonsOff && lesson" class="mt-1 text-slate-300">{{ lesson.body }}</p>
                </div>
                <section class="space-y-2" aria-label="Players">
                    <article
                        v-for="p in m.players"
                        :key="p.seat"
                        class="rounded-lg border bg-slate-900 p-3 text-sm"
                        :class="p.seat === m.turn.active ? 'border-sky-500' : 'border-slate-800'"
                    >
                        <button
                            type="button"
                            class="flex w-full flex-col gap-1.5 text-left"
                            :aria-expanded="isOpen(p.seat)"
                            :data-testid="`player-toggle-${p.seat}`"
                            @click="toggleSeat(p.seat)"
                        >
                            <span class="flex items-center gap-2">
                                <SeatMark :seat="p.seat" :size="16" />
                                <span class="font-semibold">{{ name(p.seat) }}</span>
                                <span
                                    v-if="teamOf(p.seat) !== null"
                                    class="rounded bg-slate-800 px-1.5 text-xs text-cyan-200"
                                    data-testid="team-badge"
                                    >Team {{ teamOf(p.seat) === 1 ? 'A' : 'B' }}</span
                                >
                                <span v-if="p.seat === you" class="text-xs text-slate-400">(you)</span>
                                <span v-if="p.eliminated" class="rounded bg-rose-900 px-2 text-xs">out</span>
                                <span v-else-if="p.defeated" class="rounded bg-amber-900 px-2 text-xs">defeated</span>
                                <span class="ml-auto text-xs text-slate-400" aria-hidden="true">{{ isOpen(p.seat) ? '▾' : '▸' }}</span>
                            </span>
                            <span class="text-xs text-slate-400" data-testid="loadout-line"
                                >{{ seatOf(p.seat)?.champion_name }} · {{ seatOf(p.seat)?.coach_name }} · {{ seatOf(p.seat)?.sponsor_name }}</span
                            >
                            <span class="h-1.5 w-full overflow-hidden rounded-full bg-slate-800" aria-hidden="true">
                                <span
                                    class="block h-full bg-emerald-400"
                                    :style="{ width: `${Math.max(0, Math.min(100, (p.health / p.max_health) * 100))}%` }"
                                ></span>
                            </span>
                            <span class="flex flex-wrap gap-x-3 text-xs text-slate-300">
                                <span>❤ {{ p.health }}/{{ p.max_health }}</span>
                                <span :title="`${p.tiles} of ${m.turn.tiles_to_win} tiles needed to win`"
                                    >▣ {{ Math.round((p.tiles / m.turn.tiles_to_win) * 100) }}%</span
                                >
                                <span>⚡ {{ p.energy }}</span>
                                <span>🂠 {{ p.hand_count ?? '?' }}</span>
                                <span v-if="p.equipment.length">⚙ {{ p.equipment.length }}</span>
                            </span>
                        </button>
                        <p
                            v-if="
                                p.rooted ||
                                p.silenced ||
                                p.ward ||
                                p.flies ||
                                p.cloaked ||
                                p.veiled ||
                                p.renown ||
                                p.forecast ||
                                p.bounty ||
                                p.incoming
                            "
                            class="mt-2 flex flex-wrap gap-1 text-xs"
                            data-testid="statuses"
                        >
                            <span
                                v-if="p.rooted"
                                class="rounded-sm border border-lime-400/40 px-1.5 py-0.5 text-lime-300"
                                title="Cannot walk this turn"
                                >Rooted</span
                            >
                            <span
                                v-if="p.silenced"
                                class="rounded-sm border border-orange-400/40 px-1.5 py-0.5 text-orange-300"
                                title="Cannot play Reactions this turn"
                                >Silenced</span
                            >
                            <span v-if="p.ward" class="rounded-sm border border-sky-400/40 px-1.5 py-0.5 text-sky-300" title="Absorbs the next damage"
                                >Ward {{ p.ward }}</span
                            >
                            <span v-if="p.flies" class="rounded-sm border border-slate-400/40 px-1.5 py-0.5 text-slate-200" title="Walks past walls"
                                >Flies</span
                            >
                            <span v-if="p.cloaked" class="rounded-sm border border-violet-400/40 px-1.5 py-0.5 text-violet-300">Cloaked</span>
                            <span v-if="p.veiled" class="rounded-sm border border-slate-500 px-1.5 py-0.5 text-slate-300">Veiled</span>
                            <span v-if="p.renown" class="rounded-sm border border-amber-400/40 px-1.5 py-0.5 text-amber-300"
                                >★ Renown {{ p.renown }}</span
                            >
                            <span v-if="p.bounty" class="rounded-sm border border-rose-400/40 px-1.5 py-0.5 text-rose-300"
                                >Bounty {{ p.bounty }}</span
                            >
                            <span v-if="p.incoming" class="rounded-sm border border-emerald-400/40 px-1.5 py-0.5 text-emerald-300"
                                >+{{ p.incoming }} Energy incoming</span
                            >
                            <span v-if="p.forecast" class="rounded-sm border border-cyan-400/40 px-1.5 py-0.5 text-cyan-300"
                                >Forecast: {{ p.forecast }}</span
                            >
                        </p>
                        <div v-show="isOpen(p.seat)" data-testid="player-detail">
                            <div class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-xs text-slate-300">
                                <span>⚡ {{ p.energy }}/{{ p.energy_cap ?? m.turn.energy_cap }}</span>
                                <span>▣ {{ p.tiles }}/{{ m.turn.tiles_to_win }} tiles</span>
                                <span>🂠 {{ p.hand_count ?? '?' }}/{{ p.max_hand }} in hand</span>
                                <span>Speed {{ p.speed }}</span>
                                <span>Range {{ p.range }}</span>
                            </div>
                            <details v-if="p.signature.passive" class="mt-2 text-xs text-slate-300" data-testid="passive">
                                <summary class="cursor-pointer select-none">
                                    <span class="font-semibold text-slate-100">{{ p.signature.passive.name }}.</span>
                                    <span class="text-cyan-300">details</span>
                                </summary>
                                <p class="mt-1 text-slate-300">{{ p.signature.passive.text }}</p>
                            </details>
                            <button
                                v-if="p.seat !== you && p.discard.length"
                                type="button"
                                class="mt-2 text-xs text-slate-300 underline decoration-dotted hover:text-slate-100"
                                @click="pile = { title: `${name(p.seat)}'s discard pile`, ids: p.discard }"
                            >
                                Their discard pile ({{ p.discard.length }})
                            </button>
                            <p v-if="p.drones?.length" class="mt-2 text-xs text-slate-300" data-testid="drone-slots">
                                ◆ {{ p.drones.length }} drone{{ p.drones.length > 1 ? 's' : '' }} (each fills an item slot)
                            </p>
                            <ul v-if="p.equipment.length" class="mt-2 space-y-1" :aria-label="`${name(p.seat)} equipment`">
                                <li
                                    v-for="item in p.equipment"
                                    :key="item.instance"
                                    data-testid="equipment"
                                    class="rounded border border-slate-700 bg-slate-800/60 p-2 text-xs"
                                    :class="canDestroy(p.seat) ? 'border-amber-500 ring-1 ring-amber-500' : ''"
                                >
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-slate-100">{{ m.cards[item.card].name }}</span>
                                        <span v-if="m.cards[item.card].equipment?.cash_in" class="ml-auto text-amber-300" title="Charge">
                                            ⚡ {{ item.charge
                                            }}<template v-if="m.cards[item.card].equipment?.cash_in"
                                                >/{{ m.cards[item.card].equipment?.cash_in?.cost }}</template
                                            >
                                        </span>
                                    </div>
                                    <p class="mt-1 text-slate-300"><KeywordText :text="m.cards[item.card].text" /></p>
                                    <div
                                        v-if="p.seat === you && canUseOwn && m.cards[item.card].equipment?.cash_in"
                                        class="mt-2 flex flex-wrap gap-1"
                                    >
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            :disabled="busy || (myPlayer?.energy ?? 0) < 1"
                                            @click="send({ type: 'charge', instance: item.instance, amount: 1 })"
                                            >Charge +1</Button
                                        >
                                        <Button
                                            size="sm"
                                            :disabled="busy || !cashable(item)"
                                            @click="send({ type: 'cash_in', instance: item.instance })"
                                            >Cash in</Button
                                        >
                                    </div>
                                    <Button
                                        v-if="canDestroy(p.seat)"
                                        size="sm"
                                        class="mt-2"
                                        :disabled="busy"
                                        @click="
                                            send({
                                                type: 'play_card',
                                                instance: selectedCard!.instance,
                                                target_player: p.seat,
                                                target_item: item.instance,
                                            })
                                        "
                                        >Destroy this</Button
                                    >
                                </li>
                            </ul>
                        </div>
                    </article>
                </section>

                <section class="flex min-h-[14rem] flex-1 flex-col rounded-lg border border-slate-800 bg-slate-900 p-3">
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-400">Log</h2>
                    <div class="min-h-0 flex-1 overflow-y-auto">
                        <GameLog :log="game.log ?? []" :seats="game.seats" :cards="m.cards" />
                        <Link v-if="you !== null" :href="route('games.log', game.uuid)" class="mt-2 block text-xs text-cyan-300 hover:underline"
                            >Full match log</Link
                        >
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>
