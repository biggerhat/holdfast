/**
 * Artwork lookup. Drop an image into resources/art by the naming rules in docs/ART.md and it is used; where there
 * is none, the components fall back to the drawn (SVG) look, so art can arrive one piece at a time.
 *
 *   resources/art/{champions|coaches|sponsors}/<id>/portrait.png   a bust, 3:3.5 (shown in pickers and the draft)
 *   resources/art/{champions|coaches|sponsors}/<id>/token.png      the piece on the board, square, centred
 *   resources/art/champions/<id>/<idle|move|attack|hit>.webp       animated board sprite: square frames side by side, the lit
 *                                                                  body on top and a white glow mask below (tools/sprites/render.py)
 *   resources/art/{coaches|sponsors}/<id>/emblem.png                the round badge shown beside a coach or sponsor, square
 *   resources/art/terrain/<plain|mountain|forest|reactor_core|energy_well|comms_array>.png   a hex tile
 *   resources/art/drone.png (+ drone-glow.png)                      a drone on the board; the glow mask takes the owner's colour
 *   resources/art/structures/<tower|depot>.png (+ <kind>-glow.png)  a structure on its tile; the glow mask takes the owner's colour
 *   resources/art/traps/<mine|snare>.png                            a hidden trap, as its owner (or a Communications Array) sees it
 *   resources/art/wall.png                                          a wall seen from above, along its length (4:1); turned to each edge
 *   resources/art/cards/<card id>.png                               card illustration, 8:5
 *   resources/art/units/<unit id>/<idle|move|attack|hit>.webp     a Gauntlet unit's animated sprite, laid out as the champion sprites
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
const structures: Record<string, string> = {};
const traps: Record<string, string> = {};
const unitSprites: Record<string, string> = {};
let drone: string | undefined;
let droneGlowArt: string | undefined;
let wall: string | undefined;

for (const [path, url] of Object.entries(files)) {
    const rel = path.replace('/resources/art/', '').replace(/\.[a-z0-9]+$/, '');
    const seg = rel.split('/');
    if (['champions', 'coaches', 'sponsors'].includes(seg[0]) && seg.length === 3) parts[`${seg[1]}/${seg[2]}`] = url;
    else if (seg[0] === 'terrain' && seg.length === 2) terrain[seg[1]] = url;
    else if (seg[0] === 'cards' && seg.length === 2) cards[seg[1]] = url;
    else if (seg[0] === 'card-icons' && seg.length === 2) cardIcons[seg[1]] = url;
    else if (seg[0] === 'unit-icons' && seg.length === 2) unitIcons[seg[1]] = url;
    else if (seg[0] === 'structures' && seg.length === 2) structures[seg[1]] = url;
    else if (seg[0] === 'traps' && seg.length === 2) traps[seg[1]] = url;
    else if (seg[0] === 'units' && seg.length === 3) unitSprites[`${seg[1]}/${seg[2]}`] = url;
    else if (rel === 'drone') drone = url;
    else if (rel === 'drone-glow') droneGlowArt = url;
    else if (rel === 'wall') wall = url;
}

/** The bust of a champion, coach or sponsor, if there is one. */
export const portraitArt = (id: string): string | undefined => parts[`${id}/portrait`];
/** The small round badge of a coach or sponsor (also used for champions where only a badge is shown). */
export const emblemArt = (id: string): string | undefined => parts[`${id}/emblem`];
/** The piece used on the board for a champion (a still; the animated sprite wins when there is one). */
export const tokenArt = (id: string): string | undefined => parts[`${id}/token`];

/** Frames in each sprite sheet (tools/sprites/kit.py ACTIONS). */
export const SPRITE_FRAMES = { idle: 8, move: 8, attack: 8, hit: 4 } as const;
export type SpriteAction = keyof typeof SPRITE_FRAMES;
/** Where the feet sit in a sprite frame, as a fraction of its height. */
export const SPRITE_FEET = 0.861;
/** A Champion's animated board sprite (one sheet per action), when every sheet exists. */
const sheetsOf = (found: Record<string, string>, id: string): Record<SpriteAction, string> | undefined => {
    const sheets = Object.fromEntries((Object.keys(SPRITE_FRAMES) as SpriteAction[]).map((a) => [a, found[`${id}/${a}`]]));
    return Object.values(sheets).every(Boolean) ? (sheets as Record<SpriteAction, string>) : undefined;
};
export const spriteArt = (id: string): Record<SpriteAction, string> | undefined => sheetsOf(parts, id);
/** A Gauntlet unit's animated sprite (summoned drones, barricades and sprouts included), when every sheet exists. */
export const unitSpriteArt = (id: string): Record<SpriteAction, string> | undefined => sheetsOf(unitSprites, id);
export const terrainArt = (terrainName: string): string | undefined => terrain[terrainName];
export const droneArt = (): string | undefined => drone;
/** White where a drone glows, filled with its owner's colour on the board. */
export const droneGlow = (): string | undefined => droneGlowArt;
/** A Tower or Depot, and the mask of its glowing parts (filled with the owner's colour). */
export const structureArt = (kind: string): string | undefined => structures[kind];
export const structureGlow = (kind: string): string | undefined => structures[`${kind}-glow`];
/** A hidden mine or snare. */
export const trapArt = (kind: string): string | undefined => traps[kind];
/** A wall segment seen from above, lengthwise; the board turns it to lie along each walled edge. */
export const wallArt = (): string | undefined => wall;
/** A single-colour icon for a card (white on black, from game-icons.net): drawn tinted in the card's colour when there is no full illustration. */
export const cardIcon = (id: string): string | undefined => cardIcons[id];
/** A Gauntlet unit's single-colour icon (white on black, from game-icons.net), drawn in a side or trait colour. */
export const unitIcon = (id: string): string | undefined => unitIcons[id];
export const cardIllustration = (id: string): string | undefined => cards[id];

/** For the art checklist: everything that was found. */
export const artFound = () => ({
    parts: Object.keys(parts),
    terrain: Object.keys(terrain),
    cards: Object.keys(cards),
    structures: Object.keys(structures),
    traps: Object.keys(traps),
    unitSprites: [...new Set(Object.keys(unitSprites).map((k) => k.split('/')[0]))],
    drone: drone !== undefined,
    wall: wall !== undefined,
});
