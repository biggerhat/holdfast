/** What the dungeon sends (see `App\Game\Delve\Delve::snapshot`/`layout`/`privateFor`). */
export interface DelveEffect {
    type: string;
    amount?: number;
    radius?: number;
    ticks?: number;
    pct?: number;
    at?: string;
    to?: string;
}
export interface DelveAbility {
    name: string;
    mode: 'self' | 'enemy' | 'tile';
    range: number;
    text: string;
    effects: DelveEffect[];
}
export interface DelveLayout {
    game: 'delve';
    floor: number;
    tick_ms: number;
    tiles: string[];
    pillars: string[];
    rooms: string[];
    stairs_at: string;
    abilities: Record<string, DelveAbility>;
    max_actives: number;
    revive_ticks: number;
}
export interface DelveSlot {
    id: string;
    ready_at: number;
    cd: number;
}
export interface DelvePlayer {
    name: string;
    champion: string;
    /** the Champion's name as players know it (`warden` is the Juggernaut) */
    title: string;
    hex: string;
    hp: number;
    max: number;
    down: boolean;
    revive: number;
    away: boolean;
    kills: number;
    points: number;
    learned: string[];
    shield: number;
    focus: number | null;
    rooted: boolean;
    rally: boolean;
    slots: DelveSlot[];
}
export interface DelveMonster {
    u: string;
    name: string;
    hex: string;
    hp: number;
    max: number;
    boss: boolean;
    rooted: boolean;
    marked: boolean;
}
export type DelveEvent =
    | { e: 'hit'; seat: number; m: number; dmg: number; how: string }
    | { e: 'hurt'; seat: number; dmg: number; m: number | null }
    | { e: 'kill'; seat: number; m: number; name: string; boss: boolean }
    | { e: 'cast'; seat: number; ability: string; at: string }
    | { e: 'dash'; seat: number; from: string; to: string }
    | { e: 'down' | 'up'; seat: number }
    | { e: 'learn'; seat: number; node: string }
    | { e: 'wake' | 'cleared'; room: number }
    | { e: 'descend'; floor: number }
    | { e: 'wipe'; floor: number };
export interface DelveState {
    tick: number;
    floor: number;
    over: boolean;
    players: Record<string, DelvePlayer>;
    monsters: Record<string, DelveMonster>;
    doors: string[];
    stairs: boolean;
    events: DelveEvent[];
}
export interface DelveNode {
    id: string;
    tier: number;
    name: string;
    text: string;
    type: 'passive' | 'active' | 'upgrade';
    ability?: string;
}
export interface DelveBranch {
    id: string;
    name: string;
    text: string;
    nodes: DelveNode[];
}
export interface DelveExtra {
    tree: DelveBranch[];
    champion: string;
}
