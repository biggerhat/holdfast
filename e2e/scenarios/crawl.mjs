import { expect, ok } from '../lib.mjs';

export const solo = true;

// Follow every link from the front door (plus a Skirmish and an Expedition under way, and the signed-in pages) and check
// each page: it loads, nothing it asks for fails, nothing throws, it has a title and one h1, and it fits a phone.
export default async function ({ a, base }) {
    await a.goto(base + '/skirmish');
    for (const id of ['warden', 'marksman', 'aeronaut']) await a.click(`[data-testid="skirmish-pick-${id}"]`);
    await a.click('[data-testid="skirmish-start"]');
    await a.waitForSelector('[data-testid="skirmish-board"]');
    const skirmish = new URL(a.url()).pathname;
    await a.goto(base + '/expedition');
    await a.click('[data-testid="exp-pick-shade"]');
    await a.click('[data-testid="exp-start"]');
    await a.waitForSelector('[data-testid="exp-map"]');
    const expedition = new URL(a.url()).pathname;

    const problems = [];
    const visit = async (path) => {
        const errors = [];
        // "Failed to load resource" carries no address: our own failures are caught by status below, and an outside one
        // (the font host, unreachable offline) is not the page's fault
        const onConsole = (m) =>
            m.type() === 'error' && !m.text().startsWith('Failed to load resource') && errors.push(`console: ${m.text().slice(0, 140)}`);
        const onError = (e) => errors.push(`error: ${e.message.slice(0, 140)}`);
        const onResponse = (r) => r.status() >= 400 && r.url().startsWith(base) && errors.push(`${r.status()} ${r.url().replace(base, '')}`);
        a.on('console', onConsole);
        a.on('pageerror', onError);
        a.on('response', onResponse);
        await a.goto(base + path);
        await a.waitForTimeout(250);
        const info = await a.evaluate(() => ({
            title: document.title,
            h1: document.querySelectorAll('h1').length,
            links: [...document.querySelectorAll('a[href]')].map((e) => e.getAttribute('href')),
        }));
        await a.setViewportSize({ width: 390, height: 844 });
        const over = await a.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        await a.setViewportSize({ width: 1280, height: 860 });
        a.off('console', onConsole);
        a.off('pageerror', onError);
        a.off('response', onResponse);
        if (!info.title.includes('Holdfast')) errors.push(`title "${info.title}"`);
        if (info.h1 !== 1) errors.push(`${info.h1} h1`);
        if (over > 0) errors.push(`scrolls sideways on a phone by ${over}px`);
        for (const e of errors) problems.push(`${path}: ${e}`);
        return info.links;
    };

    const seen = new Set();
    const kinds = new Set();
    const queue = ['/', skirmish, expedition, '/no-such-page-at-all'];
    let count = 0;
    while (queue.length && count < 80) {
        const path = queue.shift();
        if (seen.has(path)) continue;
        seen.add(path);
        // one page of each kind is enough (a uuid, a player id)
        const kind = path.replace(/[0-9a-f-]{36}/g, ':id').replace(/\/players\/\d+/, '/players/:id');
        if (kinds.has(kind)) continue;
        kinds.add(kind);
        count++;
        const links = await visit(path);
        for (const href of links) {
            if (!href || href.startsWith('#') || href.startsWith('mailto:')) continue;
            const u = new URL(href, base + path);
            if (u.origin === base && !/logout|\/print$|\.(png|svg|webp|ico)$/.test(u.pathname)) queue.push(u.pathname);
        }
    }
    // the missing page is meant to 404: only its own status may be an error
    const expected = (p) => p.startsWith('/no-such-page-at-all: 404 /no-such-page-at-all');
    const real = problems.filter((p) => !expected(p) && !(p.startsWith('/no-such-page-at-all: console:') && p.includes('404')));
    expect(real.length === 0, `problems:\n      ${real.join('\n      ')}`);
    ok(`${count} pages load cleanly, each with a title and one h1, and fit a phone`);
}
