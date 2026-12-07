// Run with: node resources/js/lib/hex.test.mjs  (strips types via node's built-in TS support)
import assert from 'node:assert/strict';
import { areAdjacent, boardBounds, distance, hexCenter, hexPoints } from './hex.ts';

assert.equal(distance('0,0', '2,-1'), 2);
assert.equal(distance('0,0', '3,3'), 6);
assert.ok(areAdjacent('0,0', '1,-1'));
assert.ok(!areAdjacent('0,0', '2,0'));

// flat-top: neighbours in the same column are one full hex height apart, adjacent columns are 1.5 widths apart
const s = 10;
const o = hexCenter(0, 0, s);
const east = hexCenter(1, 0, s);
const south = hexCenter(0, 1, s);
assert.equal(o.x, 0);
assert.ok(Math.abs(south.y - s * Math.sqrt(3)) < 1e-9 && south.x === 0);
assert.ok(Math.abs(east.x - 15) < 1e-9);
// every pair of adjacent hexes is exactly sqrt(3)*size apart, whatever the direction
for (const [dq, dr] of [
    [1, 0],
    [1, -1],
    [0, -1],
    [-1, 0],
    [-1, 1],
    [0, 1],
]) {
    const p = hexCenter(dq, dr, s);
    assert.ok(Math.abs(Math.hypot(p.x, p.y) - s * Math.sqrt(3)) < 1e-9, `direction ${dq},${dr}`);
}
assert.equal(hexPoints(10).split(' ').length, 6);
const b = boardBounds(
    [
        { q: 0, r: 0 },
        { q: 1, r: 0 },
    ],
    10,
);
assert.ok(b.w > 15 && b.h > 17);
console.log('hex geometry ok');
