import { expect, test, type Page } from '@playwright/test';
import { staffPage } from './atvetel04/support';
import { pairTablet } from './support/devices';
import { guarded, takeBlockedRequests } from './support/external-guard';
import { prepareScenario, type WaitingRoomFixture } from './support/prepare';

/*
 * Felhasználói döntés (2026-12-16): a rendelő orvoshoz rendelhető. Az admin felveszi a Beosztás oldalon, és alapértelmezettnek
 * állítja a Fiókok oldalon. Behíváskor a célállomás ezzel van kitöltve, és listából választható, nem szabad szöveg.
 */
test.describe.configure({ timeout: 180_000 });
test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

const LIVE = { timeout: 7_000 };
const spaced = (code: string) => code.split('').join(' ');

test('az admin rendelőt vesz fel és alapértelmezettnek állítja; az orvos behíváskor ezt látja célállomásnak', async ({
    browser,
    baseURL,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const admin = await staffPage(browser, fixture.admin);

    await admin.goto('/admin/beosztas');
    await admin.getByLabel('Új rendelő neve').fill('3. rendelő');
    await admin.getByRole('button', { name: 'Felvétel' }).click();
    await expect(
        admin.getByRole('button', { name: 'Rendelő törlése: 3. rendelő' }),
    ).toBeVisible();

    await admin.goto('/admin/fiokok');
    await admin
        .getByRole('button', { name: `${fixture.staff.a.name} szerkesztése` })
        .click();
    await admin
        .getByRole('combobox', {
            name: 'Alapértelmezett rendelő (nem kötelező)',
        })
        .click();
    await admin.getByRole('option', { name: '3. rendelő' }).click();
    await admin.getByRole('button', { name: 'Mentés', exact: true }).click();
    await expect(admin.getByRole('dialog')).toHaveCount(0);

    const kiosk: Page = await (
        await guarded(
            browser.newContext({
                baseURL,
                viewport: { width: 1024, height: 768 },
            }),
        )
    ).newPage();
    await pairTablet(kiosk, fixture.devices.kiosk, 'kiosk');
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

    const doctor = await staffPage(browser, fixture.staff.a);
    await doctor
        .locator('label')
        .filter({ has: doctor.getByRole('radio', { name: spaced(code) }) })
        .click();
    const destination = doctor.getByRole('combobox', { name: /Célállomás/ });
    await expect(destination).toHaveText('3. rendelő');

    await doctor.getByRole('button', { name: `${code} behívása` }).click();
    const own = doctor.getByRole('region', { name: 'Saját' });
    await expect(own).toContainText(spaced(code), LIVE);
    await expect(own).toContainText('3. rendelő');
});
