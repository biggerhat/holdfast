import { expect, ok } from '../lib.mjs';

// No seeding: Ada builds a Depot on her start tile, Bo sees it, and she cannot build twice in a turn.
export default async function ({ a, b, OUT }) {
    await a.click('[data-testid="build-depot"]');
    await a.waitForSelector('[data-testid="task-bar"]:has-text("build a depot")', { timeout: 4000 });
    ok('the task bar tells Ada to pick one of her tiles');
    await a.click('[data-champion="1"]');
    await a.waitForSelector('[data-testid="structure-depot"]', { timeout: 6000, state: 'attached' });
    ok('the Depot stands on her tile');
    await b.waitForSelector('[data-testid="structure-depot"]', { timeout: 6000, state: 'attached' });
    ok('Bo sees it too, over Reverb');
    expect((await a.locator('[data-testid="build-tower"]').count()) === 0, 'the build buttons go away once she has built this turn');
    ok('only one build per turn');
    await a.screenshot({ path: `${OUT}/structures.png` });
    await a.click('text=End turn');
    await b.waitForSelector('text=Your turn', { timeout: 6000 });
    ok('turn passes normally');
}
