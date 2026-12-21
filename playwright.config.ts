import { defineConfig, devices } from '@playwright/test';

/**
 * E2E-próba a compose.e2e.yaml példányán (README, „E2E-próba (Playwright)”). A hoston fut, Chromiummal.
 * Egy közös adatbázis (foglalo_test) van, ezért a próbák sorban futnak, a teljes futás alatt a tesztzárral.
 */
// Futásonként saját kimeneti mappa (trace, hibakép): egy induló futás csak a sajátját üríti, a zárra váró másikét nem.
// A munkásfolyamatok a környezeti változót öröklik, így ugyanazt a mappát látják. A --output felülírja.
process.env.E2E_OUTPUT_DIR ??= `test-results/${new Date().toISOString().replace(/[:.]/g, '-')}`;

export default defineConfig({
    testDir: 'tests/e2e',
    outputDir: process.env.E2E_OUTPUT_DIR,
    globalSetup: './tests/e2e/support/global-setup.ts',
    workers: 1,
    fullyParallel: false,
    reporter: 'list',
    use: {
        baseURL: 'http://127.0.0.1:8090',
        locale: 'hu-HU',
        timezoneId: 'Europe/Budapest',
        trace: 'retain-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
