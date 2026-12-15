export interface SiegeBoon {
    id: string;
    name: string;
    text: string;
}

export type StructureKind = 'tower' | 'post' | 'frost' | 'mortar' | 'arc' | 'barricade' | 'depot' | 'mine';

export interface SiegeLevel {
    cost: number;
    damage?: number;
    range?: number;
    every?: number;
    income?: number;
    /** what its hits do besides damage (`slow`, `blast`, `chain`) */
    perk?: string;
    /** a Champion's Post: the share of the Champion's damage it deals */
    pct?: number;
}

export interface SiegeChampion {
    id: string;
    name: string;
    damage: number;
    range: number;
    every: number;
    perk: string | null;
    text: string;
    /** what it can do once in a while, armed before a wave and going off when enough enemies are close */
    ability: { name: string; kind: string; radius: number; min: number; cooldown: number; text: string };
}

export interface SiegeEnemy {
    id: number;
    unit: string;
    name: string;
    tier: number;
    boss: boolean;
    hp: number;
    /** [tick, hex] for the corner it came in at and every tile it walked onto */
    steps: [number, string][];
    end: [number, 'killed' | 'leaked'] | null;
    /** how it meets barricades: 'fly' goes over them, 'break' hammers them down, 'walk' goes round */
    kind?: 'walk' | 'fly' | 'break';
    perk?: 'heal' | 'rally' | null;
}

export interface SiegeWave {
    wave: number;
    kills: number;
    leaked: number;
    lives_lost: number;
    bounty: number;
    earned: number;
    income: number;
    life_back: number;
    ticks: number;
    lanes: number[];
    /** [tick, name, radius, the Champion's tile] for every ability that went off */
    abilities?: [number, string, number, string][];
    before: { lives: number; gold: number };
    enemies: SiegeEnemy[];
    /** [tick, from hex, enemy id, its health after] */
    shots: [number, string, number, number][];
    /** [tick, hex, enemy id] */
    mines: [number, string, number][];
    /** [tick, barricade edge, the enemy that broke it] */
    broken?: [number, string, number][];
    /** [tick, enemy id, its health after being mended] */
    heals?: [number, number, number][];
    /** the barricades that were lost in this wave */
    wrecked?: string[];
    /** [tick, name, radius] when the Champion's ability went off */
    ability?: [number, string, number, string?] | null;
}

export interface SiegeState {
    uuid: string;
    finished: boolean;
    won: boolean;
    wave: number;
    waves: number;
    /** no last wave: it goes on until the core falls */
    endless: boolean;
    /** the boons taken, and the three on offer now (which hold the next wave back) */
    boons: SiegeBoon[];
    offer: SiegeBoon[] | null;
    skip_gold: number;
    held: number;
    lives: number;
    max_lives: number;
    gold: number;
    kills: number;
    champion: SiegeChampion;
    /** the only kinds that may be built (a weekly twist), or null for all */
    allowed: string[] | null;
    /** the weekly siege's twist, if this is one */
    twist: { week: string; name: string; text: string } | null;
    daily: string | null;
    /** a co-op siege: who is here, who is ready, which seat you are, and the invite link while the second seat is free */
    coop: { present: number; ready: number[]; you: number; invite: string | null } | null;
    version: number;
    champion_hex: string | null;
    champion_target: string;
    /** the other defender's Champion, in a co-op siege */
    partner: { id: string; name: string; hex: string | null; gold: number; target: string } | null;
    /** what a shooter can be set to aim at first, in the order to list them */
    targeting: string[];
    armed: boolean;
    /** waves the ability still rests; 0 when ready */
    ability_cd: number;
    structures: { hex: string; kind: StructureKind; level: number; refund: number; target: string; owner: number }[];
    /** the barricades, each on the edge between two tiles (`a|b`, the smaller key first) */
    barricades: { edge: string; refund: number }[];
    max_barricades: number;
    board: {
        tiles: { hex: string; terrain: string; buildable: boolean }[];
        walls: string[];
        spawns: string[];
        core: string;
    };
    catalogue: Record<StructureKind, { name: string; text: string; levels: SiegeLevel[]; max?: number | null }>;
    next: {
        wave: number;
        lanes: number[];
        boss: string | null;
        groups: {
            unit: string;
            name: string;
            tier: number;
            boss: boolean;
            count: number;
            kind: 'walk' | 'fly' | 'break' | 'leap';
            perk: 'heal' | 'rally' | null;
            hp: number;
            armor: number;
            /** tiles a second */
            speed: number;
            /** lives lost for each one that gets through */
            leak: number;
        }[];
        /** the wave's twist (a faster, armoured, bigger or richer one), if it has one */
        mutator: { id: string; name: string; text: string } | null;
        total_hp: number;
        at_stake: number;
        count: number;
        /** a look one wave further on */
        after: { wave: number; lanes: number[]; boss: string | null; mutator: string | null; count: number } | null;
        paths: string[][];
    } | null;
    last: SiegeWave | null;
    tick_ms: number;
}

export interface SiegeResult {
    uuid: string;
    who: string;
    champion: string;
    won: boolean;
    held: number;
    waves: number;
    endless: boolean;
    daily: string | null;
    kills: number;
    credit: { name: string; damage: number; pct: number }[];
    history: { wave: number; kills: number; leaked: number; lives_lost: number; mutator: string | null }[];
    leaked: { name: string; unit: string; count: number; kind: string }[];
    boons: string[];
    advice: string[];
}
