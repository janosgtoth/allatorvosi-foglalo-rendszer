import { expect, test, type Page } from '@playwright/test';
import { pairTablet } from './support/devices';
import { guardExternalRequests } from './support/external-guard';
import {
    prepareScenario,
    type Login,
    type WaitingRoomFixture,
} from './support/prepare';

async function logIn(page: Page, account: Login): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím').fill(account.email);
    await page.getByLabel('Jelszó', { exact: true }).fill(account.password);
    await page
        .getByRole('button', { name: 'Bejelentkezés', exact: true })
        .click();
    await expect(page).toHaveURL(/\/nap$/);
}

test('négy független munkamenet: két párosított tablet és két belépett munkatárs', async ({
    browser,
    baseURL,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const contexts = await Promise.all(
        [1, 2, 3, 4].map(() => browser.newContext({ baseURL })),
    );
    const blockedRequests = contexts.map(guardExternalRequests);
    const [kiosk, display, staffA, staffB] = await Promise.all(
        contexts.map((context) => context.newPage()),
    );

    await pairTablet(kiosk, fixture.devices.kiosk, 'kiosk');
    await pairTablet(display, fixture.devices.display, 'display');

    for (const [page, account] of [
        [staffA, fixture.staff.a],
        [staffB, fixture.staff.b],
    ] as const) {
        await logIn(page, account);
        await expect(
            page.getByRole('heading', { name: 'Várólista' }),
        ).toBeVisible();
    }

    await kiosk.goto('/nap');
    await expect(kiosk).toHaveURL(/\/login$/);

    const displayState = await staffA.context().request.get('/kijelzo/allapot');
    expect(displayState.status()).toBe(401);

    expect(blockedRequests.flatMap((blocked) => blocked())).toEqual([]);
});
