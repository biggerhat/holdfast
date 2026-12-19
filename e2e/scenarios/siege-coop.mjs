import { expect, fitsPhone, ok } from '../lib.mjs';

export const solo = true;

// Co-op Siege: Ada opens one and sends the link, Bo joins from it, Ada begins; each sees the other's move; a wave goes only when both are
// ready, and both watch it.
export default async function ({ a, b, base }) {
    await a.goto(`${base}/siege`);
    await a.waitForSelector('[data-testid="siege-coop-begin"]');
    await a.click('[data-testid="siege-coop-begin"]');
    await a.waitForSelector('[data-testid="siege-invite"]');
    const link = await a.inputValue('[data-testid="siege-invite"]');
    expect(link.includes('/join'), 'the page shows a link for the partner');
    ok('a co-op siege opens a lobby with an invite link');

    await b.goto(link);
    await b.waitForSelector('[data-testid="siege-join"]');
    await fitsPhone(b, 'the co-op join page');
    await b.fill('[data-testid="siege-join-name"]', 'Bo');
    await b.click('[data-testid="siege-join-go"]');
    await b.waitForSelector('[data-testid="siege-board"]');
    ok('Bo joins from the link and lands on the same board');

    // nobody builds until the host begins: Bo waits, Ada begins
    expect((await b.locator('[data-testid="siege-begin"]').count()) === 0, 'only the host has the Begin button');
    await a.reload();
    await a.waitForSelector('[data-testid="siege-defenders"]');
    expect((await a.locator('[data-testid="siege-defenders"] li').count()) === 2, 'the lobby lists both defenders');
    await a.click('[data-testid="siege-begin"]');
    await a.waitForSelector('[data-testid="siege-begin"]', { state: 'detached' });
    await b.reload();
    await b.waitForSelector('[data-testid="siege-board"]');
    ok('the host begins the siege');

    await b.click('[data-hex="3,0"]');
    await b.click('[data-testid="siege-place"]');
    await b.waitForSelector('[data-testid="siege-champion"]'); // Bo's own, in their own colour
    // Ada's page is kept current by the game's channel; a reload makes the check independent of the socket in the test run
    await a.reload();
    await a.waitForSelector('[data-testid="siege-board"]');
    expect((await a.locator('[data-testid="siege-partner"]').count()) === 1, "Ada sees Bo's Champion as the partner's");
    expect((await a.locator('[data-testid="siege-champion"]').count()) === 0, 'and has none of their own on the board yet');
    ok("each sees the other's move");

    await a.click('[data-testid="siege-start"]');
    await a.waitForSelector('[data-testid="siege-start"]:has-text("Waiting")');
    expect((await a.locator('[data-testid="siege-replay"]').count()) === 0, 'the wave has not gone with only one ready');
    await b.reload();
    await b.waitForSelector('[data-testid="siege-start"]');
    await b.click('[data-testid="siege-start"]');
    await b.waitForSelector('[data-testid="siege-replay"]');
    await a.reload();
    expect((await a.locator('[data-testid="siege-report"], [data-testid="siege-replay"]').count()) >= 1, 'both of them see the wave');
    ok('the wave goes when both are ready');
}
