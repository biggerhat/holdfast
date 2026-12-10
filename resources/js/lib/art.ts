/**
 * Artwork lookup. Drop an image into resources/art by the naming rules in docs/ART.md and it is used; where there
 * is none, the components fall back to the drawn (SVG) look, so art can arrive one piece at a time.
 *
 *   resources/art/{champions|coaches|sponsors}/<id>/portrait.png   a bust, 3:3.5 (shown in pickers and the draft)
 *   resources/art/{champions|coaches|sponsors}/<id>/token.png      the piece on the board, square, centred
 *   resources/art/{coaches|sponsors}/<id>/emblem.png                the round badge shown beside a coach or sponsor, square
 *   resources/art/terrain/<plain|mountain|forest|reactor_core|energy_well|comms_array>.png   a hex tile
 *   resources/art/drone.png                                         a drone on the board
 *   resources/art/cards/<card id>.png                               card illustration, 8:5
 *   resources/art/unit-icons/<unit id>.svg                          Gauntlet unit icon, white on black, square (game-icons.net, CC BY 3.0: see /credits)
 *   resources/art/card-icons/<card id>.svg                          card icon, white on black, square (game-icons.net, CC BY 3.0: see /credits)
 */
const files = import.meta.glob('/resources/art/**/*.{png,webp,jpg,jpeg,avif,svg}', { eager: true, query: '?url', import: 'default' }) as Record<
    string,
    string
>;

const parts: Record<string, string> = {};
const terrain: Record<string, string> = {};
const cards: Record<string, string> = {};
const cardIcons: Record<string, string> = {};
const unitIcons: Record<string, string> = {};
let drone: string | undefined;

for (const [path, url] of Object.entries(files)) {
    const rel = path.replace('/resources/art/', '').replace(/\.[a-z0-9]+$/, '');
    const seg = rel.split('/');
    if (['champions', 'coaches', 'sponsors'].includes(seg[0]) && seg.length === 3) parts[`${seg[1]}/${seg[2]}`] = url;
    else if (seg[0] === 'terrain' && seg.length === 2) terrain[seg[1]] = url;
    else if (seg[0] === 'cards' && seg.length === 2) cards[seg[1]] = url;
    else if (seg[0] === 'card-icons' && seg.length === 2) cardIcons[seg[1]] = url;
    else if (seg[0] === 'unit-icons' && seg.length === 2) unitIcons[seg[1]] = url;
    else if (rel === 'drone') drone = url;
}

/** The bust of a champion, coach or sponsor, if there is one. */
export const portraitArt = (id: string): string | undefined => parts[`${id}/portrait`];
/** The piece used on the board for a champion. */
/** The small round badge of a coach or sponsor (also used for champions where only a badge is shown). */
export const emblemArt = (id: string): string | undefined => parts[`${id}/emblem`];
export const tokenArt = (id: string): string | undefined => parts[`${id}/token`];
export const terrainArt = (terrainName: string): string | undefined => terrain[terrainName];
export const droneArt = (): string | undefined => drone;
/** A single-colour icon for a card (white on black, from game-icons.net): drawn tinted in the card's colour when there is no full illustration. */
export const cardIcon = (id: string): string | undefined => cardIcons[id];
/** A Gauntlet unit's single-colour icon (white on black, from game-icons.net), drawn in a side or trait colour. */
export const unitIcon = (id: string): string | undefined => unitIcons[id];
export const cardIllustration = (id: string): string | undefined => cards[id];

/** For the art checklist: everything that was found. */
export const artFound = () => ({ parts: Object.keys(parts), terrain: Object.keys(terrain), cards: Object.keys(cards), drone: drone !== undefined });
