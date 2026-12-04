/**
 * Sign in to the panel through a real browser, and keep the cookies.
 *
 * Filament signs in over Livewire: a POST with a component snapshot that no curl
 * reproduction imitates honestly. This script does what a person does - type, click,
 * type the six-digit code - and writes the cookie jar to a Playwright storage state
 * file, so every panel check after it is one `requests` call and the report's
 * reproductions stay copy-pasteable.
 *
 *   docker run --rm --network vakproef-pentest -v /tmp/pw:/pw \
 *     -v "$PWD/docs/security/scripts:/scripts:ro" -w /pw \
 *     -e APP_URL=http://nginx -e ADMIN_TOTP=<base32> \
 *     mcr.microsoft.com/playwright:v1.56.0-noble \
 *     sh -c 'cp /scripts/panel_login.mjs . && node panel_login.mjs /pw/admin.json'
 */
import { createHmac } from 'node:crypto';
import { writeFileSync } from 'node:fs';
import { chromium } from 'playwright';

const BASE = process.env.APP_URL || 'http://127.0.0.1:3420';
const OUT = process.argv[2] || '/tmp/pentest-admin.json';
const EMAIL = 'admin@markmeijerman.eu';
const PASSWORD = 'admin';

function totp(secret, at = Date.now()) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const character of secret.toUpperCase().replace(/=+$/, '')) {
        bits += alphabet.indexOf(character).toString(2).padStart(5, '0');
    }
    const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(at / 1000 / 30)));
    const digest = createHmac('sha1', key).update(counter).digest();
    const offset = digest[digest.length - 1] & 0x0f;
    const code = (digest.readUInt32BE(offset) & 0x7fffffff) % 1e6;
    return String(code).padStart(6, '0');
}

const browser = await chromium.launch();
const page = await browser.newPage({ baseURL: BASE });

await page.goto('/admin/login');
await page.fill('input[id$="email"]', EMAIL);
await page.fill('input[id$="password"]', PASSWORD);
await Promise.all([page.waitForLoadState('networkidle'), page.click('button[type="submit"]')]);
console.log('after password:', page.url());

// The panel appends RequireTwoFactor, so the challenge page is next. The step must not
// be one an earlier run already spent, so wait for the next window.
await page.waitForTimeout(30000 - (Date.now() % 30000) + 1000);
await page.fill('input[name="code"]', totp(process.env.ADMIN_TOTP));
await Promise.all([
    page.waitForLoadState('networkidle'),
    page.locator('form:has(input[name="code"]) button[type="submit"]').click(),
]);
console.log('after code:', page.url());
await page.goto('/admin');
await page.waitForLoadState('networkidle');
console.log('panel:', page.url(), '|', await page.title());

const state = await page.context().storageState();
writeFileSync(OUT, JSON.stringify(state, null, 2));
console.log('cookies:', state.cookies.map((c) => c.name).join(', '));
await browser.close();
