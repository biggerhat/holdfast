import { expect, ok } from '../lib.mjs';

export const solo = true;

// The site header: login/register are visible, and on a phone the links fold behind a menu instead of overflowing.
export default async function ({ a, base, OUT }) {
    await a.goto(base);
    expect((await a.locator('[data-testid="nav-login"]').count()) === 1, 'Log in is in the header');
    expect((await a.locator('[data-testid="nav-register"]').count()) === 1, 'Register is in the header');
    ok('guests see Log in and Register on a desktop screen');

    const phone = await a
        .context()
        .browser()
        .newContext({ viewport: { width: 360, height: 700 } });
    const p = await phone.newPage();
    p.on('pageerror', (e) => console.log('    PAGEERROR', e.message));
    for (const path of [
        '/',
        '/play',
        '/characters/warden',
        '/holdfast',
        '/rules',
        '/cards',
        '/stats',
        '/gauntlet',
        '/gauntlet/rules',
        '/gauntlet/units',
        '/skirmish',
        '/expedition',
        '/siege',
    ]) {
        await p.goto(base + path);
        const overflow = await p.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        expect(overflow <= 0, `${path} must not scroll sideways on a phone (by ${overflow}px)`);
    }
    ok('the header and pages fit a 360px phone');

    await p.goto(base + '/holdfast');
    expect(!(await p.locator('[data-testid="nav-menu"]').count()), 'the menu starts closed');
    await p.click('[data-testid="nav-toggle"]');
    await p.waitForSelector('[data-testid="nav-menu"]');
    expect(await p.locator('[data-testid="nav-menu"] >> text=Register').isVisible(), 'Register is in the phone menu');
    expect(await p.locator('[data-testid="nav-menu"] >> text=Log in').isVisible(), 'Log in is in the phone menu');
    await p.screenshot({ path: `${OUT}/nav-phone.png` });
    ok('the phone menu opens with the links and Log in / Register');

    await p.click('[data-testid="nav-menu"] >> text=Characters');
    await p.waitForURL('**/characters');
    expect(!(await p.locator('[data-testid="nav-menu"]').count()), 'the menu closes after choosing a page');
    ok('choosing a link closes the menu');

    await p.goto(`${base}/register`);
    await p.fill('#name', 'Nav Tester');
    await p.fill('#email', `nav${Date.now()}@example.com`);
    await p.fill('#password', 'a-long-password-1');
    await p.fill('#password_confirmation', 'a-long-password-1');
    await p.click('button[type="submit"]');
    await p.waitForURL('**/dashboard');
    ok('registering works and lands on the dashboard');
    await p.click('[data-testid="public-profile"]');
    await p.waitForSelector('[data-testid="player-page"]');
    expect((await p.textContent('[data-testid="player-rating"]')).trim() === '1000', 'a new player starts at 1000');
    ok('the public profile opens, with the starting rating');
    await p.goto(base);
    await p.click('[data-testid="nav-toggle"]');
    expect(await p.locator('[data-testid="nav-menu"] >> text=Log out').isVisible(), 'signed in: Log out is in the menu');
    await p.click('[data-testid="nav-menu"] >> text=Log out');
    await p.waitForSelector('[data-testid="nav-menu"] >> text=Log in', { timeout: 6000 });
    ok('Log out returns to the guest menu');
    await phone.close();
}
