import { expect, ok } from '../lib.mjs';

export const solo = true;

// The site as a whole: the front door leads with the world and the cast, every game has a card and a strip of its own,
// and each Champion has a profile with their part in every game.
export default async function ({ a, base, OUT }) {
    await a.goto(base + '/');
    await a.waitForSelector('[data-testid="hero"]');
    expect((await a.locator('[data-testid^="cast-"]').count()) === 8, 'the cast of eight is on the front door');
    for (const g of ['holdfast', 'gauntlet', 'skirmish', 'expedition', 'siege']) {
        expect((await a.locator(`[data-testid="game-${g}"]`).count()) === 1, `${g} has a card on the front door`);
    }
    expect((await a.locator('[data-testid="news"] li').count()) >= 1, 'the latest updates are shown');
    expect(!(await a.locator('[data-testid="game-bar"]').count()), 'the front door belongs to no game');
    await a.screenshot({ path: OUT + '/site-home.png', fullPage: true });
    ok('the front door: world, cast, five games and the news');

    await a.click('[data-testid="cast-graviton"]');
    await a.waitForSelector('[data-testid="character"]');
    expect((await a.innerText('[data-testid="character-name"]')).toLowerCase().includes('graviton'), 'the Graviton profile opens');
    for (const g of ['holdfast', 'gauntlet', 'skirmish', 'siege']) {
        expect((await a.locator(`[data-testid="role-${g}"]`).count()) === 1, `the profile shows their part in ${g}`);
    }
    await a.screenshot({ path: OUT + '/site-character.png', fullPage: true });
    await a.click('[data-testid="character-next"]');
    await a.waitForFunction(() => !document.querySelector('[data-testid="character-name"]')?.textContent?.toLowerCase().includes('graviton'));
    ok('a Champion profile shows them in every game, and leads on to the next');

    await a.goto(base + '/play');
    expect((await a.locator('[data-testid^="play-"]').count()) === 5, 'the Games page lists all five');
    await a.click('[data-testid="play-gauntlet"] a');
    await a.waitForSelector('[data-testid="game-bar-gauntlet"]');
    expect((await a.innerText('[data-testid="nav-play"]')).toLowerCase().includes('gauntlet'), 'the Play button follows the game you are in');
    await a.goto(base + '/rules');
    await a.waitForSelector('[data-testid="game-bar-holdfast"]');
    ok("each game's pages carry its own strip and Play button");
}
