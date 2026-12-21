import {
    expect,
    request as playwrightRequest,
    test,
    type Browser,
    type Page,
} from '@playwright/test';

/**
 * A bemutatópéldány forgatókönyve (docs/BEMUTATO.md), jelszó nélkül (csak a Mailpit kér jelszót): gazdi foglal →
 * elfogadás → levél → QR-érkezés → behívás → kijelző, élő frissítéssel (Reverb). A helyi foglalo-demo és a Railway-demó ellen is fut
 * (README, „Demó Railway-en”). Kitalált adatot ír; az éjszakai visszaállítás törli.
 */
const env = (name: string): string => {
    const value = process.env[name];

    if (!value) {
        throw new Error(
            `Hiányzó környezeti változó: ${name} (README, „Demó Railway-en”).`,
        );
    }

    return value;
};

const baseURL = process.env.DEMO_URL ?? 'http://127.0.0.1:8180';
const httpCredentials = {
    username: env('DEMO_AUTH_USER'),
    password: env('DEMO_AUTH_PASSWORD'),
};
const doctor = {
    name: 'dr. Minta Anna',
    email: 'minta.anna@example.test',
    password: env('DEMO_DOCTOR_PASSWORD'),
};
const admin = {
    email: 'admin@example.test',
    password: env('DEMO_ADMIN_PASSWORD'),
};
const LIVE = { timeout: 10_000 };
const phone = { width: 390, height: 844 };
const spaced = (code: string) => code.split('').join(' ');

async function open(
    browser: Browser,
    viewport?: { width: number; height: number },
): Promise<Page> {
    const context = await browser.newContext({
        baseURL,
        locale: 'hu-HU',
        timezoneId: 'Europe/Budapest',
        viewport,
    });

    return context.newPage();
}

async function logIn(
    page: Page,
    account: { email: string; password: string },
): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím').fill(account.email);
    await page.getByLabel('Jelszó', { exact: true }).fill(account.password);
    await page
        .getByRole('button', { name: 'Bejelentkezés', exact: true })
        .click();
    await expect(page).toHaveURL(/\/nap$/);
}

/** Választás a foglalás egy lépésében: a link neve a címmel kezdődik. */
async function pick(page: Page, title: string): Promise<void> {
    await page.getByRole('link', { name: new RegExp(`^${title}`) }).click();
}

/**
 * Párosítókód az admin Eszközök oldalán, majd a párosítás a tablet saját képernyőjén. Ha már van párosított
 * eszköz, előbb visszavonja: a próba után a rendelő tabletjét újra kell párosítani (README).
 */
async function pair(
    adminPage: Page,
    tablet: Page,
    label: string,
    path: string,
    home: string,
): Promise<void> {
    await adminPage.goto('/admin/eszkozok');
    const row = adminPage
        .getByRole('listitem')
        .filter({ has: adminPage.getByRole('heading', { name: label }) });
    const revoke = row.getByRole('button', { name: 'Hozzáférés visszavonása' });
    const start = row.getByRole('button', {
        name: /^(Párosítás indítása|Új kód)$/,
    });
    await expect(revoke.or(start)).toBeVisible();
    if (await revoke.isVisible()) {
        await revoke.click();
        await adminPage
            .getByRole('dialog')
            .getByRole('button', { name: 'Hozzáférés visszavonása' })
            .click();
    }
    await start.click();
    const box = row.locator('div', { hasText: /^Párosítókód/ }).last();
    await expect(box.locator('.sr-only')).toHaveText(/\S/);
    const code = (await box.locator('.sr-only').textContent())!.replaceAll(
        ' ',
        '',
    );

    await tablet.goto(path);
    await tablet.getByLabel('Párosítókód').fill(code);
    await tablet
        .getByRole('button', { name: 'Párosítás', exact: true })
        .click();
    await expect(tablet.getByText(home)).toBeVisible();
}

test.describe.configure({ timeout: 180_000 });

