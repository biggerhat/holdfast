export interface SkirmishAbility {
    kind: string;
    name: string;
    target: 'self' | 'enemy' | 'ally' | 'tile';
    range: number;
    amount: number;
    cooldown: number;
    text: string;
}

export interface SkirmishChampion {
    id: string;
    name: string;
    hp: number;
    speed: number;
    range: number;
    attack: number;
    ability: SkirmishAbility;
    passive: string | null;
}

/** What the board needs to draw a piece (a Skirmish Champion, or an Expedition Champion, recruit or enemy). */
export interface BoardPiece {
    i: number;
    seat: number;
    id: string;
    name: string;
    kind?: 'champion' | 'unit';
    hp: number;
    max: number;
    hex: string | null;
    rooted: boolean;
    used_last: boolean;
}

export interface PieceOptions {
    cannot: string | null;
    reach: string[];
    attack: string[];
    ability: string[] | null;
}

export interface SkirmishBoardLayout {
    tiles: { hex: string; terrain: string }[];
    walls: string[];
    core: string;
}

export interface SkirmishPiece extends Omit<SkirmishChampion, 'hp'> {
    i: number;
    seat: number;
    hp: number;
    max: number;
    hex: string | null;
    cd: number;
    rooted: boolean;
    used_last: boolean;
    /** only for your own Champions, on your turn */
    options: { cannot: string | null; reach: string[]; attack: string[]; ability: string[] | null } | null;
}

export interface SkirmishLog {
    /** counts every note made, so the new ones can be told from the ones seen */
    n?: number;
    round: number;
    seat: number;
    kind: 'move' | 'hit' | 'fall' | 'ability' | 'heal' | 'pass' | 'quit';
    piece?: number;
    victim?: number;
    amount?: number;
    how?: string;
    from?: string;
    to?: string;
    /** the tiles a walk crossed, after the one it started on */
    path?: string[];
    name?: string;
    /** who did the healing, when someone did */
    by?: number;
}

export interface SkirmishState {
    uuid: string;
    status: 'lobby' | 'active' | 'finished';
    version: number;
    you: number | null;
    names: Record<number, string | null>;
    bot: boolean;
    invite: string | null;
    round_limit: number;
    overload_from: number;
    overload_radius: number;
    core_heal: number;
    board: SkirmishBoardLayout;
    match: {
        round: number;
        active: number;
        finished: boolean;
        winner: number | null;
        activation: { piece: number; moved: boolean } | null;
        pieces: SkirmishPiece[];
        log: SkirmishLog[];
    } | null;
}
