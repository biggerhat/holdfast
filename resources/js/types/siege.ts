export interface SiegeBoon {
    id: string;
    name: string;
    text: string;
    /** the seats that voted for it (only on an offer) */
    votes?: number[];
}

export type StructureKind = 'tower' | 'post' | 'frost' | 'mortar' | 'arc' | 'barricade' | 'depot' | 'mine' | 'oil' | 'moat';

export interface SiegeLevel {
    cost: number;
    /** how much Health it has, to be broken down or worn */
    hp?: number;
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
    kind?: SiegeKindOfEnemy;
    perk?: 'heal' | 'rally' | null;
    /** it lost patience with a long way round: it breaks walls sooner and hits harder */
    frustrated?: boolean;
}

export type SiegeKindOfEnemy = 'walk' | 'fly' | 'break' | 'leap' | 'ladder' | 'tunnel' | 'artillery';

export interface SiegeWave {
    wave: number;
    kills: number;
    leaked: number;
    lives_lost: number;
    bounty: number;
    earned: number;
    income: number;
    life_back: number;
    /** the structures a plant held back (the table is not told who), and who was voted out this wave */
    jammed?: string[];
    expelled?: { seat: number; role: string } | null;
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
    /** [tick, enemy id, wall or tower (tile or edge), its Health after the blow] for every blow struck on a structure */
    smashes?: [number, number, string, number][];
    /** [tick, key, 'tile' | 'edge', enemy id] the first blow on each wall or tower: where they broke in */
    breaches?: [number, string, 'tile' | 'edge', number][];
    /** [tick, key, kind, level] what fell, and its full Health by key in `max` */
    fallen?: [number, string, string, number][];
    max?: Record<string, number>;
    /** [tick, edge, enemy id] a Siege Tower docked: the wall can be crossed for a few seconds */
    bridges?: [number, string, number][];
    /** [tick, enemy id, target tile] a Catapult's shells */
    shells?: [number, number, string][];
    /** where the Tunnelers came up */
    emerge?: string | null;
    /** [tick, name, radius] when the Champion's ability went off */
    ability?: [number, string, number, string?] | null;
}

export interface SiegePartner {
    seat: number;
    /** the player's name */
    player: string;
    /** the Champion's id and name */
    id: string;
    name: string;
    hex: string | null;
    gold: number | null; // null in a Lapse: nobody sees another purse
    target: string;
    ready: boolean;
    /** voted out or left, and the role that gave away (everyone is told when the siege is over) */
    out: boolean;
    role: string | null;
}

/** What a Lapse tells one seat: nobody else's role is in it */
export interface SiegeLapse {
    you: 'defender' | 'plant' | null;
    /** the plants' seats, told to a plant only */
    plants: number[] | null;
    out: Record<string, string>;
    /** the next wave is one the table votes before (every third): vote, or abstain */
    vote_wave: boolean;
    vote_every: number;
    /** you have named someone or abstained */
    voted: boolean;
    abstained: number[];
    /** voted out: no Champion and no say on the wave, but you still build and vote on boons */
    ghost: boolean;
    /** seat -> the seat they would expel, this wave */
    ballots: Record<string, number>;
    /** a plant that has not sabotaged this wave */
    sabotage: boolean;
    jammed: string[];
    skimmed: number;
    skim_gold: number;
    expel_bonus: number;
    out_of_it: boolean;
}

export interface SiegeState {
    uuid: string;
    finished: boolean;
    won: boolean;
    wave: number;
    /** the radius of the map the siege is on (the page's copy of the map follows it) */
    map_radius: number;
    waves: number;
    /** no last wave: it goes on until the core falls */
    endless: boolean;
    /** the boons taken, and the three on offer now (which hold the next wave back) */
    boons: SiegeBoon[];
    offer: SiegeBoon[] | null;
    /** the seats that voted to take the gold instead, your own vote ('' is the gold, null none yet) and how many may vote */
    skip_votes: number[];
    my_boon_vote: string | null;
    boon_voters: number;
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
    /** a co-op siege: who is here, who is ready, which seat you are, the invite link while a seat is free, and the board's size for the defenders so far */
    coop: {
        present: number;
        max: number;
        min: number;
        open: boolean;
        ready: number[];
        you: number;
        host: boolean;
        invite: string | null;
        radius: number;
    } | null;
    version: number;
    champion_hex: string | null;
    champion_target: string;
    lapse: SiegeLapse | null;
    /** the table's log, newest first: what everyone is told */
    log: { wave: number; text: string }[];
    /** the other defenders' Champions, in a co-op siege */
    partners: SiegePartner[];
    /** what a shooter can be set to aim at first, in the order to list them */
    targeting: string[];
    armed: boolean;
    /** waves the ability still rests; 0 when ready */
    ability_cd: number;
    structures: {
        hex: string;
        kind: StructureKind;
        level: number;
        refund: number;
        target: string;
        owner: number;
        hp: number;
        max_hp: number;
        repair: number;
    }[];
    /** tiles and edges that were destroyed and are rubble for a while: nothing can be built there */
    rubble: { key: string; waves: number }[];
    /** where enemies have fallen (they steer clear of those tiles) */
    deaths: Record<string, number>;
    /** the gold it takes to mend everything that is worn */
    repair_all: number;
    /** the barricades, each on the edge between two tiles (`a|b`, the smaller key first) */
    barricades: {
        edge: string;
        /** the seat that built it (null for one from before they had owners) */
        owner: number | null;
        refund: number;
        level: number;
        max_level: number;
        hp: number;
        max_hp: number;
        repair: number;
        upgrade: number | null;
    }[];
    max_barricades: number;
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
            kind: SiegeKindOfEnemy;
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
        /** how each kind of walker will come at it: the route, the first wall or tower it would break (the breach), what the way costs */
        routes: { lane: number; kind: SiegeKindOfEnemy; path: string[]; breach: { key: string; type: 'tile' | 'edge' } | null; cost: number }[];
        /** how far each tile is from the core for each kind of walker, as they count it */
        flow: Record<string, Record<string, number>>;
        /** what to know before the wave: a Tunneler's surfacing tile, Siege Towers, Catapults */
        special: { kind: 'tunnel' | 'ladder' | 'artillery'; count: number; tile: string | null; seconds: number | null }[];
    } | null;
    /** the wave of the last replay (the replay itself is the page's `last` prop) */
    last_wave: number | null;
    tick_ms: number;
}

export interface SiegeResult {
    uuid: string;
    lapse: { side: 'defenders' | 'plants' | null; roles: { player: string; champion: string; role: string; out: boolean }[] } | null;
    /** the damage split by defender, and by kind of shooter within each */
    by_player: { seat: number; player: string; champion: string; damage: number; pct: number; kinds: { name: string; damage: number }[] }[];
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

/** The map as the page draws it: it never changes during a siege, so it comes once with the page, not with each update. */
export interface SiegeBoardData {
    tiles: { hex: string; terrain: string; buildable: boolean }[];
    walls: string[];
    spawns: string[];
    core: string;
    radius: number;
}

/** What each structure kind is and costs, also sent once. */
export type SiegeCatalogue = Record<StructureKind, { name: string; text: string; levels: SiegeLevel[]; max?: number | null }>;
