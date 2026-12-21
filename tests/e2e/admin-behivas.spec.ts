import { expect, test, type Page } from '@playwright/test';
import { pairTablet } from './support/devices';
import { guarded, takeBlockedRequests } from './support/external-guard';
import { prepareScenario, type WaitingRoomFixture } from './support/prepare';

/*
 * 06: a munkatársi profil nélküli admin a napi nézetből behív egy jegyet, és a kód megjelenik a kijelzőn.
 */

const LIVE = { timeout: 7_000 };
const LOAD = { timeout: 20_000 };
const tablet = { width: 1024, height: 768 };
const spaced = (code: string) => code.split('').join(' ');

test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

test('az admin profil nélkül behív, a kód a kijelzőn megjelenik', async ({
    browser,
    baseURL,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const [kiosk, display, admin] = await Promise.all(
        [1, 2, 3].map(async (): Promise<Page> =>
            (
                await guarded(browser.newContext({ baseURL, viewport: tablet }))
            ).newPage(),
        ),
    );

    await pairTablet(kiosk, fixture.devices.kiosk, 'kiosk');
    await pairTablet(display, fixture.devices.display, 'display');

    await admin.goto('/login');
    await admin.getByLabel('E-mail-cím').fill(fixture.admin.email);
    await admin
        .getByLabel('Jelszó', { exact: true })
        .fill(fixture.admin.password);
    await admin
        .getByRole('button', { name: 'Bejelentkezés', exact: true })
        .click();
    await expect(admin).not.toHaveURL(/\/login$/, LOAD);

    const [response] = await Promise.all([
        kiosk.waitForResponse(
            (r) =>
                r.request().method() === 'POST' &&
                new URL(r.url()).pathname === '/sorszam',
        ),
        kiosk
            .getByRole('button', { name: 'Nincs időpontom, kódot kérek' })
            .click(),
    ]);
    const { code } = (await response.json()) as { code: string };

    await admin.goto('/nap');
    await admin
        .locator('label')
        .filter({ has: admin.getByRole('radio', { name: spaced(code) }) })
        .click(LOAD);
    await admin.getByRole('button', { name: `${code} behívása` }).click();
    await expect(admin.getByRole('region', { name: 'Saját' })).toContainText(
        spaced(code),
        LIVE,
    );

    await expect
        .poll(
            async () =>
                (
                    await display
                        .locator('[aria-labelledby="kijelzo-most"] .sr-only')
                        .allTextContents()
                ).map((text) => text.replaceAll(' ', '')),
            LIVE,
        )
        .toEqual([code]);
});
