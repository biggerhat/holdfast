export type StructureKind = 'tower' | 'barricade' | 'depot' | 'mine';

export interface SiegeLevel {
    cost: number;
    damage?: number;
    range?: number;
    every?: number;
    income?: number;
}

export interface SiegeChampion {
    id: string;
    name: string;
    damage: number;
    range: number;
    every: number;
    perk: string | null;
    text: string;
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
}

export interface SiegeState {
    uuid: string;
    finished: boolean;
    won: boolean;
    wave: number;
    waves: number;
    held: number;
    lives: number;
    max_lives: number;
    gold: number;
    kills: number;
    champion: SiegeChampion;
    champion_hex: string | null;
    structures: { hex: string; kind: StructureKind; level: number; refund: number }[];
    /** the barricades, each on the edge between two tiles (`a|b`, the smaller key first) */
    barricades: { edge: string; refund: number }[];
    max_barricades: number;
    board: {
        tiles: { hex: string; terrain: string; buildable: boolean }[];
        walls: string[];
        spawns: string[];
        core: string;
    };
    catalogue: Record<StructureKind, { name: string; text: string; levels: SiegeLevel[] }>;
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
            kind: 'walk' | 'fly' | 'break';
            perk: 'heal' | 'rally' | null;
            hp: number;
            armor: number;
            /** tiles a second */
            speed: number;
            /** lives lost for each one that gets through */
            leak: number;
        }[];
        total_hp: number;
        at_stake: number;
        count: number;
        /** a look one wave further on */
        after: { wave: number; lanes: number[]; boss: string | null; count: number } | null;
        paths: string[][];
    } | null;
    last: SiegeWave | null;
    tick_ms: number;
}
