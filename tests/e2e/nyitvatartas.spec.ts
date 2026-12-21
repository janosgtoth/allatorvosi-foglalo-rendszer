import { test } from '@playwright/test';
import { expect, mobile, staffPage } from './atvetel04/support';
import { guarded } from './support/external-guard';
import { prepareScenario, type WaitingRoomFixture } from './support/prepare';

/*
 * Demó-visszajelzés 12: a gazdi főoldalán a heti nyitvatartás látszik; az admin ünnepnapi zárást visz fel a Beosztásban,
 * és az a főoldal eltérés-listájában megjelenik. A WaitingRoom forgatókönyv nyitvatartása minden nap 0–24.
 */
test.describe.configure({ timeout: 180_000 });

/** A mai naptól $days nappal későbbi helyi nap, ÉÉÉÉ-HH-NN alakban. */
function localDay(days: number): string {
    const date = new Date();
    date.setDate(date.getDate() + days);

    return date.toLocaleDateString('sv-SE', { timeZone: 'Europe/Budapest' });
}

test('A főoldalon látszik a nyitvatartás, és az admin ünnepnapi zárása az eltérések közé kerül', async ({
    browser,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const owner = await (
        await guarded(browser.newContext({ ...mobile, locale: 'hu-HU' }))
    ).newPage();
    const opening = owner.getByRole('region', { name: 'Nyitvatartás' });

    await owner.goto('/');
    await expect(opening.getByRole('definition')).toHaveText(['0–24']);
    await expect(opening.getByRole('term')).toHaveText(['Hétfő–vasárnap']);
    // Demó-visszajelzés 13: üres FACEBOOK_PAGE_URL mellett nincs beágyazás (a facebook.com-kérést az őr bukatja).
    await expect(owner.locator('iframe')).toHaveCount(0);
    await expect(
        opening.getByRole('heading', {
            name: 'Eltérések a következő hetekben',
        }),
    ).toBeHidden();

    // A forgatókönyv vizitjei maira esnek, így a 10–11 nap múlva kezdődő zárás nem ütközik.
    const [first, last] = [localDay(10), localDay(11)];
    const admin = await staffPage(browser, fixture.admin);
    await admin.goto('/admin/beosztas');
    await admin.getByRole('button', { name: 'Új bejegyzés' }).click();
    await admin.getByLabel('Típus', { exact: true }).click();
    await admin
        .getByRole('option', { name: 'Zárás (ünnepnap)', exact: true })
        .click();
    await expect(
        admin.getByText('Az egész rendelő zárva, senki nem dolgozik', {
            exact: false,
        }),
    ).toBeVisible();
    await expect(admin.getByLabel('Kire vonatkozik')).toBeHidden();
    await admin.getByLabel('Első nap').fill(first);
    await admin.getByLabel('Utolsó nap').fill(last);
    await admin.getByRole('button', { name: 'Mentés', exact: true }).click();
    await expect(admin.getByText('Mentve, azonnal érvényes.')).toBeVisible();

    await owner.reload();
    await expect(
        opening.getByRole('heading', {
            name: 'Eltérések a következő hetekben',
        }),
    ).toBeVisible();
    // A második lista egyetlen sora a zárás: a két nap összevonva, „zárva”.
    const dayOf = (value: string) => String(Number(value.slice(8)));
    await expect(opening.getByRole('term').nth(1)).toContainText(
        `${dayOf(first)}`,
    );
    await expect(opening.getByRole('term').nth(1)).toContainText(
        `${dayOf(last)}.`,
    );
    await expect(opening.getByRole('definition').nth(1)).toHaveText('zárva');
});
