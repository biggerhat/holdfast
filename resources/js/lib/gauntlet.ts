/** Shared by the Gauntlet pages: what a tier looks like, and how a trait's buffs read. */

/** A border per unit tier, cheap to rare (static class names, so Tailwind keeps them). */
export const TIER_BORDER: Record<number, string> = {
    1: 'border-slate-500',
    2: 'border-emerald-500',
    3: 'border-sky-500',
    4: 'border-fuchsia-500',
    5: 'border-amber-400',
};
export const TIER_TEXT: Record<number, string> = {
    1: 'text-slate-300',
    2: 'text-emerald-300',
    3: 'text-sky-300',
    4: 'text-fuchsia-300',
    5: 'text-amber-300',
};

/** The table's strength, by colour (always shown with its name too). */
export const DIFFICULTY_TEXT: Record<'easy' | 'normal' | 'hard', string> = {
    easy: 'text-emerald-300',
    normal: 'text-sky-300',
    hard: 'text-rose-300',
};

export const DIFFICULTY_SHORT: Record<'easy' | 'normal' | 'hard', string> = { easy: 'Easy', normal: 'Normal', hard: 'Hard' };

export const DIFFICULTY_LABEL: Record<'easy' | 'normal' | 'hard', string> = {
    easy: 'Easy: the others earn less than you',
    normal: 'Normal: the others earn what you do',
    hard: 'Hard: the others earn more and all chase merges',
};

const BUFF_LABELS: Record<string, string> = { hp_pct: 'health', attack_pct: 'attack', attack_speed_pct: 'attack speed' };

/** "+30% attack, +10% health" */
export const buffText = (buffs: Record<string, number>): string =>
    Object.entries(buffs)
        .map(([k, v]) => `+${v}% ${BUFF_LABELS[k] ?? k}`)
        .join(', ');

const RULE_TEXT: Record<string, (n: number) => string> = {
    revive_pct: (n) => `rises once with ${n}% health`,
    leap: () => 'leaps to the enemy back line at the start',
    swarm_pct: (n) => `+${n}% attack speed per other living ally`,
    cast_stun: (n) => `its ultimate also stuns for ${n / 10}s`,
    melee_guard: (n) => `takes ${n}% less damage from melee`,
    regen_pm: (n) => `heals ${n / 10}% of its health every second`,
    thorns_pct: (n) => `reflects ${n}% of melee damage taken`,
    opening_ward_pct: (n) => `starts with a shield of ${n}% health`,
    splash_pct: (n) => `attacks hit enemies beside the target for ${n}%`,
    pierce_pct: (n) => `attacks hit the enemy behind the target for ${n}%`,
    wounded_bonus_pct: (n) => `+${n}% damage to targets below half health`,
    wound_on_hit: (n) => `hits halve the target's healing for ${n / 10}s`,
    kill_attack_pct: (n) => `+${n}% attack per kill`,
    ramp_pct: (n) => `+${n}% attack every second (up to double)`,
    lifesteal_pct: (n) => `heals ${n}% of damage dealt`,
    low_ward_pct: (n) => `once below half health, a shield of ${n}% health`,
    aura_guard_pct: (n) => `adjacent allies take ${n}% less damage`,
    opening_energy: (n) => `starts with +${n} Energy`,
    evade_pct: (n) => `${n}% of attacks against it miss`,
    front_armor: (n) => `+${n} armor in the front row`,
    front_hp_pct: (n) => `+${n}% health in the front row`,
    back_attack_pct: (n) => `+${n}% attack in the back row`,
    back_haste_pct: (n) => `+${n}% attack speed in the back row`,
    opening_push: (n) => `pushes the nearest enemy back ${n} tile${n === 1 ? '' : 's'} at the start`,
    opening_stun: (n) => `starts the fight stunned for ${(n / 10).toFixed(1)} seconds`,
    opening_haste: (n) => `+${n}% attack speed for the first 5 seconds`,
    aura_energy: (n) => `adjacent allies gain ${n} Energy every second`,
    opening_crit: () => 'its first attack always crits',
    cast_refund: (n) => `keeps ${n} Energy after casting`,
    slow_aura_pct: (n) => `enemies within 2 tiles attack ${n}% slower`,
};

/** "rises once with 25% health, reflects 10% of melee damage taken" */
export const ruleText = (rules: Record<string, number>): string =>
    Object.entries(rules)
        .map(([k, v]) => RULE_TEXT[k]?.(v) ?? k)
        .join(', ');

/** A trait tier in words: its stat buffs, then its rules. */
export const tierText = (tier: { buffs: Record<string, number>; rules?: Record<string, number> }): string =>
    [buffText(tier.buffs), ruleText(tier.rules ?? {})].filter(Boolean).join('; ');

/** "armor 22 · crit 10% for 150%" (only what the unit has) */
export const defenceText = (s: { armor?: number; crit_pct?: number; crit_dmg_pct?: number }): string =>
    [s.armor ? `armor ${s.armor}` : '', s.crit_pct ? `crit ${s.crit_pct}% for ${s.crit_dmg_pct ?? 150}%` : ''].filter(Boolean).join(' · ');

/** A basic attack in two or three words, for the short card. */
export const ATTACK_LABEL: Record<string, string> = {
    heavy: 'Heavy hits',
    chain: 'Chain shots',
    volley: 'Volley',
    heal_ally: 'Heals allies',
    ward_ally: 'Shields allies',
    charge_ally: 'Charges allies',
    mark: 'Marks targets',
};

export const ROLE_LABEL: Record<string, string> = {
    tank: 'Tank',
    bruiser: 'Bruiser',
    assassin: 'Assassin',
    marksman: 'Marksman',
    caster: 'Caster',
    support: 'Support',
};

export const starText = (n: number): string => '★'.repeat(n);

/** Star levels in the autobattler convention: bronze, silver, gold (SVG fills and text classes). */
export const STAR_FILL: Record<number, string> = { 1: '#d9a273', 2: '#e2e8f0', 3: '#fbbf24' };
export const STAR_TEXT: Record<number, string> = { 1: 'text-[#d9a273]', 2: 'text-slate-100', 3: 'text-amber-300' };
export const STAR_LABEL: Record<number, string> = { 1: 'bronze', 2: 'silver', 3: 'gold' };

export type TraitLevel = 'none' | 'bronze' | 'silver' | 'gold';
/** How far a trait has come: nothing yet, its first step, a middle one, or its last (gold). */
export const traitLevel = (reached: number, steps: number): TraitLevel =>
    reached === 0 ? 'none' : reached >= steps ? 'gold' : reached === 1 ? 'bronze' : 'silver';
export const TRAIT_LEVEL_CLASS: Record<TraitLevel, string> = {
    none: 'border-slate-600 bg-slate-900 text-slate-300',
    bronze: 'border-[#d9a273] bg-[#3a2616] text-[#f0c49c]',
    silver: 'border-slate-200 bg-slate-700 text-white',
    gold: 'border-amber-300 bg-amber-900/70 text-amber-100',
};
