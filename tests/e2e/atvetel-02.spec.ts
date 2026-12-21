import { writeFileSync } from 'node:fs';
import { expect, test, type Page, type TestInfo } from '@playwright/test';
import { guarded, takeBlockedRequests } from './support/external-guard';
import { measureLayout } from './support/layout';
import { prepareScenario, type Login } from './support/prepare';

type Atvetel02Fixture = {
    admin: Login;
    staff: { a: Login & { name: string }; b: { name: string } };
    tomorrow: string;
};

type Measurement = {
    page: string;
    viewport: string;
    headerHeight: number;
    headerOneLine: boolean;
    overflowX: number;
    overflowing: string[];
    smallControls: string[];
};

const VIEWPORTS = [
    { width: 1024, height: 768 },
    { width: 768, height: 1024 },
];

async function logIn(page: Page, account: Login): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím').fill(account.email);
    await page.getByLabel('Jelszó', { exact: true }).fill(account.password);
    await page
        .getByRole('button', { name: 'Bejelentkezés', exact: true })
        .click();
    await expect(page).not.toHaveURL(/\/login$/);
}

/** Radix Select: a mező címkéje nyitja, utána a megnevezett elem. */
async function choose(page: Page, label: string, option: string) {
    await page.getByLabel(label, { exact: true }).click();
    await page.getByRole('option', { name: option, exact: true }).click();
}

/**
 * Mindkét méretben: a fejléc (StaffBar) egy sorban marad-e, van-e vízszintes túlcsordulás, és mely látható vezérlők
 * 48 px-nél alacsonyabbak (measureLayout). Képernyőkép a próba kimeneti mappájába.
 */
async function measure(
    page: Page,
    name: string,
    testInfo: TestInfo,
    results: Measurement[],
): Promise<void> {
    for (const viewport of VIEWPORTS) {
        await page.setViewportSize(viewport);
        await page.waitForTimeout(200);

        const header = await page.evaluate(() => {
            const row = document.querySelector('header')
                ?.firstElementChild as HTMLElement;
            const centers = [...row.children]
                .map((child) => child.getBoundingClientRect())
                .filter((rect) => rect.width > 0)
                .map((rect) => rect.top + rect.height / 2);

            return {
                headerHeight: Math.round(row.getBoundingClientRect().height),
                headerOneLine: Math.max(...centers) - Math.min(...centers) < 8,
            };
        });
        const layout = await measureLayout(page);

        results.push({
            page: name,
            viewport: `${viewport.width}×${viewport.height}`,
            ...header,
            overflowX: layout.overflowX,
            overflowing: layout.overflowing,
            smallControls: layout.smallTargets,
        });
        await page.screenshot({
            path: testInfo.outputPath(
                `${name}-${viewport.width}x${viewport.height}.png`,
            ),
            fullPage: true,
        });
    }

    await page.setViewportSize(VIEWPORTS[0]);
}

test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

