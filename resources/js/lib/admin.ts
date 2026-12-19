/** How long ago an ISO time was, in words an administrator can scan ("3 min ago", "2 days ago"). */
export function ago(iso: string | null | undefined, now: number = Date.now()): string {
    if (!iso) return 'never';
    const s = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000));
    if (s < 60) return 'just now';
    if (s < 3600) return `${Math.round(s / 60)} min ago`;
    if (s < 86400) return `${Math.round(s / 3600)} h ago`;
    return `${Math.round(s / 86400)} days ago`;
}

/** A full date and time for a tooltip or a table cell that needs precision. */
export function stamp(iso: string | null | undefined): string {
    return iso ? new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '';
}

/** The tone classes of a status (health checks, game states). */
export const TONE: Record<string, string> = {
    ok: 'border-emerald-500/60 bg-emerald-950/50 text-emerald-200',
    warn: 'border-amber-500/60 bg-amber-950/50 text-amber-200',
    fail: 'border-rose-500/60 bg-rose-950/50 text-rose-200',
    info: 'border-slate-600 bg-slate-900 text-slate-200',
};
