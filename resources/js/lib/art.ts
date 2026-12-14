/**
 * Artwork lookup. Drop an image into resources/art by the naming rules in docs/ART.md and it is used; where there
 * is none, the components fall back to the drawn (SVG) look, so art can arrive one piece at a time.
 *
 *   resources/art/{champions|coaches|sponsors}/<id>/portrait.png   a bust, 3:3.5 (shown in pickers and the draft)
 *   resources/art/{champions|coaches|sponsors}/<id>/token.png      the piece on the board, square, centred
 *   resources/art/champions/<id>/<idle|move|hit>.webp              animated board sprite: square frames side by side, the lit
 *                                                                  body on top and a white glow mask below (tools/sprites/render.py),
 *   resources/art/champions/<id>/attack-<u|ur|r|dr|d>.webp, aim.json  with the attack turned five ways, as the units' below
 *   resources/art/{coaches|sponsors}/<id>/emblem.png                the round badge shown beside a coach or sponsor, square
 *   resources/art/terrain/<plain|mountain|forest|reactor_core|energy_well|comms_array>.png   a hex tile
 *   resources/art/drone.png (+ drone-glow.png)                      a drone on the board; the glow mask takes the owner's colour
 *   resources/art/structures/<tower|depot>.png (+ <kind>-glow.png)  a structure on its tile; the glow mask takes the owner's colour
 *   resources/art/traps/<mine|snare>.png                            a hidden trap, as its owner (or a Communications Array) sees it
 *   resources/art/wall.png                                          a wall seen from above, along its length (4:1); turned to each edge
 *   resources/art/cards/<card id>.png                               card illustration, 8:5
 *   resources/art/units/<unit id>/<idle|move|hit>.webp            a Gauntlet unit's animated sprite, laid out as the champion sprites,
 *   resources/art/units/<unit id>/attack-<u|ur|r|dr|d>.webp      with its attack turned five ways (up the screen to down),
 *   resources/art/units/<unit id>/<idle|move>-<u|ur|r|dr|d>.webp  and its idle and walk turned the same five ways (render.py --turn)
 *   resources/art/units/<unit id>/aim.json                         and where each of those fires from (render.py --aim; a beast's also
 *                                                                  says how much larger it is drawn, `scale`)
 *   resources/art/units/<unit id>/portrait.webp                    a unit's profile picture, 120:140 (tools/sprites/profile.py --units)
 *   resources/art/unit-icons/<unit id>.svg                          Gauntlet unit icon, white on black, square (game-icons.net, CC BY 3.0: see /credits)
 *   resources/art/trait-icons/<trait id>.svg                        Gauntlet trait icon, white, square (game-icons.net, CC BY 3.0: see /credits)
 *   resources/art/item-icons/<item id>.svg                          Gauntlet item icon, the same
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
const traitIcons: Record<string, string> = {};
const itemIcons: Record<string, string> = {};
const structures: Record<string, string> = {};
const traps: Record<string, string> = {};
const unitSprites: Record<string, string> = {};
const aimFiles = import.meta.glob('/resources/art/{units,champions}/*/aim.json', { eager: true, import: 'default' }) as Record<string, SpriteAim>;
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
    else if (seg[0] === 'trait-icons' && seg.length === 2) traitIcons[seg[1]] = url;
    else if (seg[0] === 'item-icons' && seg.length === 2) itemIcons[seg[1]] = url;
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
/** The directions an attack is drawn in, as screen angles (degrees, y down) for a figure facing right; the boards
 * mirror them for one facing left. */
