// Writes placeholder artwork as SVG files, built from the drawn (procedural) art, into resources/art-templates/.
// They show every slot at the right size and shape for an artist to repaint, and `npm run art:placeholders`
// copies them into resources/art where nothing exists yet. Run: npm run art:templates
import { buildSync } from 'esbuild';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';

const root = new URL('..', import.meta.url).pathname;
const out = join(root, 'resources/art-templates');
const require = createRequire(import.meta.url);

function load(file) {
    const tmp = join(tmpdir(), `holdfast-${Math.random().toString(36).slice(2)}.cjs`);
    buildSync({ entryPoints: [join(root, 'resources/js/lib', file)], bundle: true, format: 'cjs', outfile: tmp, logLevel: 'silent' });
    return require(tmp);
}
const { PORTRAITS } = load('portraits.ts');
const { EMBLEMS, FILLED } = load('emblems.ts');
const comps = JSON.parse(readFileSync(join(root, 'resources/game/components.json'), 'utf8'));
const champions = (Array.isArray(comps.champions) ? comps.champions : Object.values(comps.champions)).map((c) => c.id);
const ACCENTS = ['#22d3ee', '#ff4d7a', '#a3e635', '#fbbf24', '#a78bfa', '#fb923c', '#38bdf8', '#f472b6'];

const write = (rel, body) => {
    const file = join(out, rel);
    mkdirSync(dirname(file), { recursive: true });
    writeFileSync(file, body);
};

// --- champions -------------------------------------------------------------------------------
champions.forEach((id, i) => {
    const accent = ACCENTS[i % ACCENTS.length];
    const portrait = (PORTRAITS[id] ?? '').replaceAll('filter="url(#pglow)"', 'filter="url(#glow)"');
    write(
        `champions/${id}/portrait.svg`,
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-60 -70 120 140" width="360" height="420" style="color:${accent}">
<defs><filter id="glow" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="2.2" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
<radialGradient id="bg" cx="50%" cy="38%" r="70%"><stop offset="0" stop-color="${accent}" stop-opacity=".28"/><stop offset="1" stop-color="#05080f" stop-opacity="0"/></radialGradient></defs>
<rect x="-60" y="-70" width="120" height="140" fill="#070d18"/><rect x="-60" y="-70" width="120" height="140" fill="url(#bg)"/>
<path d="M0,-66 L52,-36 V36 L0,66 L-52,36 V-36 Z" fill="none" stroke="${accent}" stroke-opacity=".25" stroke-width="1.2"/>
<g>${portrait.replaceAll('currentColor', accent)}</g></svg>\n`,
    );
    const emblem = EMBLEMS[id];
    write(
        `champions/${id}/token.svg`,
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-16 -16 32 32" width="256" height="256">
<rect x="-16" y="-16" width="32" height="32" fill="#05080f"/>
<path d="${emblem ?? ''}" transform="scale(.9)" fill="${FILLED.has(id) ? accent : 'none'}" fill-opacity=".35" stroke="${accent}" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round"/></svg>\n`,
    );
});

// --- coaches and sponsors: a round badge, from the drawn emblem ----------------------------------------------------
for (const kind of ['coaches', 'sponsors']) {
    (Array.isArray(comps[kind]) ? comps[kind] : Object.values(comps[kind])).forEach((c, i) => {
        const accent = ACCENTS[(i + (kind === 'sponsors' ? 3 : 0)) % ACCENTS.length];
        write(`${kind}/${c.id}/emblem.svg`, `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-16 -16 32 32" width="256" height="256"><rect x="-16" y="-16" width="32" height="32" fill="#05080f"/><path d="${EMBLEMS[c.id] ?? ''}" fill="none" stroke="${accent}" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round"/></svg>\n`);
    });
}

