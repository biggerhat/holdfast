import { expect, ok } from '../lib.mjs';

export const solo = true;

export default async function ({ a, base, OUT }) {
    await a.goto(`${base}/characters`);
    await a.waitForSelector('svg[aria-label="aeronaut portrait"], img[alt="aeronaut portrait"]');
    const portraits = await a.locator('svg[aria-label$="portrait"], img[alt$="portrait"]').count();
    expect(portraits >= 8, `a portrait for every Champion (found ${portraits})`);
    ok('every Champion has a portrait');
    await a.screenshot({ path: OUT + '/gfx-characters.png' });
    await a.goto(base + '/holdfast');
    await a.click('text=Practice vs a bot');
    await a.waitForSelector('[data-sprite="mountain"], [data-sprite="forest"], [data-testid="terrain-art"]');
    ok('the board draws terrain (sprites or tile art)');
    await a.waitForSelector('[data-testid="champion-sprite"] svg[data-action^="idle"]');
    const frames = new Set();
    for (let n = 0; n < 8; n++) {
        frames.add(await a.locator('[data-testid="champion-sprite"] svg').first().getAttribute('viewBox'));
        await a.waitForTimeout(60);
    }
    expect(frames.size > 1, 'the Champion sprite should animate (frames seen: ' + [...frames].join(', ') + ')');
    ok('the Champions stand on the board as animated sprites');
    await a.screenshot({ path: OUT + '/gfx-board.png' });
}
