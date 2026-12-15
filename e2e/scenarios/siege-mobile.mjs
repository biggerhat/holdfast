import { expect, ok } from '../lib.mjs';

export const solo = true;

// Siege on a phone (390 wide): build from a bottom sheet with no scrolling, zoom the board, put a barricade on an edge, read the enemy's
// plans, send the wave from the bar at the bottom and watch it. Nothing may scroll sideways, and the sheet must never sit under the bar.
export default async function ({ a, base, OUT }) {
    await a.setViewportSize({ width: 390, height: 844 });
    await a.goto(base + '/siege');
    await a.click('[data-testid="siege-champion-marksman"]');
    await a.click('[data-testid="siege-begin"]');
    await a.waitForSelector('[data-testid="siege-board"]');

    const box = async (sel) => a.locator(sel).first().boundingBox();
    const inView = async (sel, what) => {
        const b = await box(sel);
        expect(b !== null && b.y >= 0 && b.y + b.height <= 844 + 1, `${what} is on screen without scrolling (${JSON.stringify(b)})`);
        return b;
    };
    const noSideways = async (what) => {
        const [sw, iw] = await a.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
        expect(sw <= iw + 1, `${what} scrolls sideways (${sw} vs ${iw})`);
    };

    await inView('[data-testid="siege-bar"]', 'the bottom bar');
    expect(!(await a.locator('[data-testid="siege-tile"]').isVisible()), 'no sheet until something is picked');
    const hud = await box('[data-testid="siege-hud"]');
    await a.evaluate(() => window.scrollTo(0, 300));
    await a.waitForTimeout(150);
    const hudScrolled = await box('[data-testid="siege-hud"]');
    const header = await a.evaluate(() => document.querySelector('header').getBoundingClientRect().height);
    expect(Math.abs(hudScrolled.y - header) <= 3 && hud.y > hudScrolled.y, 'the lives and gold stay under the site header while the page scrolls');
    await a.evaluate(() => window.scrollTo(0, 0));
    ok('the bar and the top strip are there; no sheet until a tile is picked');

    // pick a tile: the build choices come up over the page's foot, above the bar, with no scrolling
    await a.click('[data-hex="1,0"]');
    await a.click('[data-testid="siege-place"]');
    await a.waitForSelector('[data-testid="siege-champion"]');
    await a.click('[data-hex="2,0"]');
    const sheet = await inView('[data-testid="siege-tile"]', 'the build sheet');
    const bar = await box('[data-testid="siege-bar"]');
    expect(sheet.y + sheet.height <= bar.y + 1, 'the sheet sits above the bar, not under it');
    await inView('[data-testid="siege-build-tower"]', 'the Tower button');
    await a.screenshot({ path: OUT + '/siege-mobile-1-sheet.png' });
    await a.click('[data-testid="siege-build-tower"]');
    await a.waitForSelector('[data-structure="tower"]');
    await a.click('[data-testid="siege-sheet-close"]');
    expect(!(await a.locator('[data-testid="siege-tile"]').isVisible()), 'the sheet closes');
    ok('a tile is picked and built on from the sheet, with no scrolling');

    // zoom: the buttons zoom in and back out, and a drag on the zoomed board pans rather than picks
    const view = () => a.locator('[data-testid="siege-board"]').getAttribute('viewBox');
    const whole = (await view()).split(' ').map(Number);
    await a.click('[data-testid="siege-zoom-in"]');
    await a.click('[data-testid="siege-zoom-in"]');
    const zoomed = (await view()).split(' ').map(Number);
    expect(zoomed[2] < whole[2] * 0.6, 'zooming in shows less of the board');
    const b = await box('[data-testid="siege-board"]');
    await a.mouse.move(b.x + b.width / 2, b.y + b.height / 2);
    await a.mouse.down();
    await a.mouse.move(b.x + b.width / 2 + 90, b.y + b.height / 2 + 40, { steps: 6 });
    await a.mouse.up();
    const panned = (await view()).split(' ').map(Number);
    expect(panned[0] !== zoomed[0] || panned[1] !== zoomed[1], 'dragging pans the zoomed board');
    expect(!(await a.locator('[data-testid="siege-tile"]').isVisible()), 'a drag does not pick a tile');
    await a.screenshot({ path: OUT + '/siege-mobile-2-zoomed.png' });
    await a.click('[data-testid="siege-zoom-reset"]');
    expect((await view()) === whole.join(' ') || Math.abs((await view()).split(' ').map(Number)[2] - whole[2]) < 1, 'the whole board comes back');
    ok('the board zooms and pans without picking tiles by accident');

    // a barricade: Barricade zooms to the tile and its edges are big enough to tap
    await a.click('[data-hex="3,0"]');
    await a.click('[data-testid="siege-wall-pick"]');
    const afterPick = (await view()).split(' ').map(Number);
    expect(afterPick[2] < whole[2], 'picking where the barricade goes zooms in on the tile');
    await a.click('[data-edge="3,0|4,-1"]');
    await a.click('[data-testid="siege-wall-build"]');
    await a.waitForSelector('[data-barricade="3,0|4,-1"]');
    await a.screenshot({ path: OUT + '/siege-mobile-3-wall.png' });
    await a.click('[data-testid="siege-sheet-close"]');
    await a.click('[data-testid="siege-zoom-reset"]');
    ok('a barricade goes on an edge by touch');

    // what the enemy has in mind
    await a.click('[data-testid="siege-overlay-routes"]');
    await a.waitForSelector('[data-testid="siege-routes"]', { state: 'attached' });
    await a.click('[data-testid="siege-overlay-cost"]');
    await a.waitForSelector('[data-testid="siege-heat"]', { state: 'attached' });
    await a.screenshot({ path: OUT + '/siege-mobile-4-cost.png' });
    await a.click('[data-testid="siege-overlay-off"]');
    await noSideways('the Siege page');
    ok('the enemy-plans overlay (routes, cost map) shows and hides');

    // send it from the bar and watch from the bar
    await a.click('[data-testid="siege-start-bar"]');
    await a.waitForSelector('[data-testid="siege-skip-bar"]');
    await a.waitForSelector('[data-testid="siege-enemy"]', { timeout: 8000 });
    await a.screenshot({ path: OUT + '/siege-mobile-5-wave.png' });
    await a.click('[data-testid="siege-skip-bar"]');
    await a.waitForSelector('[data-testid="siege-report"]');
    await noSideways('the Siege page after a wave');
    ok('the wave is sent from the bottom bar, watched and skipped from it');
}
