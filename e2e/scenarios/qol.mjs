import { expect, ok, text } from '../lib.mjs';

export const solo = true;

export default async function ({ a, base, OUT }) {
    // phones: the site pages fit the screen
    await a.setViewportSize({ width: 390, height: 844 });
    for (const path of ['/', '/rules', '/characters', '/cards']) {
        await a.goto(base + path);
        const [w, vw] = await a.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
        expect(w <= vw, `${path} does not scroll sideways on a phone (${w} vs ${vw})`);
    }
    ok('the site pages fit a phone screen');
    await a.setViewportSize({ width: 1280, height: 860 });

    await a.goto(base);
    await a.click('text=Practice vs a bot');
    await a.waitForSelector('[data-testid="scoreboard"]');
    expect((await a.locator('[data-testid="scoreboard"] li').count()) === 2, 'the scoreboard lists both players');
    ok('a scoreboard shows both players');
    expect((await a.title()).startsWith('● Your move'), `the tab title says it is your move: ${await a.title()}`);
    ok('the tab title says it is your move');

    // hover zoom shows the full card
    await a.waitForSelector('button[aria-keyshortcuts="1"]');
    await a.mouse.move(100, 700);
    await a.hover('button[aria-keyshortcuts="1"]', { force: true });
    await a.waitForSelector('[data-testid="card-zoom"]');
    ok('hovering a card shows it enlarged');
    await a.mouse.move(5, 5);

    // keyboard: help, finish moving, select a card, cancel
    await a.keyboard.press('?');
    await a.waitForSelector('[aria-label="Keyboard shortcuts"]');
    await a.keyboard.press('Escape');
    expect((await a.locator('[aria-label="Keyboard shortcuts"]').count()) === 0, 'Escape closes the shortcut list');
    await a.keyboard.press('d');
    await a.waitForSelector('text=Play cards, then end your turn.');
    ok('D finishes the Move phase');
    const key = await a.evaluate(() => [...document.querySelectorAll('section[aria-label="Your hand"] button[aria-keyshortcuts]')].find((b) => !b.disabled)?.getAttribute('aria-keyshortcuts'));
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
