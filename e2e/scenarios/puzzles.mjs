import { card, expect, fitsPhone, ok, text } from '../lib.mjs';

export const solo = true;

// Holdfast puzzles: the list, solving one (Ram the Bounty Hunter into the rock, then Piston Fist), and failing one by ending the turn.
export default async function ({ a, base, OUT }) {
    await a.goto(base + '/holdfast');
    await a.click('[data-testid="home-puzzles"]');
    await a.waitForSelector('[data-testid="puzzle-daily"]');
    expect((await a.locator('[data-testid^="puzzle-play-"]').count()) >= 8, 'the list shows every puzzle');
    ok("the puzzle list opens from the Holdfast page, with today's puzzle on top");
    await a.screenshot({ path: OUT + '/z1-puzzles.png', fullPage: true });
    await fitsPhone(a, 'the puzzle list');

    await a.click('[data-testid="puzzle-play-into-the-rock"]');
    await a.waitForSelector('[data-testid="puzzle-panel"]');
    await a.waitForSelector('section[aria-label="Your hand"]');
    expect((await text(a)).includes('Defeat the enemy Champion this turn.'), 'the goal is shown');
    expect((await a.locator('[data-testid="lesson"]').count()) === 0, 'no practice lessons in a puzzle');
    await a.click('[data-testid="puzzle-hint"]');
    ok('a puzzle starts with its goal and a hint to open');

    await card(a, 'Ram').click();
    await a.click('[data-champion="2"]');
    await a.waitForTimeout(1500);
    await card(a, 'Piston Fist').click();
    await a.click('[data-champion="2"]');
    await a.waitForSelector('[data-testid="puzzle-result"]:has-text("Solved")', { timeout: 10000 });
    await a.waitForSelector('[data-testid="puzzle-next"]');
    ok('Ram into the Mountain, then Piston Fist: solved, with the next puzzle offered');
    await a.screenshot({ path: OUT + '/z2-solved.png' });

    await a.click('[data-testid="puzzle-retry"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="puzzle-result"]'), null, { timeout: 8000 });
    await a.click('button:has-text("End turn")');
    await a.waitForSelector('[data-testid="puzzle-result"]:has-text("Not this time")', { timeout: 8000 });
    ok('trying again starts over, and ending the turn without the goal fails the puzzle');
    await a.screenshot({ path: OUT + '/z3-failed.png' });
}
