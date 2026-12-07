import { expect, ok, text } from '../lib.mjs';

export const solo = true;

export default async function ({ a, base, OUT }) {
    await a.goto(`${base}/games/new`);
    await a.fill('input', 'Ada');
    await a.click('text=Create game');
    await a.waitForSelector('text=Waiting for players');
    expect(await a.locator('button:has-text("Start match")').isDisabled(), 'cannot start alone');
    ok('cannot start with one player');

    await a.click('[data-testid="add-bot"]');
    await a.waitForSelector('[data-testid="bot-badge"]');
    ok('a bot took the second seat');
    await a.screenshot({ path: OUT + '/b1-lobby.png' });
    expect(await a.locator('[data-testid="add-bot"]').isDisabled(), 'no seat left for another bot');
    ok('the table is full, so Add a bot is locked');

    // pick the bot's loadout as host
    const botRow = a.locator('li', { has: a.locator('[data-testid="bot-badge"]') });
    await botRow.locator('select').nth(0).selectOption('shade');
    await a.waitForFunction(() => /Infiltrator/.test(document.body.innerText));
    ok('host chose the bot a Shade');

    await a.click('text=Start match');
    await a.waitForSelector('svg[aria-label="Game board"]');
    await a.waitForSelector('section[aria-label="Your hand"]');
    expect(!(await text(a)).includes('Waiting for Bot'), 'it should be our move first');

    // finish our turn; the bot plays its whole turn at once and the move comes straight back
    await a.click('button:has-text("Done moving")');
    await a.click('button:has-text("End turn")');
    // the bot may attack us on its way past: answer any window it opens until the move comes back
    for (let n = 0; n < 400 && !/Round 2/.test(await text(a)); n++) {
        const pass = a.locator('button:has-text("Pass")');
        if (await pass.count())
            await pass
                .first()
                .click({ timeout: 2000 })
                .catch(() => {});
        await a.waitForTimeout(200);
    }
    expect(/Round 2/.test(await text(a)), 'round 2 should have started');
    await a.waitForSelector('text=Your turn');
    const log = await text(a);
    expect(/Bot 1's turn \(round 1\)/.test(log), "the bot's turn is in the log: " + log.slice(-400));
    ok("the bot took its turn instantly; it's Ada's move in round 2 and the log shows it");
    await a.screenshot({ path: OUT + '/b2-after-bot.png' });
}
