import { test, type Page } from '@playwright/test';
import { expect, staffPage } from './atvetel04/support';
import { takeBlockedRequests } from './support/external-guard';
import { prepareScenario, type WaitingRoomFixture } from './support/prepare';

/*
 * Demó-visszajelzés 09: „Időpont keresése” a napi nézetből, a „Legkorábbi szabad időpontok” résszel.
 * A WaitingRoom-forgatókönyvben mindkét orvos 0–24 óráig dolgozik, egy-egy 20 perces szolgáltatással az „E2E-rendelés” alatt.
 */
test.describe.configure({ timeout: 180_000 });

test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

async function choose(page: Page, label: string, option: string) {
    await page.getByRole('dialog').getByLabel(label).click();
    await page.getByRole('option', { name: option }).click();
}

test('orvos: kategória és típus után a legelső találatot foglalja, és a vizit megjelenik a napi nézetben', async ({
    browser,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const page = await staffPage(browser, fixture.staff.a);

    await page.getByRole('button', { name: 'Időpont keresése' }).click();
    const dialog = page.getByRole('dialog', { name: 'Kézi foglalás' });
    await expect(dialog).toContainText(
        'Válasszon kategóriát és szolgáltatást!',
    );
    // Az orvos csak a saját naptárából keres: nincs orvosválasztó.
    await expect(dialog.getByLabel('Orvos')).toHaveCount(0);

    await choose(page, 'Kategória', 'E2E-rendelés');
    await choose(page, 'Szolgáltatás', 'Próbavizsgálat A · 20 perc');
    const results = dialog
        .getByRole('group', { name: 'Legkorábbi szabad időpontok' })
        .locator('label');
    await expect(results).toHaveCount(5);
    const first = (await results.first().textContent())!;
    const time = first.match(/\d{2}:\d{2}$/)![0];

    await results.first().click();
    await expect(dialog).toContainText(`${time}–`);
    await dialog.getByText('Igen', { exact: true }).click();
    await dialog.getByLabel('Gazdi neve').fill('Próba Gazdi');
    await dialog.getByLabel('Kisállat neve').fill('Kereső Kázmér');
    await dialog.getByRole('button', { name: 'Időpont foglalása' }).click();
    await expect(dialog).toHaveCount(0);

    const row = page.locator('li').filter({ hasText: 'Kereső Kázmér' });
    await expect(row).toBeVisible();
    await expect(row).toContainText(`${time}–`);
});

test('admin: orvost választ, és annak legkorábbi kezdéseit látja', async ({
    browser,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const page = await staffPage(browser, fixture.admin);

    await page.getByRole('button', { name: 'Időpont keresése' }).click();
    const dialog = page.getByRole('dialog', { name: 'Kézi foglalás' });
    await choose(page, 'Orvos', fixture.staff.b.name);
    await choose(page, 'Kategória', 'E2E-rendelés');
    await choose(page, 'Szolgáltatás', 'Próbavizsgálat B · 20 perc');
    await expect(
        dialog
            .getByRole('group', { name: 'Legkorábbi szabad időpontok' })
            .locator('label'),
    ).toHaveCount(5);
    await expect(dialog).toContainText(fixture.staff.b.name);
});
