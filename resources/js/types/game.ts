export interface SeatInfo {
    number: number;
    name: string;
    champion: string;
    coach: string;
    sponsor: string;
    champion_name?: string;
    coach_name?: string;
    sponsor_name?: string;
    is_host: boolean;
    /** In a team game: 1 is Team A, 0 is Team B. */
    team?: number | null;
    is_bot: boolean;
    /** In the lobby: has said they are ready for the host to start (bots always are). */
    ready?: boolean;
    bot_style: 'expand' | 'rush' | 'hold' | null;
    bot_level: 'easy' | 'normal' | 'hard' | null;
}

export interface Cell {
    key: string;
    q: number;
    r: number;
    owner: number | null;
    claimable: boolean;
    terrain: 'plain' | 'mountain' | 'forest' | 'reactor_core' | 'energy_well' | 'comms_array';
}

export interface PlayerInfo {
    seat: number;
    energy: number;
    health: number;
    max_health: number;
    speed: number;
    range: number;
    flies?: boolean;
    hex: string | null;
    drones?: string[];
    eliminated: boolean;
    defeated: boolean;
    tiles: number;
    hand_count: number | null;
    rooted?: boolean;
    silenced?: boolean;
    ward?: number;
    cloaked?: boolean;
    veiled?: boolean;
    renown?: number;
    bounty?: number;
    energy_cap?: number;
    /** Energy gained at the start of each of its turns */
    energy_income?: number;
    incoming?: number;
    forecast?: string | null;
    max_hand: number;
    draw_count: number;
    discard: string[];
    equipment: EquipmentItem[];
    signature: { action: string | null; reaction: string | null; passive: { name: string; text: string } | null };
}

export interface EquipmentItem {
    instance: number;
    card: string;
    charge: number;
    cashed?: boolean;
}

export interface CardDef {
    /** a line of story; only the reference pages send it */
    flavor?: string | null;
    /** ignores walls when aimed */
    pierce?: boolean;
    ends_turn?: boolean;
    id: string;
    name: string;
    type: 'action' | 'reaction' | 'item';
    subtype: string | null;
    cost: number;
    contest: string;
    target: 'none' | 'self' | 'enemy' | 'tile';
    range: number | null;
    text: string;
    trigger: string | null;
    answers: string[] | null;
    struggle: { attacker_wins: Prize[]; defender_wins: Prize[] } | null;
    equipment: { passive: { stat: string; amount: number }[]; cash_in: { cost: number; consume: boolean } | null } | null;
    effect_types: string[];
    pitch: number;
    /** pitched into a Power Struggle bid you win: what you get */
    struggle_win?: { type: 'draw' | 'gain_energy' | 'heal'; amount: number } | null;
}

export interface Prize {
    type: 'extra_damage' | 'reduce_damage' | 'cancel' | 'draw' | 'gain_energy';
    amount?: number;
}

export interface StruggleState {
    attacker: number;
    defender: number;
    attacker_bid: number;
    defender_bid: number;
    turn: number;
    standing: number;
    /** value of the cards each side has already pitched into its bid, and how many */
    attacker_credit: number;
    defender_credit: number;
    attacker_cards: number;
    defender_cards: number;
}

export interface CardOptions {
    playable: boolean;
    reason: string | null;
    players: number[];
    hexes: string[];
    drones?: string[];
}

export interface HandCard {
    instance: number;
    card: string;
    options: CardOptions;
}

export interface SignatureCard extends HandCard {
    used: boolean;
}

export type Phase = 'respawn' | 'play';

