/** Game words, defined once: the Rules page lists them and card text underlines them with a tooltip. */
export const GLOSSARY: [term: string, definition: string][] = [
    ['Claim', 'Take ownership of a tile.'],
    ['Neutralize', 'Remove an owner from a tile, leaving it empty.'],
    ['Flip', 'Change a tile from its owner to yours.'],
    ['Speed', 'Movement points per turn.'],
    ['Range', 'How far away your attacks reach.'],
    ['Pitch', 'Discard a card for Energy.'],
    ['Anchor', 'Immunity to being moved by one card.'],
    ['Wall', 'A barrier on the edge between two tiles. Blocks walking, forced movement and aimed cards unless a card pierces walls.'],
    ['Pierces walls', 'This card can be aimed across walls. Mountains still block sight.'],
    ['Item slot', 'Room for equipment or a drone. Everyone has a few.'],
    ['Charge', 'Stored on equipment (by paying Energy, or by itself) and spent to cash it in. Shown as the battery icon.'],
    ['Discharge', 'Spend that much charge on the equipment to get the effect. "Then discard" means the equipment is used up.'],
    ['Covert', 'Played face down: everyone sees a card was played, not which.'],
    ['Forecast', 'A public prediction about the next enemy turn. If it comes true, you are paid.'],
    ['Ward', 'A shield that soaks up damage from cards until the start of your next turn.'],
    ['Renown', 'Builds up as the Celebrity General plays well, and is spent for damage or draws.'],
    ['Bounty', 'Energy placed on an enemy: whoever next damages it takes the Energy.'],
    [
        'Power Struggle',
        'This card cannot be dodged: it starts a Power Struggle. Attacker and target take turns raising an Energy bid, and the higher bid wins.',
    ],
    ['Struggle', 'A Power Struggle: attacker and target take turns raising an Energy bid, and the higher bid wins the prize.'],
    ['Spoils', 'Pitch this card into a Power Struggle bid and win, and you get this as well. The card is lost either way.'],
    ['Closer', 'Once this card has resolved, your turn is over: no more cards, no more walking.'],
    ['Contest', 'The target of a Contestable card may start a Power Struggle over it.'],
    ['Drone', 'A small unit that fills an item slot, blocks its tile, and dies to any damaging card with no answer.'],
    ['Pull', 'Drag a Champion toward the caster in a straight line, stopping beside them.'],
    ['Push', 'Send a Champion away in a straight line; hitting a mountain, wall, the edge or another Champion deals collision damage.'],
    ['Cloaked', 'Can only be targeted from an adjacent tile.'],
    ['Veiled', 'Hides its hand size and discard pile from the other players.'],
    ['Rooted', 'Cannot walk this turn.'],
    ['Silenced', 'Cannot play Reactions this turn.'],
    ['Flies', 'Walks past walls, paying 1 extra movement for each wall crossed.'],
    ['Incoming Energy', 'Energy that will be paid out to them at the start of a later turn.'],
    ['Trap', 'A hidden Snare or Static Mine. Triggers once on whoever steps there.'],
    ['Mine', 'A hidden trap that deals damage to the Champion that steps on it.'],
];

/** Mechanic names that card text sets in bold. */
const MECHANICS = new Set(['Power Struggle', 'Spoils', 'Closer', 'Discharge']);

const WORDS = GLOSSARY.filter(([term]) => !['Speed', 'Range', 'Claim', 'Flip', 'Neutralize'].includes(term));
const FORMS: Record<string, string> = {
    drones: 'Drone',
    pulls: 'Pull',
    pushes: 'Push',
    cloaked: 'Cloaked',
    traps: 'Trap',
    wards: 'Ward',
    struggles: 'Struggle',
    contestable: 'Contest',
    'a bounty': 'Bounty',
    mines: 'Mine',
};
const alternatives = [...WORDS.map(([t]) => t), ...Object.keys(FORMS)]
    .sort((a, b) => b.length - a.length)
    .map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
const PATTERN = new RegExp(`\\b(${alternatives.join('|')})\\b`, 'gi');

const lookup = (word: string): string | undefined => {
    const w = word.toLowerCase();
    const term = FORMS[w] ?? WORDS.find(([t]) => t.toLowerCase() === w)?.[0];

    return WORDS.find(([t]) => t === term)?.[1];
};

/** Split card text into plain pieces and glossary words (with their meaning). */
export function annotate(text: string): { text: string; hint?: string; bold?: boolean }[] {
    const out: { text: string; hint?: string; bold?: boolean }[] = [];
    let last = 0;
    for (const m of text.matchAll(PATTERN)) {
        const hint = lookup(m[0]);
        if (!hint) continue;
        if (m.index! > last) out.push({ text: text.slice(last, m.index) });
        out.push({ text: m[0], hint, bold: MECHANICS.has(WORDS.find(([t]) => t.toLowerCase() === m[0].toLowerCase())?.[0] ?? '') });
        last = m.index! + m[0].length;
    }
    if (last < text.length) out.push({ text: text.slice(last) });

    return out;
}

/** A game word's meaning, for a tooltip on a status chip or a stat. */
export const hint = (term: string): string => GLOSSARY.find(([t]) => t === term)?.[1] ?? '';
