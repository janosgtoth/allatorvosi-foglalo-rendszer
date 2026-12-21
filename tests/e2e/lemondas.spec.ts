import { test } from '@playwright/test';
import {
    guardExternalRequests,
    takeBlockedRequests,
} from './support/external-guard';
import { waitForMessage } from './support/mailpit';
import { prepareScenario, type Atvetel04Fixture } from './support/prepare';
import { expect, mobile, publicEntrance, staffPage } from './atvetel04/support';

/**
 * Demó-visszajelzés 05: a gazdi a visszaigazoló levél „Időpont lemondása” linkjével, a nyilvános bejáraton mond le.
 * A megnyitás nem mond le; a „Lemondom” után lemondó levél megy, és az orvos napi nézetében a vizit újratöltés nélkül
 * lemondottnak látszik vagy eltűnik. A pontos határokat (kezdés, átfoglalás, megérkezés) a Pest igazolja.
 */
test.use(mobile);
test.describe.configure({ timeout: 180_000 });
test.beforeEach(({ context }) => void guardExternalRequests(context));
test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

test('Levélből a lemondásra: a vizit az orvos napi nézetében újratöltés nélkül lemondott lesz', async ({
    page,
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { tooEarly } = fixture.appointments;
    const mail = await waitForMessage(tooEarly.email, 'Visszaigazolt időpont');
    const link = mail.Text.match(
        /https?:\/\/\S+\/lemondas\/[0-9a-f-]{36}\?v=\d+&s=[0-9a-f]+/,
    )?.[0];
    expect(link?.startsWith(`${publicEntrance}/lemondas/`)).toBe(true);

    const staff = await staffPage(browser, fixture.staff.a);
    const visit = staff
        .getByRole('listitem')
        .filter({ hasText: tooEarly.petName });
    await expect(visit.first()).toBeVisible();

    await page.goto(link!);
    await expect(
        page.getByRole('heading', { name: 'Lemondja az időpontot?' }),
    ).toBeVisible();
    await expect(page.getByText(tooEarly.petName)).toBeVisible();
    await expect(visit.filter({ hasNotText: 'Lemondva' })).not.toHaveCount(0);

    await page.getByRole('button', { name: 'Lemondom' }).click();
    await expect(
        page.getByRole('heading', { name: 'Köszönjük, lemondta az időpontot' }),
    ).toBeVisible();

    // Az orvos oldala nem töltődik újra: a változást az élő jelzés hozza.
    await expect(visit.filter({ hasNotText: 'Lemondva' })).toHaveCount(0);
    await waitForMessage(tooEarly.email, 'Lemondott időpont');

    // Ismételt megnyitás: ugyanaz az eredmény, hiba és újabb lemondás nélkül.
    await page.goto(link!);
    await expect(
        page.getByRole('heading', { name: 'Ez az időpont le van mondva' }),
    ).toBeVisible();
    await expect(page.getByRole('button', { name: 'Lemondom' })).toHaveCount(0);
});