test('ATVETEL 02: katalógus és beosztás a valódi admin-oldalakon, napi nézet, előnézet', async ({
    browser,
    baseURL,
}, testInfo) => {
    test.setTimeout(240_000);
    const fixture = prepareScenario<Atvetel02Fixture>('Atvetel02');
    const results: Measurement[] = [];
    const admin = await (
        await guarded(browser.newContext({ baseURL, viewport: VIEWPORTS[0] }))
    ).newPage();

    await logIn(admin, fixture.admin);

    await test.step('1. háromszintű ág, körkörös szülő, archiválás', async () => {
        await admin.goto('/admin/szolgaltatasok');
        const editor = admin.locator('aside[aria-labelledby="szerkeszto-cim"]');
        const tree = admin.locator('section[aria-labelledby="menu"]');

        await admin.getByRole('button', { name: 'Új kategória' }).click();
        await editor.getByLabel('Név').fill('Próbaág');
        await editor.getByRole('button', { name: 'Mentés' }).click();
        await expect(tree.getByText('Próbaág', { exact: true })).toBeVisible();

        await admin.getByRole('button', { name: 'Új kategória' }).click();
        await editor.getByLabel('Név').fill('Próba-almenü');
        await choose(admin, 'Szülő kategória', 'Próbaág');
        await editor.getByRole('button', { name: 'Mentés' }).click();
        await expect(
            tree.getByText('Próba-almenü', { exact: true }),
        ).toBeVisible();

        await admin.getByRole('button', { name: 'Új szolgáltatás' }).click();
        await editor.getByLabel('Név').fill('Próba-végpont');
        await choose(admin, 'Kategória vagy almenü', 'Próbaág › Próba-almenü');
        await editor.getByLabel('Hossz (perc)').fill('15');
        await editor.getByText(fixture.staff.a.name).click();
        await editor.getByRole('button', { name: 'Mentés' }).click();
        await expect(
            tree.getByText('Próba-végpont', { exact: true }),
        ).toBeVisible();
        // Három szint: a végpont az almenü listájában, az almenü a főág listájában.
        await expect(
            tree
                .locator('li', { hasText: 'Próbaág' })
                .locator('li', { hasText: 'Próba-almenü' })
                .locator('li', { hasText: 'Próba-végpont' }),
        ).toHaveCount(1);

        await tree.getByText('Próbaág', { exact: true }).click();
        await choose(admin, 'Szülő kategória', 'Próbaág › Próba-almenü');
        await editor.getByRole('button', { name: 'Mentés' }).click();
        await expect(
            editor.getByText(
                'A kategória nem lehet saját maga vagy saját almenüjének a szülője. Válasszon másikat!',
            ),
        ).toBeVisible();

        await editor.getByRole('button', { name: 'Mégse' }).click();
        await tree.getByText('Próba-almenü', { exact: true }).click();
        await editor.getByRole('button', { name: 'Archiválás' }).click();
        await expect(
            tree
                .locator('li', { hasText: 'Próba-almenü' })
                .getByText('Archivált')
                .first(),
        ).toBeVisible();
        await expect(
            editor.getByRole('button', { name: 'Visszaállítás' }),
        ).toBeVisible();

        await measure(admin, 'szolgaltatasok', testInfo, results);
    });

    await test.step('2. szünet meglévő vizitre: ütközés, a mentés tiltott', async () => {
        await admin.goto('/admin/beosztas');
        await admin.getByRole('button', { name: 'Új bejegyzés' }).click();
        await choose(admin, 'Kire vonatkozik', fixture.staff.a.name);
        await admin.getByLabel('Dátum').fill(fixture.tomorrow);
        await admin.getByLabel('Kezdés').fill('10:00');
        await admin.getByLabel('Vége').fill('10:30');
        await admin
            .getByRole('button', { name: 'Mentés', exact: true })
            .click();

        await expect(
            admin.getByRole('heading', { name: 'Ütközés: 1 vizit' }),
        ).toBeVisible();
        await expect(admin.locator('#mentes-allapot')).toHaveText(
            'Rendezetlen ütközés: a mentés és a közzététel addig nem lehetséges.',
        );
        await expect(
            admin.getByRole('button', { name: 'Mentés', exact: true }),
        ).toBeDisabled();
        await expect(
            admin.getByRole('table', { name: 'Kivételek, szünetek és sávok' }),
        ).toContainText('Nincs még bejegyzés.');

        await measure(admin, 'beosztas-utkozes', testInfo, results);

        // A szünet a vizit után már menthető (az 5. lépés napi nézetéhez).
        await admin.getByLabel('Kezdés').fill('12:00');
        await admin.getByLabel('Vége').fill('12:30');
        await expect(
            admin.getByRole('heading', { name: 'Ütközés: 1 vizit' }),
        ).toBeHidden();
        await admin
            .getByRole('button', { name: 'Mentés', exact: true })
            .click();
        await expect(
            admin.getByText('Mentve, azonnal érvényes.'),
        ).toBeVisible();
    });

    await test.step('3. online sáv tervezetként, majd közzététel', async () => {
        await admin.getByRole('button', { name: 'Új bejegyzés' }).click();
        await choose(admin, 'Típus', 'Online sáv');
        await choose(admin, 'Kire vonatkozik', fixture.staff.a.name);
        await admin.getByLabel('Dátum').fill(fixture.tomorrow);
        await admin.getByLabel('Kezdés').fill('14:00');
        await admin.getByLabel('Vége').fill('18:00');
        await admin
            .getByRole('button', { name: 'Mentés', exact: true })
            .click();

        const table = admin.getByRole('table', {
            name: 'Kivételek, szünetek és sávok',
        });
        await expect(
            admin.getByText(
                'Mentve tervezetként. A közzétételig a gazdi nem látja.',
            ),
        ).toBeVisible();
        await expect(admin.locator('#mentes-allapot')).toHaveText(
            '1 mentett tervezet vár közzétételre.',
        );
        await expect(
            table.getByRole('row', { name: /Online sáv/ }),
        ).toContainText('Tervezet');

        await admin.getByRole('button', { name: 'Közzététel' }).click();
        await expect(
            admin.getByText(
                'Közzétéve: 1 bejegyzés. Az online sávok mostantól foglalhatók.',
            ),
        ).toBeVisible();
        await expect(
            table.getByRole('row', { name: /Online sáv/ }),
        ).toContainText('Közzétéve');
        await expect(admin.locator('#mentes-allapot')).toHaveText(
            'Minden bejegyzés közzétéve.',
        );
    });

    await test.step('4. a heti minta szerkesztése', async () => {
        await admin
            .getByRole('button', {
                name: `Új műszak: ${fixture.staff.b.name}, hétfő`,
            })
            .click();
        const panel = admin.locator(
            'section[aria-labelledby="minta-szerkeszto"]',
        );
        await expect(
            panel.getByRole('heading', { name: 'Új műszak' }),
        ).toBeVisible();
        await panel.getByLabel('Kezdés').fill('10:00');
        await panel.getByLabel('Vége').fill('14:00');
        await panel.getByRole('button', { name: 'Mentés' }).click();

        // A szerver mentése után a cella az új műszakot mutatja (a toast itt két navigáció után nem mindig látszik).
        await expect(
            admin.getByRole('button', {
                name: new RegExp(
                    `^Műszak módosítása: ${fixture.staff.b.name}, hétfő 10:00–14:00`,
                ),
            }),
        ).toBeVisible();

        await measure(admin, 'beosztas', testInfo, results);
    });

    await test.step('5. a munkatárs napi nézete műszakkal és szünettel', async () => {
        const staff = await (
            await guarded(
                browser.newContext({ baseURL, viewport: VIEWPORTS[0] }),
            )
        ).newPage();
        await logIn(staff, fixture.staff.a);
        await staff.goto(`/nap?datum=${fixture.tomorrow}`);

        await expect(staff.getByText(/0?8:00–20:00 · 1 vizit/)).toBeVisible();
        await expect(staff.getByText('Szünet', { exact: true })).toBeVisible();
        await expect(staff.getByText(/12:00/).first()).toBeVisible();

        await measure(staff, 'napi-nezet', testInfo, results);
    });

    await test.step('Előnézet: a műveletek nem küldenek nem-GET kérést', async () => {
        const preview = await (
            await guarded(
                browser.newContext({ baseURL, viewport: VIEWPORTS[0] }),
            )
        ).newPage();
        const writes: string[] = [];
        preview.on('request', (request) => {
            // A Laravel Boost fejlesztői konzolnaplója (/_boost/browser-logs) nem az oldal művelete.
            if (
                request.method() !== 'GET' &&
                !request.url().includes('/_boost/')
            ) {
                writes.push(`${request.method()} ${request.url()}`);
            }
        });
        preview.on('console', (message) => {
            if (message.type() === 'error') {
                console.log(`Előnézet konzolhiba: ${message.text()}`);
            }
        });

        await preview.goto('/elonezet/admin/szolgaltatasok');
        const editor = preview.locator(
            'aside[aria-labelledby="szerkeszto-cim"]',
        );
        await preview.getByRole('button', { name: 'Új kategória' }).click();
        await editor.getByLabel('Név').fill('Előnézeti ág');
        await editor.getByRole('button', { name: 'Mentés' }).click();
        await expect(preview.getByText('Mentve: Előnézeti ág')).toBeVisible();
        await editor.getByRole('button', { name: 'Archiválás' }).click();
        await expect(
            preview.getByText('Archiválva: Előnézeti ág', { exact: false }),
        ).toBeVisible();

        await preview.goto('/elonezet/admin/beosztas');
        await preview.getByRole('button', { name: 'Új bejegyzés' }).click();
        await preview.getByLabel('Kezdés').fill('12:00');
        await preview.getByLabel('Vége').fill('12:20');
        await preview
            .getByRole('button', { name: 'Mentés', exact: true })
            .click();
        await preview
            .getByRole('button', { name: 'Új műszak', exact: true })
            .click();
        const panel = preview.locator(
            'section[aria-labelledby="minta-szerkeszto"]',
        );
        await panel.getByLabel('Kezdés').fill('06:00');
        await panel.getByLabel('Vége').fill('07:00');
        await panel.getByRole('button', { name: 'Mentés' }).click();
        await expect(panel).toBeHidden();

        const publish = preview.getByRole('button', { name: 'Közzététel' });
        if (await publish.isEnabled()) {
            await publish.click();
        }

        expect(writes).toEqual([]);
    });

    writeFileSync(
        testInfo.outputPath('meresek.json'),
        JSON.stringify(results, null, 2),
    );
    console.log(JSON.stringify(results, null, 2));

    for (const result of results) {
        // A StaffBar az 1024 px-es egysoros sávra készült; 768 px-en csak mérjük (meresek.json), a napi nézeté ott kétsoros.
        if (result.viewport.startsWith('1024')) {
            expect
                .soft(
                    result.headerOneLine,
                    `${result.page} ${result.viewport}: egysoros fejléc`,
                )
                .toBe(true);
        }
        expect
            .soft(
                result.overflowX,
                `${result.page} ${result.viewport}: vízszintes túlcsordulás (${result.overflowing.join('; ')})`,
            )
            .toBe(0);
        expect
            .soft(
                result.smallControls,
                `${result.page} ${result.viewport}: 48 px-es vezérlők`,
            )
            .toEqual([]);
    }
});
