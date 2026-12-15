import type { BattleEvent, SetupUnit } from '@/lib/replay';

export type Difficulty = 'easy' | 'normal' | 'hard';

export interface UnitStat {
    fights: number;
    damage: number;
    taken: number;
    healing: number;
    shielding: number;
    kills: number;
    casts: number;
    deaths: number;
}

export type ItemSlot = 'weapon' | 'armor' | 'accessory';
export interface ItemInfo {
    id: string;
    name: string;
    slot: ItemSlot;
    text: string;
}
export interface Held {
    unit: string;
    star: number;
    /** what it wears, by slot */
    items?: Partial<Record<ItemSlot, string>>;
}
export type Spot = { zone: 'bench'; ref: number } | { zone: 'board'; ref: string };
export interface UnitInfo {
    id: string;
    /** a boss's beast: never in a shop, only ever fought */
    beast?: boolean;
    name: string;
    tier: number;
    theme: string;
    traits: string[];
    stats: {
        hp: number;
        attack: number;
        range: number;
        attack_interval: number;
        move_interval: number;
        armor?: number;
        crit_pct?: number;
        crit_dmg_pct?: number;
    };
    /** a basic attack that is not the plain hit */
    attack: { kind: string; text: string } | null;
    energy: { max: number; start: number; per_attack: number; per_hit?: number; per_second?: number } | null;
    role: string | null;
    passive: { name: string; text: string } | null;
    /** the rules each extra star adds, by star (2 and 3) */
    star_perks: Record<string, Record<string, number>>;
    /** a line of story (docs/LORE.md), shown on the whole card */
    flavor?: string | null;
    ability: { name: string; text: string } | null;
}
export interface Standing {
    id: number;
    name: string;
    you: boolean;
    hp: number;
    /** the round they went out in, or null while still in */
    out: number | null;
    wins: number;
    losses: number;
    kind: 'you' | 'ghost' | 'bot' | 'human';
    /** at a table, what a person is up to (null for a made-up player) */
    doing?: 'shopping' | 'ready' | 'watching' | 'out' | null;
}
/** what is only true of a table: the page's `table` prop */
export interface TableInfo {
    round: number;
    over: boolean;
    you: number;
    ready: boolean;
    /** once the table is over: 'new' opens the next table, 'join' goes to the one a friend opened */
    rematch: 'new' | 'join' | null;
    shopSeconds: number;
    people: { id: number; name: string; doing: Standing['doing']; you: boolean }[];
    /** the people the others are waiting for */
    waitingOn: string[];
}
export interface RoundResult {
    a: string;
    b: string;
    winner: 'a' | 'b' | 'draw';
    damage: number;
}
export interface Relic {
    id: string;
    name: string;
    text: string;
    augment?: boolean;
    /** a line of story (docs/LORE.md) */
    flavor?: string | null;
}
export interface RunState {
    status: 'shop' | 'won' | 'lost';
    round: number;
    maxRounds: number;
    hp: number;
    maxHp: number;
    gold: number;
    level: number;
    xp: number;
    xpToNext: number | null;
    streak: number;
    shop: (string | null)[];
    costs: (number | null)[];
    scouted: { unit: string; star: number; role: string | null }[] | null;
    picks: { commander: string; coach: string; sponsor: string } | null;
    commanderPercent: number;
    commanderRank: number;
    bench: (Held | null)[];
    board: Record<string, Held>;
    boardSize: number;
    /** units that may stand on the board while shopping (a fight needs boardSize or fewer) */
    boardRoom: number;
    walls: string[];
    opponent: string | null;
    /** 'fighting' from the moment a fight is played until the screen has shown it and collected it */
    /** 'waiting' is only at a table: you are ready and the others are not */
    phase: 'shop' | 'fighting' | 'waiting';
    /** a table of eight players (runs saved before that have none) */
    lobby: boolean;
    standings: Standing[];
    recent: RoundResult[];
    placement: number | null;
    playersLeft: number | null;
    /** the table's strength, or null for a run from before there was a choice */
    difficulty: Difficulty | null;
    /** the day (Y-m-d, UTC) of the daily run this is, or null */
    daily: string | null;
    /** each rival's board as it fought last round, by rival id (shown on the far side) */
    scout: Record<number, Scouted>;
    /** this round's opponent is a boss: a fixed strong board that pays a relic */
    boss: { id: string; name: string; text: string; flavor?: string | null } | null;
    bossEvery: number;
    relics: Relic[];
    /** the camp's visitor, waiting for an answer before the shop opens (some answers cannot be taken: `problem` says why) */
    event: {
        id: string;
        name: string;
        text: string;
        flavor?: string | null;
        choices: { label: string; text: string; problem: string | null }[];
    } | null;
    /** items kept unworn, and the ones on sale this round (null where one was bought) */
    stash: string[];
    /** what dropped when the last fight was collected: a boss's items, a knockout's */
    loot: { from: string; items: string[]; sold: string[] }[];
    itemInfo: Record<string, ItemInfo>;
    itemRules: { bossDrops: number; knockoutDrops: number; sell: number; stash: number };
    /** the relics on offer after a boss, until one is taken */
    offer: Relic[] | null;
    /** the offer is a choice of augments (not a boss's relics) */
    offerAugment: boolean;
    /** the run's rule for the whole table */
    modifier: { id: string; name: string; text: string; flavor?: string | null } | null;
    /** the shop is kept for the next round */
    shopLocked: boolean;
    skipGold: number;
    /** the waiting opponent against your board: a rough read by unit tiers */
    matchup: string | null;
    /** what each kind of unit did, in the whole run and in the last fight (summons credit their caster) */
    unitStats: { run: Record<string, UnitStat>; last: Record<string, UnitStat> };
    history: { round: number; winner: 'a' | 'b' | 'draw'; damage: number }[];
    traits: { id: string; count: number; reached: number; next: number | null; bench: number }[];
    rules: {
        freeRerolls: number;
        rerollCost: number;
        xpCost: number;
        xpBought: number;
        /** percent chance of tiers 1 to 5 in a shop slot, at this level and the next (null at the top) */
        odds: number[];
        nextOdds: number[] | null;
        interest: number;
        maxInterest: number;
        income: number;
        winBonus: number;
        benchSize: number;
    };
}
export interface Scouted {
    round: number;
    units: { unit: string; star: number; hex: string; items: Record<string, string> | [] }[];
    walls: string[];
    traits: { id: string; count: number; reached: number }[];
}
export interface PickInfo {
    id: string;
    name: string;
    text: string;
}
export interface Fight {
    round: number;
    opponent: string;
    winner: 'a' | 'b' | 'draw';
    damage?: number;
    hp?: number;
    /** gold the round paid after a real fight */
    income?: number | null;
    walls: string[];
    setup: SetupUnit[];
    events: BattleEvent[];
}

export interface TraitInfo {
    id: string;
    name: string;
    kind: string;
    tiers: { count: number; buffs: Record<string, number> }[];
}
