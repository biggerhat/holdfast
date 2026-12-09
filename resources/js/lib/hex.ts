/**
 * Hex geometry for a flat-top layout. The rules engine only knows axial (q, r); this is the one place
 * that turns them into pixels, so switching to pointy-top is a change to these functions alone.
 */
export interface Point {
    x: number;
    y: number;
}

/** The least a board cell needs to be drawn: its key ("q,r") and axial coordinates. A game's own cell type extends it. */
export interface HexCell {
    key: string;
    q: number;
    r: number;
}

const SQRT3 = Math.sqrt(3);

export function hexCenter(q: number, r: number, size: number): Point {
    return { x: size * 1.5 * q, y: size * SQRT3 * (r + q / 2) };
}

/** The six corners of a flat-top hex around (0, 0), as an SVG `points` string. */
export function hexPoints(size: number): string {
    return Array.from({ length: 6 }, (_, i) => {
        const a = (Math.PI / 180) * 60 * i;
        return `${(size * Math.cos(a)).toFixed(2)},${(size * Math.sin(a)).toFixed(2)}`;
    }).join(' ');
}

export function parseKey(key: string): { q: number; r: number } {
    const [q, r] = key.split(',').map(Number);
    return { q, r };
}

export function distance(a: string, b: string): number {
    const A = parseKey(a);
    const B = parseKey(b);
    const dq = A.q - B.q;
    const dr = A.r - B.r;
    return (Math.abs(dq) + Math.abs(dr) + Math.abs(dq + dr)) / 2;
}

/** The key of the edge between two hexes, the same as the server's: used to look a wall up. */
export function edgeKey(a: string, b: string): string {
    return a <= b ? `${a}|${b}` : `${b}|${a}`;
}

export function areAdjacent(a: string, b: string): boolean {
    return distance(a, b) === 1;
}

/** A bounding box that fits every cell, with a margin of one hex. */
export function boardBounds(cells: { q: number; r: number }[], size: number): { x: number; y: number; w: number; h: number } {
    const xs: number[] = [];
    const ys: number[] = [];
    for (const c of cells) {
        const p = hexCenter(c.q, c.r, size);
        xs.push(p.x);
        ys.push(p.y);
    }
    const pad = size * 1.2;
    const minX = Math.min(...xs) - pad;
    const minY = Math.min(...ys) - pad;
    return { x: minX, y: minY, w: Math.max(...xs) + pad - minX, h: Math.max(...ys) + pad - minY };
}
