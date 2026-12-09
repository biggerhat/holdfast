import { expect, ok, seed } from '../lib.mjs';

// Bo's Tower stands on a tile Ada now holds: she pays what it cost to capture it.
export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'seized');
    await a.waitForSelector('[data-testid="structure-tower"][opacity="0.45"]', { state: 'attached', timeout: 6000 });
    ok("Bo's Tower shows as idle on Ada's tile");
    await a.waitForSelector('[data-testid="build-capture"]', { timeout: 6000 });
    ok('Ada is offered to capture the enemy structure');
    await a.click('[data-testid="build-capture"]');
    await a.waitForSelector('[data-testid="task-bar"]:has-text("capture")', { timeout: 4000 });
    await a.click('[data-champion="2"]'); // Bo stands on that tile, and his token is in the way of the click
    await a.waitForSelector('[data-testid="structure-tower"][opacity="1"]', { state: 'attached', timeout: 6000 });
    ok('the Tower is now hers and working');
    await b.waitForSelector('[data-testid="structure-tower"][opacity="1"]', { state: 'attached', timeout: 6000 });
    ok('Bo sees it change hands');
    expect((await a.locator('[data-testid="build-capture"]').count()) === 0, 'it took her build for the turn');
    await a.screenshot({ path: `${OUT}/seized-capture.png` });
}
