/** A countdown for people: "42s" for a quick window, "5h 10m" or "2d 3h" for a slow-paced game. */
export function clock(seconds: number): string {
    const s = Math.max(0, Math.floor(seconds));
    if (s < 120) return `${s}s`;
    const m = Math.floor(s / 60);
    if (m < 120) return `${m}m`;
    const h = Math.floor(m / 60);
    if (h < 48) return `${h}h ${m % 60}m`;
    return `${Math.floor(h / 24)}d ${h % 24}h`;
}