export interface MatchState {
    cells: Cell[];
    /** walls on tile edges, as 'a|b' hex keys */
    walls: string[];
    /** Towers and Depots standing on tiles still held by their builders. */
    structures?: Record<string, { owner: number; kind: 'tower' | 'depot' }>;
    built?: boolean;
    structure_costs?: Record<'tower' | 'depot' | 'barricade', number>;
    max_structures?: number;
    players: PlayerInfo[];
    turn: {
        active: number;
        round: number;
        phase: Phase;
        remaining_move: number;
        tiles_to_win: number;
        energy_cap: number;
        round_limit: number;
        overload_from: number;
    };
    /** An open response window: a card was played and `responder` may answer it. */
    pending: {
        stage: 'respond' | 'struggle';
        source: number;
        /** whose move it is: a responder, or whoever is to bid */
        responder: number;
        card: string;
        target_player: number | null;
        target_hex: string | null;
        struggle: StruggleState | null;
        can_contest: boolean;
        seconds_left: number;
    } | null;
    mine: {
        hand: HandCard[];
        signature: SignatureCard[];
        reachable: string[];
        respawn: string[];
        respawn_cost: number;
        peek: string[];
        /** Enemy hands shown to you by Reveal, by seat, until your next turn. */
        seen_hands: Record<string, string[]>;
        pitches_left: number;
        /** the most I could bid: Energy plus what cards I may still pitch into it */
        bid_ceiling: number;
        struggle_cards: number;
        /** the tiles I hold: the board needs them to pick a tile to build on (or to give up on respawn) */
        owned: string[];
        traps: Record<string, 'snare' | 'mine'>;
        spotted: Record<string, 'snare' | 'mine'>;
    } | null;
}

export interface LogEntry {
    id?: number;
    type: string;
    data: Record<string, any>;
}

export interface GameView {
    uuid: string;
    status: 'lobby' | 'drafting' | 'deploying' | 'active' | 'finished';
    version: number;
    max_players: number;
    map: string;
    map_label: string;
    mode: 'standard' | 'draft';
    practice?: boolean;
    /** A Holdfast puzzle: one turn from a set position, and a goal to reach before it ends. */
    puzzle?: {
        id: string;
        title: string;
        text: string;
        hint: string;
        goal: string;
        difficulty: number;
        /** null while it is being played */
        solved: boolean | null;
        next: string | null;
    } | null;
    deploy_choice?: boolean;
    team_mode?: boolean;
    /** A guest's finished game: it can be added to a signed-in player's history. */
    claimable?: boolean;
    /** Slow-paced game: hours per decision (0 = live), seconds left on the clock, and the seat it is waiting on. */
    turn_hours?: number;
    turn_seconds_left?: number | null;
    waiting_on?: number | null;
    /** Choosing starting tiles: the picks are public and made one at a time; `legal` is filled only for the seat whose turn it is. */
    deploy: {
        order: number[];
        picker: number | null;
        picks: Record<string, string>;
        cells: Cell[];
        walls: string[];
        legal: string[];
        min_distance: number;
    } | null;
    /** The draft in progress: who picks when, and everything picked so far (public). */
    draft: {
        order: number[];
        step: number;
        total: number;
        stage: 'champion' | 'coach' | 'sponsor' | null;
        picker: number | null;
        picks: Record<'champion' | 'coach' | 'sponsor', Record<string, string>>;
        available: string[];
    } | null;
    winner_seat: number | null;
    /** a bot is up: the browsers nudge it along every bot_delay_ms */
    bot_turn: boolean;
    bot_delay_ms: number;
    you: number | null;
    seats: SeatInfo[];
    match: MatchState | null;
    log?: LogEntry[];
}

export interface ComponentSummary {
    id: string;
    name: string;
    archetype: string | null;
    stats: { health: number; speed: number; range: number } | null;
    blurb?: string | null;
}

/** Everything about every pack, sent while a draft is on so players can read the decks they are choosing between. */
export interface PreviewPack {
    id: string;
    name: string;
    archetype: string | null;
    blurb?: string;
    lore?: string;
    quote?: string;
    tips?: string[];
    stats?: { health: number; speed: number; range: number };
    signature?: { action: string | null; reaction: string | null; passive?: { name: string; text: string } | null };
    cards: { id: string; count: number }[];
}
export interface Preview {
    champions: PreviewPack[];
    coaches: PreviewPack[];
    sponsors: PreviewPack[];
}

export interface Catalogue {
    champions: ComponentSummary[];
    coaches: ComponentSummary[];
    sponsors: ComponentSummary[];
}

/** Seat colours: seat 1 is index 0. */
export const SEAT_COLOURS = ['#22d3ee', '#ff4d7a', '#a3e635', '#fbbf24', '#a78bfa', '#fb923c'];
export const seatColour = (seat: number | null): string => (seat === null ? '#475569' : SEAT_COLOURS[(seat - 1) % SEAT_COLOURS.length]);
