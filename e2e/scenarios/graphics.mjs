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
    await a.screenshot({ path: OUT + '/gfx-board.png' });
}
