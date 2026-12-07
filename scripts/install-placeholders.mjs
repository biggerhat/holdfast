// Copies placeholder art from resources/art-templates into resources/art, only where no file exists yet. Run: npm run art:placeholders
// Tokens and emblems are left out on purpose: the drawn ones take each player's colour, a fixed picture cannot.
import { copyFileSync, existsSync, mkdirSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';

const root = new URL('..', import.meta.url).pathname;
const from = join(root, 'resources/art-templates');
const to = join(root, 'resources/art');
let n = 0;
(function walk(dir) {
    for (const f of readdirSync(dir)) {
        const p = join(dir, f);
        if (statSync(p).isDirectory()) walk(p);
        else if (/\.svg$/.test(f) && !/^(token|emblem)\./.test(f)) {
            const rel = relative(from, p);
            const base = rel.replace(/\.[a-z0-9]+$/, '');
            const taken = ['svg', 'png', 'webp', 'jpg', 'jpeg', 'avif'].some((e) => existsSync(join(to, `${base}.${e}`)));
            if (!taken) {
                mkdirSync(dirname(join(to, rel)), { recursive: true });
                copyFileSync(p, join(to, rel));
                n++;
            }
        }
    }
})(from);
console.log(`Installed ${n} placeholder file(s) into resources/art`);
