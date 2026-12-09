import { expect, ok } from '../lib.mjs';

// The board can be played from the keyboard: Tab reaches a reachable tile, Enter plans it.
export default async function ({ a, OUT }) {
    const tile = a.locator('[data-hex="2,0"]');
    expect((await tile.getAttribute('tabindex')) === '0', 'a reachable tile is focusable');
    expect((await tile.getAttribute('role')) === 'button', 'and announced as a button');
    ok('reachable tiles are focusable buttons');
    const far = a.locator('[data-hex="-3,0"]');
    expect((await far.getAttribute('tabindex')) === null, 'a tile out of reach is not in the tab order');
    ok('unreachable tiles stay out of the tab order');
    await tile.focus();
    await a.keyboard.press('Enter');
    await a.waitForSelector('text=Confirm move', { timeout: 4000 });
    ok('Enter on a focused tile plans the walk');
    await a.screenshot({ path: `${OUT}/keyboard.png` });
}
