import type { CommandPiece } from '@/composables/useSkirmishControls';
import type { SkirmishAbility, SkirmishBoardLayout, SkirmishLog } from '@/types/skirmish';

export type NodeKind = 'fight' | 'elite' | 'rest' | 'shop' | 'event' | 'boss';

export interface ExpeditionMember {
    id: string;
    kind: 'champion' | 'unit';
    tier: number | null;
    name: string;
    hp: number;
    max: number;
    speed: number;
    range: number;
    attack: number;
    ability: SkirmishAbility | null;
}

export interface ExpeditionRelic {
    id: string;
    name: string;
    text: string;
}

export interface ExpeditionOffer {
    type: 'recruit' | 'relic' | 'heal';
    price: number | null;
    unit?: { id: string; name: string; tier: number; hp: number; speed: number; range: number; attack: number };
    full?: boolean;
    relic?: ExpeditionRelic;
    pct?: number;
}

export interface ExpeditionFight {
    kind: 'fight' | 'elite' | 'boss';
    round: number;
    round_limit: number | null;
    active: number;
    finished: boolean;
    winner: number | null;
    activation: { piece: number; moved: boolean } | null;
    board: SkirmishBoardLayout;
    pieces: (CommandPiece & { speed: number; range: number; attack: number })[];
    log: SkirmishLog[];
}

export interface ExpeditionState {
    uuid: string;
    version: number;
    mine: boolean;
    name: string | null;
    champion: { id: string; name: string };
    phase: 'map' | 'fight' | 'reward' | 'rest' | 'shop' | 'event' | 'over';
    won: boolean | null;
    floor: number;
    floors: number;
    gold: number;
    party_max: number;
    party: ExpeditionMember[];
    relics: ExpeditionRelic[];
    map: {
        nodes: { id: number; row: number; col: number; kind: NodeKind }[];
        edges: [number, number][];
        at: number | null;
        path: number[];
        next: number[];
    };
    offer: ExpeditionOffer[];
    event: { title: string; text: string; options: { label: string; cost: number }[] } | null;
    fight: ExpeditionFight | null;
    rules: { rest_heal_pct: number; patch_up_pct: number; round_limit: number; gold: Record<string, number>; prices: Record<string, number> };
}
