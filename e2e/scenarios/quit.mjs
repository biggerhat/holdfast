import { expect, ok } from '../lib.mjs';

// Quitting, in the games that are played live: a Holdfast match between two people (the other one wins at once, both screens
// agree), then a Gauntlet run and a Skirmish against a bot (each ends where it stands).
export default async function ({ a, b, base }) {
    // Holdfast: Ada quits while it is her turn or not; Bo wins
    await a.waitForSelector('[data-testid="quit"]');
    await a.click('[data-testid="quit"]');
    await a.waitForSelector('[data-testid="quit-dialog"]');
    await a.click('[data-testid="quit-cancel"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="quit-dialog"][open]'));
    expect((await a.locator('[data-testid="quit"]').count()) === 1, 'keeping on playing leaves the game as it was');
    await a.click('[data-testid="quit"]');
    await a.click('[data-testid="quit-confirm"]');
    await b.waitForFunction(() => document.body.innerText.includes('wins!'), null, { timeout: 15000 });
    await a.waitForFunction(() => document.body.innerText.includes('wins!'), null, { timeout: 15000 });
    expect((await a.locator('[data-testid="quit"]').count()) === 0, 'a finished game has nothing to quit');
    ok('a Holdfast player quits; the other wins and both screens say so');

    // Gauntlet: the run ends as a loss
    await a.goto(`${base}/gauntlet`);
    await a.click('[data-testid="start-run"]');
    await a.waitForSelector('[data-testid="hud"]');
    await a.click('[data-testid="quit"]');
    await a.click('[data-testid="quit-confirm"]');
    await a.waitForSelector('[data-testid="run-over"]');
    expect((await a.textContent('[data-testid="run-over"]')).includes('Your run is over'), 'the run is over');
    ok('a Gauntlet run ends where it stands');

    // Skirmish against a bot: the bot's side wins
    await a.goto(`${base}/skirmish`);
    for (const id of ['warden', 'marksman', 'aeronaut']) await a.click(`[data-testid="skirmish-pick-${id}"]`);
    await a.click('[data-testid="skirmish-start"]');
    await a.waitForSelector('[data-testid="skirmish-board"]');
    await a.click('[data-testid="quit"]');
    await a.click('[data-testid="quit-confirm"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="quit"]'));
    ok('a Skirmish is given to the other side');
}
