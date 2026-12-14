import fs from 'node:fs';
import { createRequire } from 'node:module';
import { expect, ok } from '../lib.mjs';

export const solo = true;

/**
 * Accessibility and layout on the public pages, at a phone and a desktop width: axe (WCAG 2 A and AA) must find nothing serious,
 * nothing may scroll sideways, and a screenshot of each page is kept in e2e/results to look at.
 * A rule that cannot be fixed yet goes in KNOWN with the reason; the list should only ever shrink.
 */
const KNOWN = {};

const PAGES = [
    '/',
    '/play',
    '/characters/shade',
    '/holdfast',
    '/holdfast/puzzles',
    '/skirmish',
    '/expedition',
    '/siege',
    '/gauntlet',
    '/gauntlet/units',
    '/gauntlet/rules',
    '/rules',
    '/characters',
    '/lore',
    '/archive',
    '/cards',
    '/updates',
];
const SIZES = [
    ['phone', 390, 844],
    ['desktop', 1280, 860],
];

export default async function ({ a, base, OUT }) {
    const axe = fs.readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8');
    const failures = [];
    for (const [label, width, height] of SIZES) {
        await a.setViewportSize({ width, height });
        for (const path of PAGES) {
            await a.goto(base + path);
            await a.waitForLoadState('networkidle');
            await a.addScriptTag({ content: axe });
            const result = await a.evaluate(() => axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } }));
            for (const v of result.violations) {
                if (!['serious', 'critical'].includes(v.impact) || KNOWN[v.id]) continue;
                failures.push(`${label} ${path}: ${v.id} (${v.nodes.length}) ${v.nodes[0].target.join(' ')}`);
            }
            const [w, vw] = await a.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
            if (w > vw) failures.push(`${label} ${path}: scrolls sideways (${w} vs ${vw})`);
            await a.screenshot({ path: `${OUT}/a11y-${label}-${path.replace(/\W+/g, '_')}.png` });
        }
    }
    expect(failures.length === 0, failures.slice(0, 12).join(' | '));
    ok('the public pages have no serious accessibility findings and fit a phone and a desktop');
}
