import { test } from '@playwright/test';
import { expect, staffPage } from './atvetel04/support';
import {
    guardExternalRequests,
    takeBlockedRequests,
} from './support/external-guard';
import { prepareScenario, type Atvetel04Fixture } from './support/prepare';

/*
 * Felhasználói visszajelzés (2026-12-16): a sáv „jóváhagyásra vár” chipje a függő kérelmek külön listáját nyitja,
 * ahol csak azok látszanak, és helyben elfogadhatók.
 */
test.describe.configure({ timeout: 180_000 });
test.beforeEach(({ context }) => void guardExternalRequests(context));
test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

test('orvos: a chipről a függő kérelmek listája nyílik, az elfogadott eltűnik belőle', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { approve, reject, arrivable } = fixture.appointments;
    const staff = await staffPage(browser, fixture.staff.a);

    await staff.getByRole('link', { name: /jóváhagyásra vár/ }).click();
    await expect(
        staff.getByRole('heading', { name: 'Jóváhagyásra vár', level: 1 }),
    ).toBeVisible();
    const items = staff.getByRole('main').getByRole('listitem');
    await expect(items.filter({ hasText: approve.petName })).toHaveCount(1);
    await expect(items.filter({ hasText: reject.petName })).toHaveCount(1);
    // A visszaigazolt vizit nem függő: nincs a listán.
    await expect(items.filter({ hasText: arrivable.petName })).toHaveCount(0);

    await items
        .filter({ hasText: approve.petName })
        .getByRole('button', { name: /^Elfogadás/ })
        .click();
    await staff
        .getByRole('dialog')
        .getByRole('button', { name: 'Elfogadás', exact: true })
        .click();
    await expect(
        staff.getByText('Elfogadva. A gazdi visszaigazoló e-mailt kap.', {
            exact: true,
        }),
    ).toBeVisible();
    await expect(items.filter({ hasText: approve.petName })).toHaveCount(0);
    await expect(items.filter({ hasText: reject.petName })).toHaveCount(1);

    await staff.getByRole('link', { name: 'Vissza a napi nézethez' }).click();
    await expect(staff).toHaveURL(/\/nap\?munkatars=/);
});
