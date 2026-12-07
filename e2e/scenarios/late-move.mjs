import { expect, ok, text } from '../lib.mjs';

// Put the move off until after the cards: Warden has Speed 2, so the late move is one hex.
export default async function ({ a, b, OUT }) {
    await a.click('button:has-text("Move after my cards")');
    await a.waitForSelector('text=You can move up to 1 hex');
    ok('moving later: the prompt says one hex');
    expect((await a.locator('button:has-text("Done moving")').count()) === 0, 'the Move phase is over');
    await a.waitForTimeout(500); // let the last request finish: it clears any half-planned path when it lands
    await a.click('[data-hex="3,-1"]');
    await a.screenshot({ path: `${OUT}/late-path.png` });
    await a.click('text=Confirm move');
    await b.waitForSelector('text=Ada moved 1 hex', { timeout: 6000 });
    ok('Bo saw the late move');
    expect(!/You can move up to/.test(await text(a)), 'no movement left afterwards');
    await a.click('text=End turn');
    await b.waitForSelector('text=Your turn', { timeout: 6000 });
    ok('turn passed to Bo');
}
