import { defineConfig } from '@playwright/test';

/** Needs a running site with the seeded players, its queue and its socket server. See the README. */
export default defineConfig({
    testDir: 'tests/browser',
    timeout: 60_000,
    expect: { timeout: 10_000 },
    forbidOnly: !!process.env.CI,
    use: { baseURL: process.env.SITE ?? 'http://localhost:8000', trace: 'retain-on-failure' },
});
