import { expect, ok } from '../lib.mjs';

// Ada builds a Barricade: pick her tile, see the tile marked and its neighbours lit, click one, and both players see the wall.
export default async function ({ a, b, OUT }) {
    await a.reload(); // the first page the browser loaded was the create form: reload for this game's data
    await a.waitForSelector('svg[aria-label="Game board"]');
    // Inertia 3 sends the first page as JSON in a <script data-page> tag (Inertia 2 put it in #app's data-page attribute)
    const page = await a.evaluate(() => JSON.parse(document.querySelector('script[data-page]').textContent));
    const owned = page.props.game.match.mine.owned;
    expect(owned.length > 0, 'the server tells Ada which tiles she holds');
    ok('the board knows which tiles Ada holds during a normal turn');

    await a.click('[data-testid="build-barricade"]');
    await a.waitForSelector('[data-testid="task-bar"]:has-text("neighbour")', { timeout: 4000 });
    await a.click('[data-champion="1"]'); // she stands on her only tile, and the token is in the way of the click
    await a.waitForSelector('[data-testid="task-bar"]:has-text("Now click the neighbouring tile")', { timeout: 4000 });
    ok('after picking her tile, the hint asks for the neighbour the wall faces');

    // the neighbours of her tile that are on the board
    const [q, r] = owned[0].split(',').map(Number);
    const keys = await a.$$eval('[data-hex]', (els) => els.map((e) => e.getAttribute('data-hex')));
    const faces = [
        [1, 0],
        [-1, 0],
        [0, 1],
        [0, -1],
        [1, -1],
        [-1, 1],
    ]
        .map(([dq, dr]) => `${q + dq},${r + dr}`)
        .filter((k) => keys.includes(k));
    expect(faces.length > 0, 'her tile has a neighbour on the board');
    expect((await a.locator(`[data-hex="${faces[0]}"] polygon[fill="#f59e0b"]`).count()) > 0, 'a neighbour it can face is highlighted');
    ok('the neighbours a wall can face are highlighted');
    await a.screenshot({ path: `${OUT}/barricade.png` });

    const before = await a.locator('[data-testid="walls"] [data-wall]').count();
    await a.click(`[data-hex="${faces[0]}"]`);
    await a.waitForFunction((n) => document.querySelectorAll('[data-testid="walls"] [data-wall]').length > n, before, { timeout: 6000 });
    ok('the wall appears on the board');
    await b.waitForFunction((n) => document.querySelectorAll('[data-testid="walls"] [data-wall]').length > n, before, { timeout: 6000 });
    ok('Bo sees it too, over Reverb');
    expect((await a.locator('[data-testid="build-barricade"]').count()) === 0, 'she has used her build for the turn');
    ok('only one build per turn');
}