export const AIMS = { u: -90, ur: -45, r: 0, dr: 45, d: 90 } as const;
export type AimKey = keyof typeof AIMS;
/** The loops that may also come turned five ways (render.py --turn), so a unit faces the way it walks and keeps facing it. */
export type TurnedAction = 'idle' | 'move';
export type SpriteSheet = Exclude<SpriteAction, 'attack'> | `attack-${AimKey}` | `${TurnedAction}-${AimKey}`;
interface SpriteAim {
    /** the attack frame its shot or spell first shows in (null: nothing leaves it, such as a swarm) */
    fire: number | null;
    /** where that frame fires from, per direction, as fractions of the frame from its top left */
    muzzle: Record<AimKey, [number, number]> | null;
    /** how much larger than a unit it is drawn (a boss's beast); 1 when not said */
    scale?: number;
}
/** An animated board sprite: idle, move and hit, and the attack turned five ways (render.py --board --aim). */
export interface AimedSprite extends SpriteAim {
    /** every sheet it has: the five attacks, idle, move and hit, and the turned loops when they were rendered */
    sheets: Partial<Record<SpriteSheet, string>> & Record<(typeof SHEETS)[number], string>;
    /** the loops it has in all five directions */
    turned: TurnedAction[];
}
export const sheetFrames = (sheet: SpriteSheet): number => SPRITE_FRAMES[sheet.split('-')[0] as SpriteAction];
/** The sheet nearest a screen direction (degrees, y down, for a figure facing right). */
export const nearestAim = (angle: number): AimKey =>
    (Object.keys(AIMS) as AimKey[]).reduce((best, k) => (Math.abs(AIMS[k] - angle) < Math.abs(AIMS[best] - angle) ? k : best));
const AIM_KEYS = Object.keys(AIMS) as AimKey[];
const SHEETS = ['idle', 'move', 'hit', ...AIM_KEYS.map((k) => `attack-${k}` as const)] as const;
const TURNABLE: TurnedAction[] = ['idle', 'move'];
function aimedSprites(found: Record<string, string>, folder: string): Record<string, AimedSprite> {
    const out: Record<string, AimedSprite> = {};
    for (const id of new Set(Object.keys(found).map((k) => k.split('/')[0]))) {
        const sheets = Object.fromEntries(SHEETS.map((k) => [k, found[`${id}/${k}`]]));
        const aim = aimFiles[`/resources/art/${folder}/${id}/aim.json`];
        if (!aim || !Object.values(sheets).every(Boolean)) continue;
        // a turned loop counts only when all five directions are there
        const turned = TURNABLE.filter((a) => AIM_KEYS.every((k) => found[`${id}/${a}-${k}`]));
        for (const a of turned) for (const k of AIM_KEYS) sheets[`${a}-${k}`] = found[`${id}/${a}-${k}`];
        out[id] = { sheets: sheets as AimedSprite['sheets'], turned, fire: aim.fire, muzzle: aim.muzzle, scale: aim.scale ?? 1 };
    }
    return out;
}
const championSprites = aimedSprites(parts, 'champions');
const unitSpriteCache = aimedSprites(unitSprites, 'units');
/** A Champion's animated board sprite, when every sheet exists. */
export const spriteArt = (id: string): AimedSprite | undefined => championSprites[id];
/** A Gauntlet unit's animated sprite (summoned drones, barricades and sprouts included), when every sheet exists. */
export const unitSpriteArt = (id: string): AimedSprite | undefined => unitSpriteCache[id];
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
/** A Gauntlet unit's (or beast's) rendered profile picture, 120:140, if there is one. */
export const unitPortrait = (id: string): string | undefined => unitSprites[`${id}/portrait`];
/** A Gauntlet trait's icon (white on transparent), if there is one. */
export const traitIcon = (id: string): string | undefined => traitIcons[id];
/** A Gauntlet item's icon (white on transparent), if there is one. */
export const itemIcon = (id: string): string | undefined => itemIcons[id];
export const cardIllustration = (id: string): string | undefined => cards[id];

/** For the art checklist: everything that was found. */
export const artFound = () => ({
    parts: Object.keys(parts),
    terrain: Object.keys(terrain),
    cards: Object.keys(cards),
    structures: Object.keys(structures),
    traps: Object.keys(traps),
    unitSprites: Object.keys(unitSpriteCache),
    drone: drone !== undefined,
    wall: wall !== undefined,
});
