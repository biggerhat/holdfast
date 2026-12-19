import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import { createRequire } from 'node:module';
import { expect, ok } from '../lib.mjs';

export const solo = true;

// The admin section: invisible to everyone else, opened with `php artisan holdfast:admin <email>`, every page renders (no serious axe
// findings, no sideways scroll, one h1), and the banner, the suspension and the audit trail work end to end.
const register = async (page, base, name, email) => {
    await page.goto(`${base}/register`);
    await page.fill('#name', name);
    await page.fill('#email', email);
    await page.fill('#password', 'a-long-password-1');
    await page.fill('#password_confirmation', 'a-long-password-1');
    await page.click('button[type="submit"]');
    await page.waitForURL('**/dashboard');
};

export default async function ({ a, b, base, OUT }) {
    const email = `boss${Date.now()}@example.com`;
    await register(a, base, 'Boss', email);
    const denied = await a.goto(`${base}/admin`);
    expect(denied.status() === 404, '/admin is a 404 for an ordinary account');
    expect((await a.locator('[data-testid="nav-admin"]').count()) === 0, 'no Admin link for an ordinary account');
    ok('an ordinary account cannot see the admin section');

    const out = execFileSync('php', ['artisan', 'holdfast:admin', email], { env: process.env }).toString();
    expect(out.includes('is now an administrator'), `the command grants admin: ${out}`);
    await a.goto(base);
    await a.waitForSelector('[data-testid="nav-admin"]');
    ok('`holdfast:admin <email>` makes the account an administrator, and the header shows Admin');

    const axe = fs.readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8');
    const failures = [];
    for (const [label, width, height] of [
        ['phone', 390, 844],
        ['desktop', 1280, 860],
    ]) {
        await a.setViewportSize({ width, height });
        for (const path of ['/admin', '/admin/games', '/admin/users', '/admin/system', '/admin/logs', '/admin/audit']) {
            await a.goto(base + path);
            await a.waitForLoadState('networkidle');
            const h1 = await a.locator('h1').count();
            if (h1 !== 1) failures.push(`${label} ${path}: ${h1} h1`);
            await a.addScriptTag({ content: axe });
            const result = await a.evaluate(() => axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } }));
            for (const v of result.violations)
                if (['serious', 'critical'].includes(v.impact))
                    failures.push(`${label} ${path}: ${v.id} (${v.nodes.length}) ${v.nodes[0].target.join(' ')}`);
            const [w, vw] = await a.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
            if (w > vw) failures.push(`${label} ${path}: scrolls sideways (${w} vs ${vw})`);
            await a.screenshot({ path: `${OUT}/admin-${label}-${path.replace(/\W+/g, '_')}.png` });
        }
    }
    await a.setViewportSize({ width: 1280, height: 860 });
    expect(failures.length === 0, failures.slice(0, 10).join(' | '));
    ok('every admin page has one h1, no serious accessibility findings and fits a phone');

    // a site banner, seen by a guest
    await a.goto(`${base}/admin/system`);
    await a.fill('[data-testid="banner-message"]', 'Back in five minutes');
    await a.check('[data-testid="banner-enabled"]');
    await a.click('[data-testid="banner-save"]');
    await a.waitForSelector('[data-testid="admin-flash"]');
    await b.goto(base);
    await b.waitForSelector('[data-testid="announcement"]');
    expect((await b.textContent('[data-testid="announcement"]')).includes('Back in five minutes'), 'the guest sees the banner');
    ok('a banner posted from System shows to every visitor');

    // suspend another account: signed out at once
    const victim = `vic${Date.now()}@example.com`;
    await register(b, base, 'Victim', victim);
    await a.goto(`${base}/admin/users?q=${encodeURIComponent(victim)}`);
    await a.click('[data-testid="users"] a');
    await a.click('[data-testid="user-suspend"]');
    await a.click('[data-testid="user-suspend-yes"]');
    await a.waitForSelector('[data-testid="admin-flash"]');
    await b.goto(`${base}/dashboard`);
    await b.waitForURL('**/login');
    ok('a suspended account is signed out at its next request');

    await a.goto(`${base}/admin/audit`);
    const audit = await a.textContent('[data-testid="audit"]');
    expect(audit.includes('Suspended Victim') && audit.includes('Admin granted to Boss'), 'the audit trail lists both');
    ok('the audit trail records the grant and the suspension');
}
