/** What the live game server sends (see `App\Game\Live\LiveRoom::snapshot`/`layout`). */
export interface LiveLayout {
    radius: number;
    walls: string[];
    tick_ms: number;
    step_ticks: number;
    range: number;
    hp: number;
    attack_ticks: number;
    win_kills: number;
}

export interface LivePlayer {
    name: string;
    hex: string;
    hp: number;
    kills: number;
    deaths: number;
    down: boolean;
    moving: boolean;
    /** the tick its next attack is ready (count down from the room's clock) */
    ready_at: number;
    away: boolean;
}

export type LiveEvent =
    | { e: 'step'; seat: number; from: string; to: string }
    | { e: 'hit'; from: number; to: number; dmg: number; hp: number }
    | { e: 'down'; seat: number; by: number }
    | { e: 'up'; seat: number; hex: string }
    | { e: 'left'; seat: number }
    | { e: 'win'; seat: number };

export interface LiveState {
    tick: number;
    players: Record<string, LivePlayer>;
    winner: number | null;
    events: LiveEvent[];
}

export type LiveStatus = 'idle' | 'connecting' | 'live' | 'closed';
