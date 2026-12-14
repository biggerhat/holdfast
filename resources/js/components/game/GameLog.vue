<script setup lang="ts">
import CardFace from '@/components/game/CardFace.vue';
import SeatMark from '@/components/game/SeatMark.vue';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { seatColour, type CardDef, type LogEntry, type SeatInfo } from '@/types/game';
import { computed, ref } from 'vue';

const props = withDefaults(defineProps<{ log: LogEntry[]; seats: SeatInfo[]; cards: Record<string, CardDef>; limit?: number }>(), { limit: 40 });

const name = (n: number | null | undefined) => (n == null ? 'Something' : (props.seats.find((s) => s.number === n)?.name ?? `Player ${n}`));

const cardName = (id: string) => props.cards[id]?.name ?? id;

function describe(e: LogEntry): string | null {
    const d = e.data;
    switch (e.type) {
        case 'match_started':
            return 'The match begins.';
        case 'turn_order':
            return `Turn order drawn: ${(d.players as number[]).map((p) => name(p)).join(', then ')}.`;
        case 'turn_started':
            return `${name(d.player)}'s turn (round ${d.round}).`;
        case 'champion_moved':
            return `${name(d.player)} moved ${d.path.length} hex${d.path.length === 1 ? '' : 'es'}.`;
        case 'equipment_stolen':
            return `${name(d.player)} took ${props.cards[d.card]?.name ?? d.card} from ${name(d.from)}.`;
        case 'equipment_charged':
            return `${name(d.player)}'s equipment gained ${d.amount} charge.`;
        case 'energy_invested':
            return `${name(d.player)} invested: ${d.amount} Energy in ${d.turns} turns.`;
        case 'bounty_set':
            return `${name(d.player)} has a bounty of ${d.amount} Energy on their head.`;
        case 'bounty_claimed':
            return `${name(d.player)} claimed the bounty on ${name(d.target)}: +${d.amount} Energy.`;
        case 'cloaked':
            return `${name(d.player)} is cloaked: only reachable from next to them.`;
        case 'decloaked':
            return `${name(d.player)} is no longer cloaked.`;
        case 'veiled':
            return `${name(d.player)} hid their hand and discard pile.`;
        case 'renown_changed':
            return d.amount > 0
                ? `${name(d.player)} gained ${d.amount} renown (${d.renown}).`
                : d.amount < 0
                  ? `${name(d.player)} spent ${-d.amount} renown.`
                  : null;
        case 'hand_cut':
            return `${name(d.player)} will draw ${d.amount} fewer card${d.amount === 1 ? '' : 's'} next turn.`;
        case 'card_culled':
            return `${name(d.player)} sent the top card of their draw pile to the bottom.`;
        case 'forecast_set':
            return `${name(d.player)} forecasts: ${d.kind}.`;
        case 'forecast_resolved':
            return d.hit ? `${name(d.player)}'s forecast (${d.kind}) came true.` : `${name(d.player)}'s forecast (${d.kind}) missed.`;
        case 'champion_braced':
            return `${name(d.player)} cannot be moved.`;
        case 'tile_overgrown':
            return `${name(d.player)} let a tile grow over into Forest.`;
        case 'drone_deployed':
            return `${name(d.player)} launched a drone.`;
        case 'drone_moved':
            return `${name(d.player)} moved a drone.`;
        case 'drone_destroyed':
            return d.why === 'sacrificed' ? `${name(d.owner)} spent a drone.` : `A drone of ${name(d.owner)} was destroyed.`;
        case 'champion_forced':
            return `${name(d.source)} ${d.mode === 'pull' ? 'pulled' : 'pushed'} ${name(d.player)} ${d.path.length} hex${d.path.length === 1 ? '' : 'es'}.`;
        case 'collision':
            return `${name(d.player)} slammed into something and took ${d.damage} damage.`;
        case 'champions_swapped':
            return `${name(d.a)} and ${name(d.b)} swapped places.`;
        case 'tile_claimed':
            return d.previous_owner ? `${name(d.owner)} took a tile from ${name(d.previous_owner)}.` : `${name(d.owner)} claimed a tile.`;
        case 'trap_set':
            return `${name(d.player)} set a trap somewhere.`;
        case 'trap_placed':
            return `You hid a ${d.kind} at ${d.hex}.`;
        case 'trap_triggered':
            return d.kind === 'mine'
                ? `${name(d.victim)} stepped on ${name(d.owner)}'s hidden mine!`
                : `${name(d.victim)} was caught in ${name(d.owner)}'s hidden snare and stopped.`;
        case 'energy_well_tapped':
            return d.amount > 0
                ? `${name(d.player)} tapped an Energy Well and gained ${d.amount} Energy.`
                : `${name(d.player)} tapped an Energy Well, but was already full.`;
        case 'tile_changed':
            return d.owner ? `A tile became ${name(d.owner)}'s.` : 'A tile became neutral.';
        case 'card_played':
            return d.card ? `${name(d.player)} played ${props.cards[d.card]?.name ?? d.card}.` : `${name(d.player)} played a card face down.`;
        case 'cards_drawn':
            return d.count ? `${name(d.player)} drew ${d.count} card${d.count === 1 ? '' : 's'}${d.reshuffled ? ' (reshuffled)' : ''}.` : null;
        case 'damage_dealt':
            return `${name(d.target)} took ${d.amount} damage (${d.health} left).`;
        case 'healed':
            return `${name(d.player)} healed ${d.amount}.`;
        case 'energy_gained':
            return d.amount ? `${name(d.player)} gained ${d.amount} Energy.` : null;
        case 'reaction_played':
            return `${name(d.player)} answered with ${props.cards[d.card]?.name ?? d.card}.`;
        case 'reaction_timed_out':
            return `${name(d.player)} ran out of time to respond.`;
        case 'damage_reduced':
            return `${d.prevented} damage to ${name(d.target)} was prevented.`;
        case 'action_fizzled':
            return `${props.cards[d.card]?.name ?? 'The card'} fizzled: ${name(d.target)} was out of range.`;
        case 'struggle_contested':
            return `${name(d.player)} contested ${props.cards[d.card]?.name ?? 'the card'}, bidding ${d.bid}.`;
        case 'struggle_started':
            return d.high_stakes ? `${props.cards[d.card]?.name ?? 'The card'} starts a Power Struggle!` : 'The Power Struggle begins.';
        case 'struggle_bid':
            return `${name(d.player)} bid ${d.bid}.`;
        case 'struggle_conceded':
            return d.automatic ? `${name(d.player)} could not raise, and gave up.` : `${name(d.player)} gave up the struggle.`;
        case 'struggle_resolved':
            return `${name(d.winner)} won the struggle. ${name(d.attacker)} spent ${d.attacker_spent}, ${name(d.defender)} spent ${d.defender_spent}.`;
        case 'champion_defeated':
            return `${name(d.player)}'s Champion was defeated${d.killer ? ` by ${name(d.killer)}` : ''}.`;
        case 'silenced':
            return `${name(d.player)} cannot play Reactions for the rest of this turn.`;
        case 'hand_revealed':
            return `${name(d.player)} is looking at ${name(d.target)}'s hand.`;
        case 'pitch_added':
            return `${name(d.player)} may pitch ${d.amount} more card${d.amount === 1 ? '' : 's'} this turn.`;
        case 'hand_refreshed':
            return `${name(d.player)} threw back ${d.count} card${d.count === 1 ? '' : 's'} and drew a fresh hand.`;
        case 'cards_found':
            return `${name(d.player)} searched their deck for a ${d.type}.`;
        case 'rooted':
            return `${name(d.player)} is rooted: no moving next turn.`;
        case 'energy_drained':
            return `${name(d.player)} lost ${d.amount} Energy.`;
        case 'cards_discarded':
            return `${name(d.player)} discarded ${d.cards.map(cardName).join(', ')}.`;
        case 'ward_gained':
            return `${name(d.player)} gained a ward of ${d.amount}.`;
        case 'range_added':
            return `${name(d.player)} gained +${d.amount} Range this turn.`;
        case 'retaliated':
            return `${name(d.target)} took ${d.amount} damage in return.`;
        case 'last_stand':
            return `${name(d.player)} refused to fall and was left on 1 Health.`;
        case 'cards_recalled':
            return `${name(d.player)} recalled ${d.cards.map(cardName).join(', ')} from the discard pile.`;
        case 'discard_recycled':
            return `${name(d.player)} shuffled ${d.count} discarded card${d.count === 1 ? '' : 's'} back into their deck.`;
        case 'foresight':
            return `${name(d.player)} looked at the top of their deck.`;
        case 'card_pitched':
            return d.into_bid
                ? `${name(d.player)} pitched ${cardName(d.card)} into the bid (+${d.into_bid}).`
                : `${name(d.player)} pitched ${cardName(d.card)} for ${d.gained} Energy.`;
        case 'struggle_clause':
            return `${cardName(d.card)} pays off for ${name(d.player)}: ${({ draw: 'draws a card', gain_energy: 'gains 1 Energy', heal: 'heals 1' } as Record<string, string>)[d.type] ?? d.type}.`;
        case 'equipment_played':
            return `${name(d.player)} put ${cardName(d.card)} into play.`;
        case 'equipment_charged':
            return `${name(d.player)} charged equipment (now ${d.charge}).`;
        case 'equipment_cashed_in':
            return `${name(d.player)} cashed in ${cardName(d.card)} for ${d.spent} charge${d.consumed ? ' and used it up' : ''}.`;
        case 'equipment_removed':
            return `${name(d.player)}'s ${cardName(d.card)} was ${d.why}.`;
        case 'champion_respawned':
            return `${name(d.player)}'s Champion returned${d.tiles_lost ? `, giving up ${d.tiles_lost} tile${d.tiles_lost > 1 ? 's' : ''}` : ''}.`;
        case 'player_quit':
            return `${name(d.player)} quit: their Champion and tiles are gone.`;
        case 'player_eliminated':
            return `${name(d.player)} is out of the match.`;
        case 'match_won':
            return d.team
                ? `${name(d.player)}'s team wins${d.limit ? ' on tiles' : ''}!`
                : d.limit
                  ? `Time is up: ${name(d.player)} wins on tiles.`
                  : `${name(d.player)} wins!`;
        case 'structure_built':
            return d.kind === 'barricade' ? `${name(d.player)} built a barricade wall.` : `${name(d.player)} built a ${d.kind} for ${d.cost} Energy.`;
        case 'structure_taken':
            return `${name(d.player)} ${d.mode === 'capture' ? 'captured' : 'dismantled'} a ${d.kind} for ${d.cost} Energy.`;
        case 'veteran':
            return `${name(d.player)} is now a veteran: ${d.name}. ${d.text}`;
        case 'turn_timeout':
            return `${name(d.player)} ran out of time: the game played on for them.`;
        case 'overload':
            return `Overload: ${name(d.player)} is behind on tiles and takes ${d.amount} damage.`;
        default:
            return null; // phase_changed, turn_ended, movement_added: not worth a line
    }
}

