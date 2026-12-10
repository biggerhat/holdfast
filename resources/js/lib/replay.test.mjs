// Run with: node resources/js/lib/replay.test.mjs  (strips types via node's built-in TS support)
import assert from 'node:assert/strict';
import { effectsAt, lastTick, stateAt } from './replay.ts';

const setup = [
    { id: 1, side: 'a', unit: 'x', star: 1, hex: '0,1', max_hp: 100, max_energy: 20, energy: 5 },
    { id: 2, side: 'b', unit: 'y', star: 2, hex: '0,-1', max_hp: 80, max_energy: 0, energy: 0 },
];
const events = [
    { t: 0, type: 'move', id: 1, from: '0,1', to: '0,0' },
    { t: 5, type: 'attack', id: 1, target: 2, energy: 15 },
    { t: 5, type: 'damage', from: 1, id: 2, amount: 30, absorbed: 0, hp: 50, ward: 0 },
    { t: 8, type: 'ward', id: 2, amount: 10, ward: 10 },
    { t: 9, type: 'damage', from: 1, id: 2, amount: 40, absorbed: 10, hp: 10, ward: 0 },
    { t: 12, type: 'heal', id: 2, amount: 20, hp: 30 },
    { t: 14, type: 'death', id: 2 },
    { t: 14, type: 'end', winner: 'a' },
];

// before anything has happened: the starting board
let s = stateAt(setup, events, -1);
assert.equal(s[1].hex, '0,1');
assert.equal(s[1].hp, 100);
assert.equal(s[1].energy, 5);

// events at a tick count once that tick is reached
s = stateAt(setup, events, 0);
assert.equal(s[1].hex, '0,0');
s = stateAt(setup, events, 5);
assert.equal(s[2].hp, 50);
assert.equal(s[1].energy, 15);
s = stateAt(setup, events, 8);
assert.equal(s[2].ward, 10);
s = stateAt(setup, events, 9);
assert.equal(s[2].hp, 10);
assert.equal(s[2].ward, 0);
s = stateAt(setup, events, 12);
assert.equal(s[2].hp, 30);
assert.ok(s[2].alive);
s = stateAt(setup, events, 14);
assert.ok(!s[2].alive);

// scrubbing backwards gives the earlier state again
assert.equal(stateAt(setup, events, 20)[2].alive, false);
assert.equal(stateAt(setup, events, 6)[2].alive, true);
assert.equal(stateAt(setup, events, 6)[2].hp, 50);

assert.equal(lastTick(events), 14);
assert.equal(lastTick([]), 0);

// effects fade out
let fx = effectsAt(events, 6);
assert.equal(fx.floaters.length, 1);
assert.equal(fx.floaters[0].text, '-30');
assert.equal(fx.floaters[0].kind, 'hurt');
assert.equal(fx.strikes.length, 1);
assert.deepEqual([fx.strikes[0].from, fx.strikes[0].to], [1, 2]);
fx = effectsAt(events, 30);
assert.equal(fx.floaters.length, 0);
assert.equal(fx.strikes.length, 0);

// a hit that is fully absorbed shows as a ward, a heal shows as a heal
fx = effectsAt(events, 10);
assert.ok(fx.floaters.some((f) => f.text === '-40' && f.kind === 'hurt'));
fx = effectsAt(events, 13);
assert.ok(fx.floaters.some((f) => f.text === '+20' && f.kind === 'heal'));
fx = effectsAt([{ t: 1, type: 'damage', from: 1, id: 2, amount: 0, absorbed: 12, hp: 50, ward: 3 }], 2);
assert.equal(fx.floaters[0].kind, 'ward');

// timed effects show while they last, and only then
const withStatus = [events[0], { t: 3, type: 'status', id: 1, kind: 'stun', ticks: 10, pct: 0 }, ...events.slice(1)];
assert.deepEqual(stateAt(setup, withStatus, 2)[1].statuses, []);
assert.deepEqual(stateAt(setup, withStatus, 12)[1].statuses, ['stun']);
assert.deepEqual(stateAt(setup, withStatus, 13)[1].statuses, []);

// a critical hit says so
const crit = effectsAt([{ t: 1, type: 'damage', from: 1, id: 2, amount: 40, absorbed: 0, hp: 10, ward: 0, crit: true }], 2);
assert.equal(crit.floaters[0].text, '-40!');
assert.equal(crit.floaters[0].crit, true);

console.log('replay: ok');
