import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import {
    guardExternalRequests,
    takeBlockedRequests,
} from './support/external-guard';

/**
 * 11-es jegy: a gazdi elakadásos helyzeteiben „hívja a rendelőt” a telefonszámmal. A szám a közös `clinic`
 * propból jön, ezért a próba is onnan olvassa. A sorszámkiadó és az e-mailes érkezés az előnézeten fut
 * (belső bejárat), a QR-érkezés a valódi nyilvános oldalon.
 */
test.beforeEach(({ context }) => void guardExternalRequests(context));
test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

/** A history.state-et az Inertia az alkalmazás indulásakor írja, build módban a `load` esemény után is; ezért megvárja. */
async function clinicPhone(page: Page): Promise<string> {
    const phone = await page.waitForFunction(
        () =>
            (
                window.history.state as {
                    page?: { props: { clinic: { phone: string } } };
                } | null
            )?.page?.props.clinic.phone,
    );

    return (await phone.jsonValue()) as string;
}

function telHref(phone: string): string {
    return `tel:${phone.replace(/\s+/g, '')}`;
}

test('QR-érkezés: kód nélkül a rendelő hívható', async ({ page }) => {
    await page.goto('http://127.0.0.1:8091/erkezes/idoponttal');
    const phone = await clinicPhone(page);

    await expect(
        page.getByText('Ha nincs meg a kódja, hívja a rendelőt:'),
    ).toBeVisible();
    await expect(page.getByRole('link', { name: phone })).toHaveAttribute(
        'href',
        telHref(phone),
    );
});

test('Sorszámkiadó, nincs kapcsolat: a telefonszám olvasható szövegként', async ({
    page,
}) => {
    await page.goto('/elonezet/sorszam/nincs-kapcsolat');
    const phone = await clinicPhone(page);

    await expect(
        page.getByRole('heading', { name: 'A kódkérés most nem működik' }),
    ).toBeVisible();
    await expect(
        page.getByText(`Kérjük, hívja a rendelőt: ${phone}`),
    ).toBeVisible();
    await expect(page.getByRole('link', { name: phone })).toHaveCount(0);
});

test('E-mailes érkezés: szerverhibánál hívja a rendelőt, hálózati hibánál nem', async ({
    page,
}) => {
    await page.goto('/elonezet/gazdi/erkezes');
    const phone = await clinicPhone(page);
    const submit = page.getByRole('button', { name: 'Megérkeztem' });
    const alert = page.getByRole('alert');

    await page.route(
        '**/elonezet/gazdi/erkezes',
        (route) =>
            route.request().method() === 'POST'
                ? route.abort('connectionreset')
                : route.continue(),
        { times: 1 },
    );
    await submit.click();
    await expect(alert).toContainText('Nincs kapcsolat.');
    await expect(alert.getByRole('link', { name: phone })).toHaveCount(0);

    await page.route(
        '**/elonezet/gazdi/erkezes',
        (route) =>
            route.request().method() === 'POST'
                ? route.fulfill({ status: 500, body: 'Hiba' })
                : route.continue(),
        { times: 1 },
    );
    await submit.click();
    await expect(alert).toContainText('Az érkezés jelzése nem sikerült.');
    await expect(alert).toContainText('Kérjük, hívja a rendelőt.');
    await expect(alert.getByRole('link', { name: phone })).toHaveAttribute(
        'href',
        telHref(phone),
    );
});
