/**
 * The pentest browser journey is evidence, not CI: it runs against the pentest stack
 * (docs/security/scripts/stack.sh up) and against nothing else. Everything it needs from
 * the application is a URL and the demo admin's second factor.
 *
 * In its own folder for that reason: `make e2e` walks tests/e2e/*.spec.ts, and a spec
 * that needs another stack must not be in that walk.
 */
import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: '.',
    timeout: 240_000,
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    use: {
        baseURL: process.env.APP_URL ?? 'http://nginx',
        locale: 'nl-NL',
        trace: 'retain-on-failure',
    },
});