test('Bemutató: foglalás, elfogadás, levél, QR-érkezés, behívás és kijelző jelszó nélkül, a Mailpit jelszóval', async ({
    browser,
}) => {
    // A demó jelszó nélkül nyílik, keresőbe nem kerül; a Mailpit (jelszó-visszaállító levelek) jelszót kér.
    const anonymous = await playwrightRequest.newContext({ baseURL });
    for (const path of ['/', '/login', '/kijelzo']) {
        const response = await anonymous.get(path);
        expect(response.status(), path).toBe(200);
        expect(response.headers()['x-robots-tag'], path).toBe(
            'noindex, nofollow',
        );
    }
    expect((await anonymous.get('/mailpit/')).status()).toBe(401);

    const runId = Date.now().toString(36);
    const owner = {
        ownerName: 'Demó Gazdi',
        petName: `Bemutató ${runId}`,
        email: `bemutato-${runId}@example.test`,
    };

    // 1. A gazdi a telefonján kérelmet küld (kézi jóváhagyású szolgáltatás, a legközelebbi szabad napra).
    const ownerPage = await open(browser, phone);
    await ownerPage.goto('/');
    await pick(ownerPage, 'Munkatárs szerint');
    await pick(ownerPage, doctor.name);
    await pick(ownerPage, 'Betegvizsgálat');
    const slot = ownerPage
        .getByRole('region', { name: doctor.name })
        .getByRole('link')
        .first();
    const nextDay = ownerPage.getByRole('link', {
        name: /^Következő szabad nap/,
    });
    await expect(slot.or(nextDay)).toBeVisible();
    if (await nextDay.isVisible()) {
        await nextDay.click();
    }
    const day = new URL(
        (await slot.getAttribute('href'))!,
        baseURL,
    ).searchParams
        .get('kezdes')!
        .slice(0, 10);
    await slot.click();
    await ownerPage
        .locator('label')
        .filter({ hasText: /^Igen$/ })
        .click();
    await ownerPage.getByLabel('Gazdi neve').fill(owner.ownerName);
    await ownerPage.getByLabel('Kisállat neve').fill(owner.petName);
    await ownerPage.getByLabel('E-mail-cím').fill(owner.email);
    await ownerPage
        .getByLabel('Panasz rövid leírása')
        .fill('Kitalált bemutatópanasz: nem eszik.');
    await ownerPage
        .getByRole('button', { name: 'Tovább az összesítéshez' })
        .click();
    await ownerPage.getByRole('button', { name: 'Kérelem elküldése' }).click();
    await expect(
        ownerPage.getByRole('heading', { name: 'Kérelmét megkaptuk' }),
    ).toBeVisible();

    // 2. Az orvos a napi nézetben elfogadja.
    const doctorPage = await open(browser);
    await logIn(doctorPage, doctor);
    await doctorPage.goto(`/nap?datum=${day}`);
    const row = doctorPage
        .getByRole('listitem')
        .filter({ hasText: owner.petName });
    await row.getByRole('button', { name: /^Elbírálás/ }).click();
    await row.getByRole('button', { name: /^Elfogadás/ }).click();
    await doctorPage
        .getByRole('dialog')
        .getByRole('button', { name: 'Elfogadás', exact: true })
        .click();
    await expect(
        doctorPage.getByText('Elfogadva. A gazdi visszaigazoló e-mailt kap.', {
            exact: true,
        }),
    ).toBeVisible();

    // 3. A visszaigazoló levél a Mailpitben (a demó /mailpit/ útvonalán, a Mailpit jelszavával).
    const mailpit = await playwrightRequest.newContext({
        baseURL,
        httpCredentials,
    });
    await expect
        .poll(
            async () => {
                const response = await mailpit.get(
                    `/mailpit/api/v1/search?query=${encodeURIComponent(`to:"${owner.email}"`)}`,
                );
                const { messages } = (await response.json()) as {
                    messages: { Subject: string }[];
                };

                return messages.map((message) => message.Subject).join(' | ');
            },
            { timeout: 30_000 },
        )
        .toContain('Visszaigazolt időpont');

    // 4. Tabletek: az admin párosítja a sorszámkiadót és a kijelzőt (élesben megszokott módon, kóddal).
    const adminPage = await open(browser);
    await logIn(adminPage, admin);
    const kiosk = await open(browser, { width: 1024, height: 768 });
    const display = await open(browser, { width: 1280, height: 720 });
    const displayFrames: string[] = [];
    display.on('websocket', (socket) =>
        socket.on('framereceived', (frame) =>
            displayFrames.push(String(frame.payload)),
        ),
    );
    await pair(
        adminPage,
        kiosk,
        'Sorszámkiadó',
        '/sorszam',
        'Nincs időpontom, kódot kérek',
    );
    await pair(
        adminPage,
        display,
        'Behívókijelző',
        '/kijelzo',
        'Kérjük, figyelje a kijelzőt!',
    );

    // 5. QR-érkezés: egy másik gazdi a rendelőben a QR-matricáról kódot kér a telefonján.
    const qrOwner = await open(browser, phone);
    await qrOwner.goto('/erkezes');
    await qrOwner.getByRole('link', { name: /Nincs időpontom/ }).click();
    await qrOwner
        .getByLabel('Mi a panasz?')
        .fill('Kitalált bemutatópanasz: sántít.');
    await qrOwner.getByRole('button', { name: 'Kódot kérek' }).click();
    await expect(qrOwner.getByText('Itt a behívókódja')).toBeVisible();
    const code = (await qrOwner
        .locator('.ticket-stub .sr-only')
        .first()
        .textContent())!.replaceAll(' ', '');

    // 6. Behívás a várólistáról; a kijelző a Reverb-jelzésre frissül.
    await doctorPage.goto('/nap');
    const entry = doctorPage.getByRole('radio', { name: spaced(code) });
    await expect(entry).toBeAttached(LIVE);
    await doctorPage.locator('label').filter({ has: entry }).click();
    await doctorPage.getByRole('button', { name: `${code} behívása` }).click();

    await expect
        .poll(
            async () =>
                (
                    await display
                        .locator('[aria-labelledby="kijelzo-most"] .sr-only')
                        .allTextContents()
                ).map((text) => text.replaceAll(' ', '')),
            LIVE,
        )
        .toEqual([code]);
    expect(
        displayFrames.some((frame) => frame.includes('display.changed')),
    ).toBe(true);
});
