import { expect, ok, seed } from '../lib.mjs';

// Bo's Tower stands on a tile Ada now holds: she pays what it cost to dismantle it.
export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'seized');
    await a.waitForSelector('[data-testid="structure-tower"][opacity="0.45"]', { state: 'attached', timeout: 6000 });
    ok("Bo's Tower shows as idle on Ada's tile");
    await a.waitForSelector('[data-testid="build-dismantle"]', { timeout: 6000 });
    ok('Ada is offered to dismantle the enemy structure');
    await a.click('[data-testid="build-dismantle"]');
    await a.waitForSelector('[data-testid="task-bar"]:has-text("dismantle")', { timeout: 4000 });
    await a.click('[data-champion="2"]'); // Bo stands on that tile, and his token is in the way of the click
    await a.waitForSelector('[data-testid="structure-tower"]', { state: 'detached', timeout: 6000 });
    ok('the Tower is gone');
    await b.waitForSelector('[data-testid="structure-tower"]', { state: 'detached', timeout: 6000 });
    ok('Bo sees it gone');
    expect((await a.locator('[data-testid="build-dismantle"]').count()) === 0, 'it took her build for the turn');
    await a.screenshot({ path: `${OUT}/seized-dismantle.png` });
}
