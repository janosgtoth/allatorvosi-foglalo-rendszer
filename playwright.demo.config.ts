import { defineConfig, devices } from '@playwright/test';

/**
 * A bemutatópéldány forgatókönyve (tests/demo, README „Demó Railway-en”). Nem az E2E-példányon fut: nincs
 * globalSetup és tesztzár, mert a demó saját adatbázisát használja. Cél: DEMO_URL (alapból a helyi foglalo-demo).
 */
export default defineConfig({
    testDir: 'tests/demo',
    outputDir: 'test-results/demo',
    workers: 1,
    reporter: 'list',
    use: { trace: 'retain-on-failure' },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