/** How a line is drawn: damage in red, healing and income in green and gold, a new turn as a heading. */
const TONE: Record<string, string> = {
    damage_dealt: 'text-rose-300',
    collision: 'text-rose-300',
    overload: 'text-rose-300',
    champion_defeated: 'font-semibold text-rose-300',
    player_eliminated: 'font-semibold text-rose-300',
    healed: 'text-emerald-300',
    energy_gained: 'text-amber-300',
    bounty_claimed: 'text-amber-300',
    match_won: 'font-semibold text-amber-300',
};

interface Line {
    segments: { text: string; seat?: number; card?: string }[];
    tone: string;
    heading: boolean;
}

const escapeRe = (t: string) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
/** Every card id an entry mentions, so only those names in its sentence become links (a card called "Boots" must not light up a player's name). */
function cardsIn(data: Record<string, any>): string[] {
    const ids = new Set<string>();
    const visit = (v: unknown) => {
        if (typeof v === 'string' && props.cards[v]) ids.add(v);
        else if (Array.isArray(v)) v.forEach(visit);
    };
    Object.values(data).forEach(visit);
    return [...ids];
}

/** Split a sentence around the players' names (each drawn in its own colour and shape) and the cards it mentions (clickable). */
function segmentsOf(text: string, cardIds: string[]): Line['segments'] {
    const names = props.seats.filter((s) => s.name).map((s) => ({ n: s.number, name: s.name }));
    const cards = cardIds.map((id) => ({ id, name: props.cards[id].name }));
    const all = [...names.map((x) => x.name), ...cards.map((x) => x.name)].sort((a, b) => b.length - a.length);
    if (!all.length) return [{ text }];
    const re = new RegExp(`(?<![\\w])(${all.map(escapeRe).join('|')})(?![\\w])`, 'g');
    return text
        .split(re)
        .filter((t) => t !== '')
        .map((t) => {
            const seat = names.find((x) => x.name === t)?.n;
            return seat ? { text: t, seat } : { text: t, card: cards.find((x) => x.name === t)?.id };
        });
}

