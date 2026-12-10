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

const BUFF_LABELS: Record<string, string> = { hp_pct: 'health', attack_pct: 'attack', attack_speed_pct: 'attack speed' };

/** "+30% attack, +10% health" */
export const buffText = (buffs: Record<string, number>): string =>
    Object.entries(buffs)
        .map(([k, v]) => `+${v}% ${BUFF_LABELS[k] ?? k}`)
        .join(', ');

export const starText = (n: number): string => '★'.repeat(n);
