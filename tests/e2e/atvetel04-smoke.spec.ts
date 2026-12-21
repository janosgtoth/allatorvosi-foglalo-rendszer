import { expect, test, type Page } from '@playwright/test';
import { guardExternalRequests } from './support/external-guard';
import { arrivalLinkFrom, waitForMessage } from './support/mailpit';
import {
    prepareScenario,
    type Atvetel04Fixture,
    type Login,
} from './support/prepare';

const publicEntrance = 'http://127.0.0.1:8091';

async function logIn(page: Page, account: Login): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím').fill(account.email);
    await page.getByLabel('Jelszó', { exact: true }).fill(account.password);
    await page
        .getByRole('button', { name: 'Bejelentkezés', exact: true })
        .click();
    // A belépés első /nap-betöltése a Vite dev szerveren, párhuzamos terhelés mellett 5 s-nál tovább tarthat.
    await expect(page).toHaveURL(/\/nap$/, { timeout: 15_000 });
}

test('ATVETEL 04 füstpróba: nyilvános bejárat, belépés, a visszaigazolás levele és az érkezési link', async ({
    page,
    request,
}) => {
    const blockedRequests = guardExternalRequests(page.context());
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');

    await page.goto(`${publicEntrance}/`);
    await expect(
        page.getByRole('heading', { name: 'Időpontfoglalás', level: 1 }),
    ).toBeVisible();

    for (const path of ['/nap', '/admin/levelhibak']) {
        expect((await request.get(publicEntrance + path)).status()).toBe(404);
    }

    await logIn(page, fixture.staff.a);

    const visit = fixture.appointments.arrivable;
    const link = arrivalLinkFrom(
        await waitForMessage(visit.email, 'Visszaigazolt időpont'),
    );
    expect(link.startsWith(`${publicEntrance}/erkezes/`)).toBe(true);

    await page.goto(link);
    await expect(
        page.getByRole('heading', { name: 'Megérkezett a rendelőbe?' }),
    ).toBeVisible();
    await expect(
        page.getByRole('button', { name: 'Megérkeztem' }),
    ).toBeVisible();

    expect(blockedRequests()).toEqual([]);
});
