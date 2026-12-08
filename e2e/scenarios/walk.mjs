import { expect, ok } from '../lib.mjs';

// A walk of several tiles is shown one tile at a time, to the walker and to everyone watching.
export default async function ({ a, b }) {
    const sample = async (page) => {
        const seen = new Set();
        const until = Date.now() + 2200;
        while (Date.now() < until) {
            const p = await page.evaluate(() => {
                const t = document.querySelector('[data-champion="1"]');
                return t ? getComputedStyle(t).transform : null;
            });
            if (p) seen.add(p);
            await page.waitForTimeout(40);
        }
        return seen.size;
    };
    await a.click('[data-hex="2,0"]');
    await a.click('[data-hex="3,-1"]');
    const watching = Promise.all([sample(a), sample(b)]);
    await a.click('text=Confirm move');
    const [forAda, forBo] = await watching;
    // the start, the tile in between and the end, not a single slide
    expect(forAda >= 3, `Ada should see the token pass through the middle tile (saw ${forAda} positions)`);
    expect(forBo >= 3, `Bo should see the token pass through the middle tile (saw ${forBo} positions)`);
    ok(`the walk is shown tile by tile to both players (${forAda} and ${forBo} positions seen)`);
}
