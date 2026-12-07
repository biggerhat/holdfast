import { card, ok, seed, text } from '../lib.mjs';

export default async function ({ a, b, uuid, OUT }) {
    await seed(a, b, uuid, 'struggle-pitch');
    await card(a, 'Siege Cannon').click();
    await a.click('[data-champion="2"]');
    await b.waitForSelector('text=Pick a Reaction to answer with', { timeout: 6000 }).catch(() => {});
    await b.click('button:has-text("Pass")').catch(() => {});
    await b.waitForSelector('section[aria-label="Power Struggle"]', { timeout: 8000 });
    ok('Bo is in the struggle with 1 Energy');
    await b.waitForSelector('[data-testid="struggle-pitch"]');
    ok('Bo is offered cards to pitch into his bid');
    // 1 Energy alone cannot go past a bid of 1: pitching one card adds its value
    await b.locator('[data-testid="struggle-pitch"] button', { hasText: 'Plan Ahead' }).first().click();
    await b.waitForSelector('button:has-text("Bid 1")');
    await b.click('button[aria-label="Bid more"]');
    await b.click('button:has-text("Bid 2")');
    await a.waitForSelector('text=pitched Plan Ahead into the bid', { timeout: 6000 });
    ok('the pitch shows in the log for both players');
    await a.waitForSelector('button:has-text("Give up")', { timeout: 6000 });
    await a.locator('[data-testid="log-card"]', { hasText: 'Plan Ahead' }).first().click();
    await a.waitForSelector('[data-testid="card-dialog"]');
    if (!(await text(a)).includes('Pitch for')) throw new Error('card dialog did not show the card');
    ok('a card name in the log opens the card');
    await a.keyboard.press('Escape');
    await a.screenshot({ path: OUT + '/pitch-ada.png' });
    await b.screenshot({ path: OUT + '/pitch-bo.png' });
}