// --- terrain: a hex-shaped rectangle (512 x 444); the sprite is the board's, scaled up and centred ---------------------
const SPRITES = {
    plain: '',
    mountain: `<polygon points="-20,13 -7,-12 6,13" fill="#16293b" stroke="#8fc0d3" stroke-width="1.4"/><polygon points="-7,-12 -2,-3 -8,-1 -12,-4" fill="#d9eef7" fill-opacity=".8"/><polygon points="-7,-12 6,13 -2,13 -4,2" fill="#0a1522" fill-opacity=".55"/><polygon points="-3,13 9,-6 21,13" fill="#1d3449" stroke="#8fc0d3" stroke-width="1.4"/><polygon points="9,-6 13,0 8,1 5,-2" fill="#d9eef7" fill-opacity=".7"/>`,
    forest: [[-10, 6, 0.8], [8, 8, 0.85], [-1, 0, 1]]
        .map(([x, y, s]) => `<g transform="translate(${x} ${y}) scale(${s})"><rect x="-1.2" y="7" width="2.4" height="4" fill="#5a3a22"/><polygon points="0,-12 8,0 -8,0" fill="#15803d" stroke="#4ade80" stroke-width="1"/><polygon points="0,-6 10,8 -10,8" fill="#166534" stroke="#4ade80" stroke-width="1"/></g>`)
        .join(''),
    reactor_core: `<g fill="none" stroke="#fbbf24"><circle r="14" stroke-width="1.4" stroke-dasharray="4 3"/><circle r="9" stroke-width="2.2"/><circle r="4.5" fill="#fbbf24" fill-opacity=".75" stroke="none"/><path d="M0,-17 V-12 M0,12 V17 M-17,0 H-12 M12,0 H17" stroke-width="2"/></g>`,
    comms_array: `<g fill="none" stroke="#a78bfa" stroke-width="2" stroke-linecap="round"><path d="M-10,8 L0,-2 L10,8" stroke-width="2.2"/><path d="M-9,2 A12,12 0 0 1 9,2 M-5,-1 A7,7 0 0 1 5,-1" opacity=".8"/><path d="M0,-2 V-9"/><circle cy="-11" r="2.2" fill="#a78bfa"/></g>`,
    energy_well: `<g stroke-linejoin="round"><polygon points="0,-13 8,-3 5,10 -5,10 -8,-3" fill="#22d3ee" fill-opacity=".25" stroke="#22d3ee" stroke-width="1.6"/><path d="M0,-13 L-2,10 M0,-13 L3,10 M-8,-3 H8" stroke="#a5f3fc" stroke-width="1" fill="none" opacity=".7"/></g>`,
};
const GROUND = { plain: '#0b1a2b', mountain: '#0a1522', forest: '#0d2a1b', reactor_core: '#1a1608', energy_well: '#08202b', comms_array: '#150f28' };
for (const [name, sprite] of Object.entries(SPRITES)) {
    write(
        `terrain/${name}.svg`,
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 444" width="512" height="444">
<defs><radialGradient id="g" cx="50%" cy="50%" r="60%"><stop offset="0" stop-color="${GROUND[name]}"/><stop offset="1" stop-color="#05080f"/></radialGradient></defs>
<rect width="512" height="444" fill="url(#g)"/><g transform="translate(256 222) scale(9)">${sprite}</g></svg>\n`,
    );
}

// --- drone -------------------------------------------------------------------------------------
write(
    'drone.svg',
    `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-13 -13 26 26" width="128" height="128"><g stroke="#e2e8f0" stroke-linecap="round"><path d="M-6,-6 L6,6 M6,-6 L-6,6" stroke-width="1.8"/>${[[-7, -7], [7, -7], [-7, 7], [7, 7]].map(([x, y]) => `<circle cx="${x}" cy="${y}" r="3.2" fill="#05080f" stroke-width="1.4"/>`).join('')}<circle r="3.6" fill="#e2e8f0" fill-opacity=".85" stroke="none"/></g></svg>\n`,
);
console.log(`Wrote placeholder templates to ${out}`);
