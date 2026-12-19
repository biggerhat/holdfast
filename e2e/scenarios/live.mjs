import { expect, ok } from '../lib.mjs';

export const solo = true;

// The live spike: two browsers join one room on the real game server, one walks across the board and strikes the other in real time.
export default async function ({ a, b, base }) {
    for (const [page, name] of [
        [a, 'Ada'],
        [b, 'Bo'],
    ]) {
        await page.goto(`${base}/live?room=e2e`);
        await page.fill('[data-testid="live-name"]', name);
        await page.click('[data-testid="live-join"]');
        await page.waitForSelector('[data-testid="live-board"]');
    }
    await a.waitForFunction(() => document.querySelectorAll('[data-testid="live-players"] li').length === 2);
    ok('two players join the same room and see each other');

    // Ada starts in the east corner and walks to two tiles from Bo (west), which takes a few seconds of real time
    const before = await a.getAttribute('[data-player="1"]', 'transform');
    await a.click('[data-hex="-3,0"]');
    await a.waitForFunction((was) => document.querySelector('[data-player="1"]')?.getAttribute('transform') !== was, before);
    ok('walking starts at once, and the figure glides');
    await a.waitForFunction(() => document.querySelector('[data-testid="live-players"]')?.textContent !== null);
    await a.waitForFunction(
        () => {
            const t = document.querySelector('[data-player="1"]')?.getAttribute('transform') ?? '';
            const b = document.querySelector('[data-hex="-3,0"]')?.getAttribute('transform') ?? '';
            return t === b;
        },
        null,
        { timeout: 15000 },
    );
    ok('she arrives on the tile she picked');

    await a.click('[data-testid="live-strike"]');
    await a.waitForFunction(() => document.querySelector('[data-testid="live-players"]')?.textContent.includes('8 hp'), null, { timeout: 5000 });
    expect((await a.textContent('[data-testid="live-feed"]')).includes('Ada hit Bo'), 'the feed says who hit whom');
    // the other browser saw it too, on its own socket
    await b.waitForFunction(() => document.querySelector('[data-testid="live-players"]')?.textContent.includes('8 hp'), null, { timeout: 5000 });
    ok('a strike lands in range and both see Bo at 8 hp');
}
