// Lists which artwork exists and which is still drawn procedurally. Run: npm run art
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const root = new URL('..', import.meta.url).pathname;
const art = join(root, 'resources/art');
const has = (dir, name) => existsSync(join(art, dir)) && readdirSync(join(art, dir)).some((f) => f.replace(/\.[a-z0-9]+$/, '') === name);
const comps = JSON.parse(readFileSync(join(root, 'resources/game/components.json'), 'utf8'));
const cards = JSON.parse(readFileSync(join(root, 'resources/game/cards.json'), 'utf8'));
const list = (o) => (Array.isArray(o) ? o : Object.values(o));
const mark = (b) => (b ? '✓' : '·');

console.log('Champions (portrait / token / sprite)');
for (const c of list(comps.champions)) {
    const sprite = ['idle', 'move', 'hit', 'attack-u', 'attack-ur', 'attack-r', 'attack-dr', 'attack-d'].every((a) => has(`champions/${c.id}`, a));
    console.log(`  ${mark(has(`champions/${c.id}`, 'portrait'))} ${mark(has(`champions/${c.id}`, 'token'))} ${mark(sprite)}  ${c.id}`);
}
for (const kind of ['coaches', 'sponsors']) {
    console.log(`${kind[0].toUpperCase() + kind.slice(1)} (portrait / emblem)`);
    for (const c of list(comps[kind]))
        console.log(`  ${mark(has(`${kind}/${c.id}`, 'portrait'))} ${mark(has(`${kind}/${c.id}`, 'emblem'))}  ${c.id}`);
}
console.log('Terrain');
for (const t of ['plain', 'mountain', 'forest', 'reactor_core', 'energy_well', 'comms_array']) console.log(`  ${mark(has('terrain', t))}  ${t}`);
console.log('Board pieces');
for (const [dir, name] of [
    ['structures', 'tower'],
    ['structures', 'depot'],
    ['traps', 'mine'],
    ['traps', 'snare'],
    ['.', 'wall'],
    ['.', 'drone'],
])
    console.log(`  ${mark(has(dir, name))}  ${name}`);
const unitIds = JSON.parse(readFileSync(join(root, 'resources/game/gauntlet/units.json'), 'utf8')).map((u) => u.id);
const sprited = [...unitIds, 'drone', 'barricade', 'sprout'].filter((id) => ['idle', 'move', 'hit', 'attack-u', 'attack-ur', 'attack-r', 'attack-dr', 'attack-d'].every((a) => has(`units/${id}`, a)));
console.log(`Gauntlet unit sprites: ${sprited.length} of ${unitIds.length + 3} (units and the summoned drone, barricade and sprout)`);
const all = list(cards);
const done = all.filter((c) => has('cards', c.id)).length;
console.log(`Cards: ${done} of ${all.length} have an illustration`);
