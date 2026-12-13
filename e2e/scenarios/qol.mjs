import { expect, ok, text } from '../lib.mjs';

export const solo = true;

export default async function ({ a, base, OUT }) {
    // phones: the site pages fit the screen
    await a.setViewportSize({ width: 390, height: 844 });
    for (const path of ['/', '/rules', '/characters', '/cards']) {
        await a.goto(base + path);
        const [w, vw] = await a.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
        // name the widest offenders, so a failure says what sticks out
        const wide =
            w <= vw
                ? ''
                : await a.evaluate((vw) => {
                      const out = [];
                      for (const el of document.body.querySelectorAll('*')) {
                          const r = el.getBoundingClientRect();
                          if (r.right > vw + 1)
                              out.push(
                                  `${el.tagName.toLowerCase()}${el.className && typeof el.className === 'string' ? '.' + el.className.split(' ')[0] : ''} ${Math.round(r.right)}`,
                              );
                      }
                      return out.slice(0, 5).join('; ');
                  }, vw);
        expect(w <= vw, `${path} does not scroll sideways on a phone (${w} vs ${vw}) ${wide}`);
    }
    ok('the site pages fit a phone screen');
    await a.setViewportSize({ width: 1280, height: 860 });

    await a.goto(base + '/holdfast');
    await a.click('text=Practice vs a bot');
    await a.waitForSelector('[data-testid="scoreboard"]');
    expect((await a.locator('[data-testid="scoreboard"] li').count()) === 2, 'the scoreboard lists both players');
    ok('a scoreboard shows both players');
    expect((await a.title()).startsWith('● Your move'), `the tab title says it is your move: ${await a.title()}`);
    ok('the tab title says it is your move');

    await a.waitForSelector('button[aria-keyshortcuts="1"]');

    // keyboard: help, finish moving, select a card, cancel
    await a.keyboard.press('?');
    await a.waitForSelector('[aria-label="Keyboard shortcuts"]');
    await a.keyboard.press('Escape');
    expect((await a.locator('[aria-label="Keyboard shortcuts"]').count()) === 0, 'Escape closes the shortcut list');
    const key = await a.evaluate(() =>
        [...document.querySelectorAll('section[aria-label="Your hand"] button[aria-keyshortcuts]')]
            .find((b) => !b.disabled)
            ?.getAttribute('aria-keyshortcuts'),
    );
    expect(key, 'there is a playable card to select');
    await a.keyboard.press(key);
    await a.waitForSelector('section[aria-label="Your hand"] button.ring-2');
    ok(`${key} selects that card`);
    await a.keyboard.press('Escape');
    expect((await a.locator('section[aria-label="Your hand"] button.ring-2').count()) === 0, 'Escape cancels the selection');

    // the discard pile opens
    await a.click('[role="button"]:has-text("Discard 0")');
    await a.waitForSelector('[data-testid="pile"]');
    await a.keyboard.press('Escape');
    ok('the discard pile opens and closes');

    // the opponent's play is shown in full
    await a.keyboard.press('e');
    await a.waitForSelector('[data-testid="card-flash"], [data-testid="recap"]', { timeout: 20000 }).catch(() => {});
    await a.waitForSelector('text=Your turn', { timeout: 20000 });
    // the bot may have attacked us on its turn: pass on any window it opened, so the action bar is back
    for (let n = 0; n < 40 && (await a.locator('[data-testid="actions"]').count()) === 0; n++) {
        const pass = a.locator('button:has-text("Pass")');
        if (await pass.count())
            await pass
                .first()
                .click({ timeout: 2000 })
                .catch(() => {});
        await a.waitForTimeout(250);
    }
    ok('end turn by key, then the bot takes its turn');
    const t = await text(a);
    expect(/Since your last turn|Bot 1/.test(t), 'the log or recap names what the bot did');
    await a.screenshot({ path: OUT + '/qol-desktop.png' });
    await a.setViewportSize({ width: 390, height: 844 });
    await a.waitForTimeout(300);
    await a.screenshot({ path: OUT + '/qol-mobile.png' });
    const [sw, iw] = await a.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
    expect(sw <= iw, `the match page does not scroll sideways on a phone (${sw} vs ${iw})`);
    const bar = await a.locator('[data-testid="actions"]').boundingBox();
    expect(bar && bar.y + bar.height <= 844 + 1, 'the action bar stays on screen on a phone');
    ok('on a phone the match page fits and the action bar is pinned in view');
}
