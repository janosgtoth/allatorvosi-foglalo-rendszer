import { expect, test, type Page } from '@playwright/test';
import { pairTablet } from './support/devices';
import { guarded, takeBlockedRequests } from './support/external-guard';
import { measureLayout } from './support/layout';
import {
    prepareScenario,
    type Login,
    type WaitingRoomFixture,
} from './support/prepare';

/*
 * 10: a napi nézet várólistája jelzi, ha nincs párosított kijelző; újrapárosítás és jelentkezés után a jelzés eltűnik.
 * A „2 percnél régebben jelentkezett” ágat a Vitest (device-status.test.ts) és a Pest (DisplayStatusTest) fedi.
 */

const LIVE = { timeout: 7_000 };
const LOAD = { timeout: 20_000 };
const tablet = { width: 1024, height: 768 };
const SHOTS = '.impeccable/review/demo-10';
const NOT_PAIRED = 'Nincs párosított kijelző.';

test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

async function logIn(page: Page, account: Login): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím').fill(account.email);
    await page.getByLabel('Jelszó', { exact: true }).fill(account.password);
    await page
        .getByRole('button', { name: 'Bejelentkezés', exact: true })
        .click();
    await expect(page).not.toHaveURL(/\/login$/, LOAD);
}

/** Kódkérés a sorszámkiadón: a várólista eseménye újraolvastatja a napi nézetet. */
async function issueOnKiosk(kiosk: Page): Promise<void> {
    await kiosk
        .getByRole('button', { name: 'Nincs időpontom, kódot kérek' })
        .click();
    await kiosk.getByRole('button', { name: 'Feljegyeztem' }).click();
}

test('a kijelző visszavonása után figyelmeztet, újrapárosítás után eltűnik', async ({
    browser,
    baseURL,
}) => {
    test.setTimeout(120_000);
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const [kiosk, display, admin, staff] = await Promise.all(
        [1, 2, 3, 4].map(async (): Promise<Page> =>
            (
                await guarded(browser.newContext({ baseURL, viewport: tablet }))
            ).newPage(),
        ),
    );
    const queue = staff.getByRole('complementary', { name: 'Várólista' });

    await pairTablet(kiosk, fixture.devices.kiosk, 'kiosk');
    await pairTablet(display, fixture.devices.display, 'display');
    await logIn(admin, fixture.admin);
    await logIn(staff, fixture.staff.a);

    await staff.goto('/nap');
    await expect(queue.getByRole('heading', { name: 'Várólista' })).toBeVisible(
        LOAD,
    );
    await expect(queue.getByText(/kijelző/)).toHaveCount(0);

    // Visszavonás az Eszközök oldalon; a következő várólista-esemény már a figyelmeztetéssel tölti újra a napot.
    await admin.goto('/admin/eszkozok');
    const displayRow = admin
        .getByRole('listitem')
        .filter({ hasText: 'Behívókijelző' });
    await displayRow
        .getByRole('button', { name: 'Hozzáférés visszavonása' })
        .click();
    await admin
        .getByRole('dialog')
        .getByRole('button', { name: 'Hozzáférés visszavonása' })
        .click();
    await expect(
        displayRow.getByRole('button', { name: 'Párosítás indítása' }),
    ).toBeVisible(LIVE);

    await issueOnKiosk(kiosk);
    const warning = queue.getByRole('status').filter({ hasText: NOT_PAIRED });
    await expect(warning).toContainText(
        'A behívott kódot a váróteremben senki nem látja.',
        LIVE,
    );

    // A szöveg 390, 768 és 1024 px-en is elfér.
    for (const viewport of [
        { width: 390, height: 844 },
        { width: 768, height: 1024 },
        tablet,
    ]) {
        await staff.setViewportSize(viewport);
        await warning.scrollIntoViewIfNeeded();
        const layout = await measureLayout(staff);
        expect(layout.overflowX, layout.overflowing.join('\n')).toBe(0);
        await queue.screenshot({
            path: `${SHOTS}/varolista-figyelmeztetes-${viewport.width}.png`,
        });
    }

    // Újrapárosítás: új kód az Eszközök oldalon, a kijelző beírja és jelentkezik.
    await displayRow
        .getByRole('button', { name: 'Párosítás indítása' })
        .click();
    const code = (
        await displayRow
            .getByText('Párosítókód')
            .locator('..')
            .locator('.sr-only')
            .textContent(LIVE)
    )?.replaceAll(' ', '');
    expect(code).toMatch(/^[A-Z0-9-]+$/);
    await pairTablet(display, code!, 'display');

    await issueOnKiosk(kiosk);
    await expect(queue.getByText(NOT_PAIRED)).toHaveCount(0, LIVE);
    await expect(queue.getByText(/kijelző/)).toHaveCount(0);
});
