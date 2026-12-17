import { expect, fitsPhone, ok } from '../lib.mjs';

export const lobby = true;

// Each player picks a different Champion in the lobby and the match starts with those Champions.
export default async function ({ a, b, OUT }) {
    await a.click('[data-testid="pick-champion-marksman"]');
    await a.waitForSelector('text=10 HP · Speed 3 · Range 2');
    ok('Ada sees the Bounty Hunter stats when she picks it');
    await b.click('[data-testid="pick-champion-shade"]');
    await b.waitForSelector('text=10 HP · Speed 3 · Range 1');
    // the visible line, not the hidden "Shade" option in the dropdown
    await a.getByText(/^\s*Shade · Commander/).waitFor({ timeout: 6000 });
    ok("Ada sees Bo's pick by name, live");
    const tiles = await a.locator('[data-testid^="pick-"]').count();
    expect(tiles >= 20, `a tile for every Champion, Coach and Sponsor (found ${tiles})`);
    expect((await a.locator('a[href*="/characters?tab="]').count()) > 0, 'each tile links to its cards');
    ok("the lobby offers tiles with a link to each pack's cards");
    await fitsPhone(a, 'the lobby');
    await a.screenshot({ path: `${OUT}/loadouts-lobby.png` });

    // the host cannot start until the guest says they are ready
    expect(await a.locator('button:has-text("Start match")').isDisabled(), 'Start waits for Bo');
    expect((await a.textContent('[data-testid="waiting-for"]')).includes('Bo'), 'the host is told who is not ready');
    await b.click('[data-testid="ready-toggle"]');
    await a.waitForSelector('[data-testid="ready-count"]:has-text("1 of 1")');
    ok('Start waits for the guest to be ready, and says who');
    await a.click('text=Start match');
    await a.waitForSelector('svg[aria-label="Game board"]');
    await b.waitForSelector('svg[aria-label="Game board"]');
    await a.waitForSelector('article >> text=Speed');
    const cards = await a.locator('article').allInnerTexts();
    expect(
        /10\/10/.test(cards[0]) && /Speed 3/.test(cards[0]) && /Range 2/.test(cards[0]),
        `Ada should be a 10 HP, Speed 3, Range 2 Bounty Hunter: ${cards[0]}`,
    );
    expect(/10\/10/.test(cards[1]) && /Speed 3/.test(cards[1]), `Bo should be a 10 HP, Speed 3 Shade: ${cards[1]}`);
    ok('the match starts with Bounty Hunter 10 HP / Speed 3 and Shade 10 HP / Speed 3');
    await a.screenshot({ path: `${OUT}/loadouts-start.png` });
}
