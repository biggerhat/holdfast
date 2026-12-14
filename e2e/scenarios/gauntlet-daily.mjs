import { execFileSync } from 'node:child_process';
import { expect, ok } from '../lib.mjs';

export const solo = true;

// The daily run, the shop's odds, the sound switch and scouting a rival's last board.
export default async function ({ a, base, OUT }) {
    await a.goto(`${base}/gauntlet`);
    await a.waitForSelector('[data-testid="daily"]');
    const team = (await a.textContent('[data-testid="daily"]')).replace(/\s+/g, ' ');
    await a.screenshot({ path: `${OUT}/gauntlet-daily-card.png` });
    await a.click('[data-testid="daily-start"]');
    await a.waitForSelector('[data-testid="hud"]');
    expect((await a.textContent('[data-testid="daily-tag"]')).includes('Daily'), 'the run says it is the daily run');
    const commander = (await a.textContent('[data-testid="team"] li')).trim().split(/\s+/).slice(1, 2)[0];
    expect(team.includes(commander), `the run has the day's Commander (${commander})`);
    ok("the daily run starts with the day's team");

    // the odds of each tier sit by the experience bar
    await a.waitForSelector('[data-testid="shop-odds"]');
    expect((await a.textContent('[data-testid="shop-odds"]')).includes('T1 100%'), 'level 2 shops deal only tier 1');
    ok('the shop shows its odds');

    // the sound switch remembers its setting
    const sound = a.locator('[data-testid="sound"]');
    expect((await sound.getAttribute('aria-pressed')) === 'true', 'sound starts on');
    await sound.click();
    expect((await sound.getAttribute('aria-pressed')) === 'false', 'sound switches off');
    await a.reload();
    await a.waitForSelector('[data-testid="sound"]');
    expect((await a.locator('[data-testid="sound"]').getAttribute('aria-pressed')) === 'false', 'sound stays off after a reload');
    ok('the sound switch works and is remembered');

    // nothing to scout before a round has been fought; after one, every rival's board from it
    expect((await a.locator('[data-scout]').count()) === 0, 'no board to scout in round 1');
    execFileSync('php', ['e2e/seed.php', a.url().split('/').pop().split('?')[0], 'gauntlet-midrun'], {
        env: process.env,
        stdio: ['ignore', 'ignore', 'inherit'],
    });
    await a.reload();
    await a.waitForSelector('[data-testid="hud"]');
    // answer anything the round opens with (an augment, a camp), then close the shop
    for (let i = 0; i < 4; i++) {
        if (await a.locator('[data-testid="relic-dialog"]').count()) await a.click('[data-testid="skip-relic"]');
        else if (await a.locator('[data-testid="event-dialog"]').count()) await a.click('[data-event-choice="0"]');
        else break;
        await a.waitForTimeout(400);
    }
    await a.click('[data-testid="shop-done"]', { timeout: 3000 }).catch(() => {});
    const scoutable = await a.locator('[data-scout]').count();
    expect(scoutable >= 1, `rivals can be scouted (${scoutable})`);
    await a.locator('[data-scout]').first().click();
    await a.waitForSelector('[data-testid="scout-dialog"]');
    expect((await a.locator('[data-testid="scout-units"] li').count()) > 0, 'the scouted board lists its units');
    await a.screenshot({ path: `${OUT}/gauntlet-scout.png` });
    await a.keyboard.press('Escape');
    await a.waitForFunction(() => !document.querySelector('[data-testid="scout-dialog"]'));
    ok("a rival's last board can be scouted");

    // the day's board
    await a.goto(`${base}/gauntlet/leaderboard?board=today`);
    await a.waitForSelector('[data-board="today"][aria-current="page"]');
    ok('the leaderboard has a board for today');

    // on a phone
    const phone = await a
        .context()
        .browser()
        .newContext({ viewport: { width: 390, height: 800 } });
    const p = await phone.newPage();
    await p.goto(`${base}/gauntlet`);
    await p.waitForSelector('[data-testid="daily"]');
    expect(await p.evaluate(() => document.documentElement.scrollWidth <= 390), 'the start page does not scroll sideways on a phone');
    await p.screenshot({ path: `${OUT}/gauntlet-daily-phone.png` });
    await phone.close();
    ok('the daily card fits a phone');
}
