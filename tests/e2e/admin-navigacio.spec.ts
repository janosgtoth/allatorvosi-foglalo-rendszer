import { test, type Page } from '@playwright/test';
import { expect, staffPage } from './atvetel04/support';
import { prepareScenario, type WaitingRoomFixture } from './support/prepare';

/*
 * Demó-visszajelzés 02: belépés után cím beírása nélkül, kattintással mindenhova el lehet jutni.
 * Az admin a napi nézetből az Admin linken át minden admin fület elér, és onnan vissza; az orvosnál nincs Admin link.
 */
test.describe.configure({ timeout: 180_000 });

const ADMIN_TABS = [
    ['Össznézet', /\/admin\/osszesites$/],
    ['Szolgáltatások', /\/admin\/szolgaltatasok$/],
    ['Beosztás', /\/admin\/beosztas$/],
    ['Eszközök', /\/admin\/eszkozok$/],
    ['Levélhibák', /\/admin\/levelhibak$/],
    ['Fiókok', /\/admin\/fiokok$/],
] as const;

const adminNav = (page: Page) =>
    page.getByRole('navigation', { name: 'Admin' });

/** A sáv felhasználói menüjéből választ (a gomb neve a felhasználó neve, ezért a menüjelölőre szűrünk). */
async function userMenu(page: Page, item: 'Beállítások' | 'Kijelentkezés') {
    await page.getByRole('banner').locator('[aria-haspopup="menu"]').click();
    await page.getByRole('menuitem', { name: item }).click();
}

/** Beállítások (profil, biztonság) a menüből, majd vissza a napi nézetre. */
async function settingsRoundTrip(page: Page, password: string) {
    await userMenu(page, 'Beállítások');
    await expect(page).toHaveURL(/\/settings\/profile$/);
    await page.getByRole('link', { name: 'Biztonság' }).click();

    // A biztonsági oldal friss jelszó-megerősítést kérhet.
    const confirm = page.getByRole('button', { name: /megerősítés/i });
    await expect(
        confirm.or(page.getByRole('heading', { name: 'Jelszó módosítása' })),
    ).toBeVisible();

    if (await confirm.isVisible()) {
        await page.getByLabel('Jelszó', { exact: true }).fill(password);
        await confirm.click();
    }

    await expect(page).toHaveURL(/\/settings\/security$/);
    await page.getByRole('link', { name: 'Napi nézet' }).click();
    await expect(page).toHaveURL(/\/nap$/);
}

test('Az admin kattintással eléri az admin füleket, a QR-matricát, a beállításokat, és visszatér', async ({
    browser,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const page = await staffPage(browser, fixture.admin);

    await page.getByRole('banner').getByRole('link', { name: 'Admin' }).click();
    await expect(page).toHaveURL(/\/admin\/osszesites$/);

    for (const [label, url] of ADMIN_TABS) {
        await adminNav(page).getByRole('link', { name: label }).click();
        await expect(page).toHaveURL(url);
        await expect(
            adminNav(page).getByRole('link', { name: label }),
        ).toHaveAttribute('aria-current', 'page');
    }

    await adminNav(page).getByRole('link', { name: 'Eszközök' }).click();
    await page.getByRole('link', { name: 'Ajtómatrica nyomtatása' }).click();
    await expect(page).toHaveURL(/\/admin\/eszkozok\/qr-matrica$/);

    await adminNav(page).getByRole('link', { name: 'Napi nézet' }).click();
    await expect(page).toHaveURL(/\/nap$/);

    await settingsRoundTrip(page, fixture.admin.password);

    // Az új elemmel a sáv vezérlői sem 390, sem 1024 px-en nem lógnak ki, és mind legalább 48 px-esek.
    // (Csak a sáv: a napi rács 390 px-es mérete nem e jegy tárgya, az ATVETEL 06 768 és 1024 px-en méri.)
    for (const viewport of [
        { width: 1024, height: 768 },
        { width: 390, height: 844 },
    ]) {
        await page.setViewportSize(viewport);
        await page.screenshot({
            path: `.impeccable/review/demo-02/admin-nap-${viewport.width}.png`,
        });

        for (const control of await page
            .getByRole('banner')
            .locator('a[href], button')
            .all()) {
            const box = (await control.boundingBox())!;
            const where = `${viewport.width} px: ${(await control.getAttribute('aria-label')) ?? (await control.innerText())}`;
            expect
                .soft(box.x + box.width, where)
                .toBeLessThanOrEqual(viewport.width);
            expect.soft(box.height, where).toBeGreaterThanOrEqual(48);
        }
    }

    // 390 px-en is kattintható.
    await page.getByRole('banner').getByRole('link', { name: 'Admin' }).click();
    await expect(page).toHaveURL(/\/admin\/osszesites$/);
    // A sáv logója (keskenyen csak a kereszt) is a napi nézetre visz (felhasználói visszajelzés, 2026-12-16).
    await page
        .getByRole('banner')
        .getByRole('link', { name: 'Minta Rendelő – Napi nézet' })
        .click();
    await expect(page).toHaveURL(/\/nap$/);

    await userMenu(page, 'Kijelentkezés');
    await expect(page).not.toHaveURL(/\/nap$/);
    await page.goto('/nap');
    await expect(page).toHaveURL(/\/login$/);
});

test('Az orvosnál nincs Admin link; a beállításokból visszatér', async ({
    browser,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const page = await staffPage(browser, fixture.staff.a);

    await expect(page.getByRole('link', { name: 'Admin' })).toHaveCount(0);

    await settingsRoundTrip(page, fixture.staff.a.password);
    await expect(page.getByRole('link', { name: 'Admin' })).toHaveCount(0);

    await userMenu(page, 'Kijelentkezés');
    await page.goto('/nap');
    await expect(page).toHaveURL(/\/login$/);
});
