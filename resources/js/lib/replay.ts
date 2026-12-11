/**
 * Replaying an auto-battler fight from its event log. A fight is the starting units plus a list of events, each stamped
 * with the tick it happened on (a tick is a tenth of a second). The state at any tick is rebuilt from the start, so
 * scrubbing backwards and forwards is the same cheap call.
 */
export interface SetupUnit {
    id: number;
    side: 'a' | 'b';
    unit: string;
    star: number;
    hex: string;
    max_hp: number;
    max_energy: number;
    energy: number;
}

export interface BattleEvent {
    t: number;
    type: 'move' | 'attack' | 'cast' | 'damage' | 'heal' | 'ward' | 'displace' | 'status' | 'energy' | 'death' | 'spawn' | 'end';
    id?: number;
    from?: number | string | null;
    to?: string;
    target?: number;
    amount?: number;
    absorbed?: number;
    hp?: number;
    ward?: number;
    energy?: number;
    ability?: string;
    kind?: string;
    ticks?: number;
    crit?: boolean;
    evade?: boolean;
    winner?: string;
    /** a unit called in mid-fight (type spawn) */
    side?: 'a' | 'b';
    unit?: string;
    star?: number;
    hex?: string;
    max_hp?: number;
}

export interface UnitState {
    id: number;
    side: 'a' | 'b';
    unit: string;
    star: number;
    hex: string;
    hp: number;
    maxHp: number;
    ward: number;
    energy: number;
    maxEnergy: number;
    alive: boolean;
    /** called in by an ultimate: shown, but not counted among the board's units */
    summoned?: boolean;
    /** timed effects on the unit at this tick: stun, slow, haste, taunt, immune, vamp, buff, wound, sunder, burn */
    statuses: string[];
}

/** Ticks per second at 1x speed. */
export const TICKS_PER_SECOND = 10;

export function lastTick(events: BattleEvent[]): number {
    return events.length ? events[events.length - 1].t : 0;
}

/** Every unit as it stands once all the events up to and including `tick` have happened. */
export function stateAt(setup: SetupUnit[], events: BattleEvent[], tick: number): Record<number, UnitState> {
    const units: Record<number, UnitState> = {};
    for (const u of setup) {
        units[u.id] = {
            id: u.id,
            side: u.side,
            unit: u.unit,
            star: u.star,
            hex: u.hex,
            hp: u.max_hp,
            maxHp: u.max_hp,
            ward: 0,
            energy: u.energy,
            maxEnergy: u.max_energy,
            alive: true,
            statuses: [],
        };
    }
    const until: Record<number, Record<string, number>> = {};
    for (const e of events) {
        if (e.t > tick) break;
        if (e.type === 'spawn' && e.id !== undefined) {
            units[e.id] = {
                id: e.id,
                side: e.side ?? 'a',
                unit: e.unit ?? '',
                star: e.star ?? 1,
                hex: e.hex ?? '',
                hp: e.max_hp ?? 1,
                maxHp: e.max_hp ?? 1,
                ward: 0,
                energy: 0,
                maxEnergy: 0,
                alive: true,
                summoned: true,
                statuses: [],
            };
            continue;
        }
        const u = e.id === undefined ? undefined : units[e.id];
        if (!u) continue;
        switch (e.type) {
            case 'move':
            case 'displace':
                u.hex = e.to as string;
                break;
            case 'damage':
                u.hp = e.hp as number;
                u.ward = e.ward ?? u.ward;
                break;
            case 'heal':
                u.hp = e.hp as number;
                break;
            case 'ward':
                u.ward = e.ward as number;
                break;
            case 'energy':
                u.energy = e.energy as number;
                break;
            case 'attack':
            case 'cast':
                u.energy = e.energy ?? u.energy;
                break;
            case 'status':
                (until[u.id] ??= {})[e.kind as string] = e.t + (e.ticks ?? 0);
                break;
            case 'death':
                u.alive = false;
                break;
        }
    }
    for (const [id, kinds] of Object.entries(until)) {
        units[Number(id)].statuses = Object.keys(kinds).filter((k) => kinds[k] > tick);
    }
    return units;
}

export interface Floater {
    key: string;
    id: number;
    text: string;
    kind: 'hurt' | 'heal' | 'ward';
    /** a critical hit: drawn bigger */
    crit?: boolean;
    /** 0 when it appears, 1 when it is gone */
    age: number;
}

export interface Strike {
    key: string;
    from: number;
    to: number;
    kind: 'attack' | 'cast';
    age: number;
}

const FLOATER_TICKS = 12;
const STRIKE_TICKS = 4;

/** What is flashing on screen at `tick`: recent hits and heals, attack lines and casts. `tick` may be fractional. */
export function effectsAt(events: BattleEvent[], tick: number): { floaters: Floater[]; strikes: Strike[] } {
    const floaters: Floater[] = [];
    const strikes: Strike[] = [];
    for (let i = 0; i < events.length; i++) {
        const e = events[i];
        if (e.t > tick) break;
        const age = tick - e.t;
        if (e.id === undefined) continue;
        if (age <= FLOATER_TICKS) {
            if (e.type === 'damage' && e.evade) {
                floaters.push({ key: `f${i}`, id: e.id, text: 'miss', kind: 'ward', age: age / FLOATER_TICKS });
            } else if (e.type === 'damage' && ((e.amount ?? 0) > 0 || (e.absorbed ?? 0) > 0)) {
                const hurt = (e.amount ?? 0) > 0;
                floaters.push({
                    key: `f${i}`,
                    id: e.id,
                    text: hurt ? `-${e.amount}${e.crit ? '!' : ''}` : `${e.absorbed}`,
                    kind: hurt ? 'hurt' : 'ward',
                    crit: e.crit === true,
                    age: age / FLOATER_TICKS,
                });
            } else if (e.type === 'heal' && (e.amount ?? 0) > 0) {
                floaters.push({ key: `f${i}`, id: e.id, text: `+${e.amount}`, kind: 'heal', age: age / FLOATER_TICKS });
            }
        }
        if (age <= STRIKE_TICKS && (e.type === 'attack' || e.type === 'cast') && e.target !== undefined) {
            strikes.push({ key: `s${i}`, from: e.id, to: e.target, kind: e.type, age: age / STRIKE_TICKS });
        }
    }
    return { floaters, strikes };
}
