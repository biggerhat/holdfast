import { expect, fitsPhone, ok, text } from '../lib.mjs';

export const solo = true;

export default async function ({ a, base, OUT }) {
    await a.goto(`${base}/games/new`);
    await a.fill('input', 'Ada');
    await a.check('[data-testid="deploy-choice"]');
    await a.click('text=Create game');
    await a.waitForSelector('text=Waiting for players');
    await a.click('[data-testid="add-bot"]');
    await a.waitForSelector('[data-testid="bot-badge"]');
    await a.click('text=Start match');

    await a.waitForSelector('[data-testid="deploy"]');
    await fitsPhone(a, 'the deployment board');
    ok('starting a match with deployment on shows the choose-your-tile board');
    await a.waitForSelector('text=Your pick');
    await a.screenshot({ path: OUT + '/d1-deploy.png' });

    // a tile in the middle of the board is refused
    await a.click('[data-hex="0,0"]');
    await a.waitForSelector('text=Pick one of the lit edge tiles');
    ok('a middle tile is refused with an explanation');

    // take an edge tile that is not lit by the bot's choice: try the corner, else its neighbours
    const corners = ['3,0', '0,3', '-3,0', '0,-3', '3,-3', '-3,3'];
    for (const c of corners) {
        await a.click(`[data-hex="${c}"]`);
        await a.waitForTimeout(700);
        if (!(await a.locator('[data-testid="deploy"]').count())) break;
    }
    await a.waitForSelector('section[aria-label="Your hand"]', { timeout: 10000 });
    ok('after choosing, the match begins');
    const t = await text(a);
    expect(/Turn order drawn/.test(t), 'the log says the turn order was drawn');
    ok('the log records the drawn turn order');
}