const viewing = ref<string | null>(null);
const viewed = computed(() => (viewing.value ? props.cards[viewing.value] : null));

const lines = computed<Line[]>(() =>
    props.log
        .map((e) => ({ e, text: describe(e) }))
        .filter((x): x is { e: LogEntry; text: string } => x.text !== null)
        .slice(-props.limit)
        .reverse()
        .map(({ e, text }) => ({ segments: segmentsOf(text, cardsIn(e.data)), tone: TONE[e.type] ?? '', heading: e.type === 'turn_started' })),
);
</script>

<template>
    <ol class="space-y-1 text-sm text-slate-300">
        <li
            v-for="(l, i) in lines"
            :key="i"
            :class="[
                l.tone,
                l.heading ? 'mt-2 border-t border-slate-700 pt-1 font-semibold text-slate-100' : '',
                i === 0 && !l.tone ? 'text-slate-100' : '',
            ]"
        >
            <template v-for="(seg, j) in l.segments" :key="j">
                <span v-if="seg.seat" class="font-semibold" :style="{ color: seatColour(seg.seat) }"
                    ><SeatMark :seat="seg.seat" :size="11" /> {{ seg.text }}</span
                >
                <button
                    v-else-if="seg.card"
                    type="button"
                    class="rounded-sm font-medium text-cyan-300 underline decoration-dotted underline-offset-2 hover:text-cyan-200 focus-visible:outline focus-visible:outline-1 focus-visible:outline-cyan-300"
                    data-testid="log-card"
                    @click="viewing = seg.card!"
                >
                    {{ seg.text }}
                </button>
                <template v-else>{{ seg.text }}</template>
            </template>
        </li>
        <li v-if="!lines.length" class="text-slate-400">Nothing yet.</li>
    </ol>
    <Dialog :open="viewed !== null" @update:open="(o: boolean) => !o && (viewing = null)">
        <DialogContent class="w-[26rem] max-w-[92vw] border-slate-700 bg-slate-950 p-6 pt-8 text-slate-100">
            <DialogTitle class="sr-only">{{ viewed?.name }}</DialogTitle>
            <DialogDescription class="sr-only">Card details</DialogDescription>
            <div v-if="viewed" data-testid="card-dialog"><CardFace :card="viewed" /></div>
        </DialogContent>
    </Dialog>
</template>
