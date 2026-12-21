import { test, type Locator, type Page } from '@playwright/test';
import { expect, staffPage } from './atvetel04/support';
import { takeBlockedRequests } from './support/external-guard';
import { prepareScenario, type WaitingRoomFixture } from './support/prepare';

/*
 * Demó-visszajelzés 08: a napi nézet „Lista | Naptár” váltója, foglalás a rácson kattintással és húzással.
 * A WaitingRoom-forgatókönyvben mindkét orvos 0–24 óráig dolgozik; a próba a holnapi napon foglal, így nincs elmúlt idő.
 */
test.describe.configure({ timeout: 180_000 });

test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

/** A holnapi nap naptár módban; a magas nézetben a rács első öt órája görgetés nélkül látszik. */
async function tomorrowCalendar(page: Page): Promise<void> {
    await page.setViewportSize({ width: 1280, height: 1600 });
    await page.getByRole('link', { name: 'Következő nap' }).click();
    // A mai rácson az éjszakai órák már elmúltak: meg kell várni a holnapi napot.
    await expect(page).toHaveURL(/datum=/);
    await page.getByRole('tab', { name: 'Naptár' }).click();
    await expect(page.getByRole('tab', { name: 'Naptár' })).toHaveAttribute(
        'aria-selected',
        'true',
    );
}

/** Az oszlop foglalási rétegének pontja egy percnél (a rács 0:00–24:00). */
async function yAt(
    layer: Locator,
    minute: number,
): Promise<{ x: number; y: number }> {
    const box = (await layer.boundingBox())!;

    return {
        x: box.x + box.width / 2,
        y: box.y + (minute / (24 * 60)) * box.height,
    };
}

async function drag(page: Page, layer: Locator, from: number, to: number) {
    const start = await yAt(layer, from);
    const end = await yAt(layer, to);

    await page.mouse.move(start.x, start.y + 1);
    await page.mouse.down();
    await page.mouse.move(end.x, end.y, { steps: 8 });
    await page.mouse.up();
}

async function click(page: Page, layer: Locator, at: number) {
    const point = await yAt(layer, at);

    await page.mouse.click(point.x, point.y + 1);
}

/** Az adatlap kitöltése és a foglalás; utána az ablak bezárul. */
async function book(page: Page, petName: string): Promise<void> {
    const dialog = page.getByRole('dialog', { name: 'Kézi foglalás' });

    await dialog.getByText('Igen', { exact: true }).click();
    await dialog.getByLabel('Gazdi neve').fill('Próba Gazdi');
    await dialog.getByLabel('Kisállat neve').fill(petName);
    await dialog.getByRole('button', { name: 'Időpont foglalása' }).click();
    await expect(dialog).toHaveCount(0);
}

test('orvos: húzással 45 perces, kattintással alap hosszú, majd átírt végű időpontot foglal; a váltó megjegyzi a módot', async ({
    browser,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const page = await staffPage(browser, fixture.staff.a);

    await tomorrowCalendar(page);
    const layers = page.locator('[data-testid^="foglalas-"]');
    // Az orvos csak a saját oszlopát kapja.
    await expect(layers).toHaveCount(1);

    await drag(page, layers.first(), 60, 105);
    const dialog = page.getByRole('dialog', { name: 'Kézi foglalás' });
    await expect(dialog).toContainText(fixture.staff.a.name);
    await expect(dialog).toContainText('01:00–01:45');
    await expect(dialog).toContainText('45 perc');
    await book(page, 'Húzott Hugó');
    await expect(
        page.getByRole('button', {
            name: 'Próbavizsgálat A, 01:00–01:45: részletek',
        }),
    ).toBeVisible();

    await click(page, layers.first(), 180);
    await expect(dialog.getByLabel('Kezdés')).toHaveText('03:00');
    await expect(dialog.getByLabel('Vége')).toHaveText('03:20');
    await expect(dialog).toContainText('03:00–03:20');
    // A vég a szabad időből választható, a vizit az új hosszal jön létre.
    await dialog.getByLabel('Vége').click();
    await page.getByRole('option', { name: '03:30', exact: true }).click();
    await expect(dialog).toContainText('03:00–03:30');
    await book(page, 'Kattintott Kati');
    await expect(
        page.getByRole('button', {
            name: 'Próbavizsgálat A, 03:00–03:30: részletek',
        }),
    ).toBeVisible();

    // Vizitbe húzva nem nyílik ablak, rövid jelzés mondja meg az okát.
    await drag(page, layers.first(), 30, 80);
    await expect(
        page.getByText('Ebben az időben már van vizit.'),
    ).toBeVisible();
    await expect(dialog).toHaveCount(0);

    // A vizit gombja a részleteket nyitja a műveletekkel.
    await page
        .getByRole('button', {
            name: 'Próbavizsgálat A, 01:00–01:45: részletek',
        })
        .click();
    const details = page.getByRole('dialog', { name: 'Vizit részletei' });
    await expect(details).toContainText('Húzott Hugó');
    await expect(
        details.getByRole('button', { name: /^Lemondás/ }),
    ).toBeVisible();
    await page.keyboard.press('Escape');

    // A mód az újratöltés és a dátumléptetés után is megmarad, a lista visszakapcsolható.
    await page.reload();
    await expect(page.getByRole('tab', { name: 'Naptár' })).toHaveAttribute(
        'aria-selected',
        'true',
    );
    await page.getByRole('link', { name: 'Előző nap' }).click();
    await expect(page.getByRole('tab', { name: 'Naptár' })).toHaveAttribute(
        'aria-selected',
        'true',
    );
    await page.getByRole('tab', { name: 'Lista' }).click();
    await expect(page.locator('[data-testid^="foglalas-"]')).toHaveCount(0);
    await page.reload();
    await expect(page.getByRole('tab', { name: 'Lista' })).toHaveAttribute(
        'aria-selected',
        'true',
    );
});

test('admin: minden orvos oszlopát látja, és másik orvos oszlopába foglal', async ({
    browser,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const page = await staffPage(browser, fixture.admin);

    await tomorrowCalendar(page);
    const layers = page.locator('[data-testid^="foglalas-"]');
    await expect(layers).toHaveCount(2);
    await expect(
        page.getByRole('heading', { name: fixture.staff.b.name }),
    ).toBeVisible();

    // Az oszlopok név szerint: dr. Próba Anna, dr. Teszt Béla.
    await click(page, layers.nth(1), 300);
    const dialog = page.getByRole('dialog', { name: 'Kézi foglalás' });
    await expect(dialog).toContainText(fixture.staff.b.name);
    await expect(dialog).toContainText('05:00–05:20');
    await book(page, 'Admin Bodza');
    await expect(
        page.getByRole('button', {
            name: 'Próbavizsgálat B, 05:00–05:20: részletek',
        }),
    ).toBeVisible();
});
