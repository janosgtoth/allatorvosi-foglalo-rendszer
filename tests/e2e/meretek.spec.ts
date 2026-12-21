import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import { test, type Browser, type Page } from '@playwright/test';
import {
    codeFrom,
    expect,
    fillDetails,
    firstSlot,
    mobile,
    owner,
    pick,
    staffPage,
    waitingList,
} from './atvetel04/support';
import { pairTablet } from './support/devices';
import { guardExternalRequests } from './support/external-guard';
import { measureLayout } from './support/layout';
import { waitForMessage } from './support/mailpit';
import {
    prepareScenario,
    type Atvetel04Fixture,
    type WaitingRoomFixture,
} from './support/prepare';

/*
 * ATVETEL 06 · 1. (06/03): a gazdi felületei 390 × 844-en, a személyzeti és a várótermi felületek 768 × 1024-en és
 * 1024 × 768-on. Minden képernyőn: nincs vízszintes túlcsordulás, nincs 48 px-nél kisebb látható vezérlő (a kivételek
 * névvel és indokkal lent), a külső kérések listája üres. Képernyőkép: .impeccable/review/atvetel-06/<felület>-<sz>x<m>.png.
 */
test.describe.configure({ timeout: 300_000 });

const shots = '.impeccable/review/atvetel-06';
const phone = [{ width: 390, height: 844 }];
const tablets = [
    { width: 768, height: 1024 },
    { width: 1024, height: 768 },
];
const spaced = (code: string) => code.split('').join(' ');

const minutes = (time: string) =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3));

/** A 48 px alól felmentett vezérlők: felület, a mérés leírására illő feltétel és az indok. */
const SMALL_TARGET_EXCEPTIONS: {
    surface: string;
    matches: (target: string) => boolean;
    reason: string;
}[] = [
    {
        surface: 'admin-ossznezet',
        // „a „Oltás, 16:35–16:45: megnyitás a napi néz” 28 px”: legfeljebb 10 perces vizit kártyája.
        matches: (target) => {
            const range = target.match(
                /(\d\d:\d\d)–(\d\d:\d\d): megnyitás a napi néz/,
            );

            return (
                range !== null && minutes(range[2]) - minutes(range[1]) <= 10
            );
        },
        reason: 'Az Össznézet rácsa időarányos (10 perc = 2,25 rem), a 10 perces vizit kártyája ezért alacsonyabb 48 px-nél. Ugyanez a vizit a napi nézetben 48 px-es sorral nyitható.',
    },
    ...['szemelyzet-nap-naptar', 'admin-nap-naptar'].map((surface) => ({
        surface,
        // „button „Oltás, 16:35–16:45: részletek” 36 px”: a naptár mód ugyanazt a rácsot használja.
        matches: (target: string) => {
            const range = target.match(/(\d\d:\d\d)–(\d\d:\d\d): részletek/);

            return (
                range !== null && minutes(range[2]) - minutes(range[1]) <= 10
            );
        },
        reason: 'A napi nézet naptár módja az Össznézet időarányos rácsa: a 10 perces vizit gombja alacsonyabb 48 px-nél. Ugyanez a vizit a Lista módban 48 px-es sorral nyitható.',
    })),
];

async function check(
    page: Page,
    surface: string,
    viewports: { width: number; height: number }[],
    dir = shots,
): Promise<void> {
    for (const viewport of viewports) {
        await page.setViewportSize(viewport);
        await page.waitForTimeout(250);
        const layout = await measureLayout(page);
        const where = `${surface} ${viewport.width}×${viewport.height}`;

        await page.screenshot({
            path: `${dir}/${surface}-${viewport.width}x${viewport.height}.png`,
            fullPage: true,
            animations: 'disabled',
        });
        console.log(`${where}: ${JSON.stringify(layout)}`);
        expect
            .soft(
                layout.overflowX,
                `${where}: vízszintes túlcsordulás (${layout.overflowing.join('; ')})`,
            )
            .toBe(0);
        expect
            .soft(
                layout.smallTargets.filter(
                    (target) =>
                        !SMALL_TARGET_EXCEPTIONS.some(
                            (exception) =>
                                exception.surface === surface &&
                                exception.matches(target),
                        ),
                ),
                `${where}: 48 px alatti vezérlők`,
            )
            .toEqual([]);
    }
}

async function tablet(
    browser: Browser,
): Promise<{ page: Page; blocked: () => string[] }> {
    const context = await browser.newContext({
        baseURL: 'http://127.0.0.1:8090',
        viewport: tablets[1],
    });

    return {
        blocked: guardExternalRequests(context),
        page: await context.newPage(),
    };
}

/** Kódkérés a gazdi telefonján a QR-matricáról; a kiadott kód. */
async function walkIn(page: Page, complaint: string): Promise<string> {
    await page.goto('/erkezes');
    await page.getByRole('link', { name: /Nincs időpontom/ }).click();
    await page.getByLabel('Mi a panasz?').fill(complaint);
    await page.getByRole('button', { name: 'Kódot kérek' }).click();
    await expect(page.getByText('Itt a behívókódja')).toBeVisible();

    return (await page
        .locator('.ticket-stub .sr-only')
        .first()
        .textContent())!.replaceAll(' ', '');
}

/** Behívás a várólistáról a napi nézetben (a jegy a „Saját” részbe kerül). */
async function callFromQueue(staff: Page, code: string): Promise<void> {
    const entry = staff.getByRole('radio', {
        name: new RegExp(`^${spaced(code)}`),
    });
    await expect(waitingList(staff).locator(entry)).toBeAttached();
    await waitingList(staff).locator('label').filter({ has: entry }).click();
    await staff.getByRole('button', { name: `${code} behívása` }).click();
    await expect(staff.getByRole('region', { name: 'Saját' })).toContainText(
        spaced(code),
    );
}

test('Gazdi 390 × 844, nyilvános bejárat: foglalás, érkezés, QR-belépő és kódkérés', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const context = await browser.newContext(mobile);
    const blocked = guardExternalRequests(context);
    const page = await context.newPage();
    const who = owner(fixture.runId, 'meretek', 'Mérce');

    await page.goto('/');
    await check(page, 'gazdi-kezdooldal', phone);

    for (const [path, surface] of [
        ['Vizit típusa szerint', 'gazdi-tipus'],
        ['Munkatárs szerint', 'gazdi-munkatars'],
        ['Legkorábbi időpont', 'gazdi-legkorabbi'],
    ]) {
        await page.goto('/');
        await pick(page, path);
        await expect(page).not.toHaveURL(/\/$/);
        await check(page, surface, phone);
    }

    await page.goto('/');
    await pick(page, 'Munkatárs szerint');
    await pick(page, fixture.staff.a.name);
    await pick(page, fixture.services.automatic);
    await expect(firstSlot(page, fixture.staff.a.name)).toBeVisible();
    await check(page, 'gazdi-idopont', phone);

    await firstSlot(page, fixture.staff.a.name).click();
    await expect(page).toHaveURL(/\/foglalas\/adatok$/);
    await page.getByRole('button', { name: 'Tovább az összesítéshez' }).click();
    await expect(page.getByText(/kötelező/).first()).toBeVisible();
    await check(page, 'gazdi-adatlap-hibak', phone);

    await fillDetails(page, who);
    await expect(page).toHaveURL(/\/foglalas\/osszesites$/);
    await check(page, 'gazdi-osszesito', phone);

    await page.getByRole('button', { name: 'Időpont foglalása' }).click();
    await expect(page).toHaveURL(/\/foglalas\/eredmeny$/);
    await check(page, 'gazdi-eredmeny', phone);

    await page.goto(fixture.appointments.arrivable.arrivalUrl);
    await expect(
        page.getByRole('heading', { name: 'Megérkezett a rendelőbe?' }),
    ).toBeVisible();
    await check(page, 'gazdi-megerkeztem', phone);
    await page.getByRole('button', { name: 'Megérkeztem' }).click();
    await expect(
        page.getByRole('heading', { name: 'Köszönjük, jelezte érkezését!' }),
    ).toBeVisible();
    await check(page, 'gazdi-megerkezett', phone);

    // Új kontextus: az érkezett jegy nélkül a QR-belépő a választást mutatja (élő jeggyel a saját jegyre visz).
    const qr = await browser.newContext(mobile);
    const qrBlocked = guardExternalRequests(qr);
    const qrPage = await qr.newPage();
    await qrPage.goto('/erkezes');
    await check(qrPage, 'gazdi-qr-belepo', phone);
    await pick(qrPage, 'Van időpontom');
    await expect(qrPage).toHaveURL(/\/erkezes\/idoponttal$/);
    await check(qrPage, 'gazdi-qr-erkezes', phone);
    await qrPage.goto('/erkezes');
    await qrPage.getByRole('link', { name: /Nincs időpontom/ }).click();
    await expect(qrPage.getByLabel('Mi a panasz?')).toBeVisible();
    await check(qrPage, 'gazdi-kodkeres', phone);
    await walkIn(qrPage, 'Kitalált próbapanasz: tüsszög.');
    await expect(qrPage.getByText(/Várható behívás/)).toBeVisible();
    await check(qrPage, 'gazdi-kod', phone);

    expect([...blocked(), ...qrBlocked()]).toEqual([]);
});

test('Személyzet 768 × 1024 és 1024 × 768: napi nézet várólistával, behívással, párbeszédablakkal; Admin', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { arrivable } = fixture.appointments;
    const code = codeFrom(
        await waitForMessage(arrivable.email, 'Visszaigazolt időpont'),
    );
    const staff = await staffPage(browser, fixture.staff.a);
    const blocked = guardExternalRequests(staff.context());

    await staff
        .getByRole('listitem')
        .filter({ hasText: arrivable.petName })
        .getByRole('button', { name: /^Érkeztetés/ })
        .click();
    await callFromQueue(staff, code);

    const phonePage = await (await browser.newContext(mobile)).newPage();
    const walkInCode = await walkIn(phonePage, 'Kitalált próbapanasz: köhög.');
    await expect(
        waitingList(staff).getByRole('radio', {
            name: new RegExp(`^${spaced(walkInCode)}`),
        }),
    ).toBeAttached();
    await check(staff, 'szemelyzet-nap', tablets);

    await staff
        .getByRole('button', { name: /^Foglalás/ })
        // Az utolsó szabad sor a jövőben van, így a párbeszédablak a teljes űrlapot mutatja.
        .last()
        .click();
    await expect(
        staff.getByRole('dialog').getByRole('group', { name: 'Időpont' }),
    ).toBeVisible();
    await check(staff, 'szemelyzet-nap-kezi-foglalas', tablets);
    await staff.keyboard.press('Escape');
    await expect(staff.getByRole('dialog')).toHaveCount(0);

    // 08: a naptár mód; a mód az eszközé, ezért a mérés után vissza a listára.
    await staff.getByRole('tab', { name: 'Naptár' }).click();
    await expect(staff.locator('[data-testid^="foglalas-"]')).toHaveCount(1);
    await check(staff, 'szemelyzet-nap-naptar', tablets);
    await staff.getByRole('tab', { name: 'Lista' }).click();

    const admin = await staffPage(browser, fixture.admin);
    const adminBlocked = guardExternalRequests(admin.context());

    for (const [path, surface] of [
        ['/admin/osszesites', 'admin-ossznezet'],
        ['/admin/szolgaltatasok', 'admin-szolgaltatasok'],
        ['/admin/beosztas', 'admin-beosztas'],
        ['/admin/eszkozok', 'admin-eszkozok'],
        ['/admin/levelhibak', 'admin-levelhibak'],
        ['/admin/fiokok', 'admin-fiokok'],
    ]) {
        await admin.goto(path);
        await expect(admin.getByRole('heading', { level: 1 })).toBeVisible();
        await check(admin, surface, tablets);
    }

    await admin.goto('/nap');
    await admin.getByRole('tab', { name: 'Naptár' }).click();
    await expect(admin.locator('[data-testid^="foglalas-"]')).toHaveCount(2);
    await check(admin, 'admin-nap-naptar', tablets);
    await admin.getByRole('tab', { name: 'Lista' }).click();

    expect([...blocked(), ...adminBlocked()]).toEqual([]);
});

test('Váróterem 768 × 1024 és 1024 × 768: sorszámkiadó és kijelző minden állapotban', async ({
    browser,
}) => {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const kiosk = await tablet(browser);
    const display = await tablet(browser);

    await kiosk.page.goto('/sorszam');
    await expect(kiosk.page.getByLabel('Párosítókód')).toBeVisible();
    await check(kiosk.page, 'sorszam-parositatlan', tablets);
    await display.page.goto('/kijelzo');
    await expect(display.page.getByLabel('Párosítókód')).toBeVisible();
    await check(display.page, 'kijelzo-parositatlan', tablets);

    await pairTablet(kiosk.page, fixture.devices.kiosk, 'kiosk');
    await pairTablet(display.page, fixture.devices.display, 'display');
    await check(kiosk.page, 'sorszam-kezdo', tablets);
    await check(display.page, 'kijelzo-ures', tablets);

    const staff = await staffPage(browser, fixture.staff.a);
    const codes: string[] = [];

    for (let index = 0; index < 4; index++) {
        await kiosk.page
            .getByRole('button', { name: 'Nincs időpontom, kódot kérek' })
            .click();
        await expect(kiosk.page.getByText('A behívókódja')).toBeVisible();
        codes.push(
            (await kiosk.page
                .locator('.ticket-stub .sr-only')
                .first()
                .textContent())!.replaceAll(' ', ''),
        );

        if (index === 0) {
            await check(kiosk.page, 'sorszam-eredmeny', tablets);
        }

        await kiosk.page.getByRole('button', { name: 'Feljegyeztem' }).click();
    }

    // Az E2E-példányban a hívás egy percig látszik (CALL_VISIBLE_MINUTES=1): a négy hívás képe addig elkészül.
    const now = display.page.locator('[aria-labelledby="kijelzo-most"]');
    await callFromQueue(staff, codes[0]);
    await expect(now).toContainText(spaced(codes[0]));
    await check(display.page, 'kijelzo-egy-hivas', tablets);

    for (const code of codes.slice(1)) {
        await callFromQueue(staff, code);
    }

    await expect(now).toContainText(spaced(codes[3]));
    await expect(
        display.page.locator('[aria-labelledby="kijelzo-korabbi"] li'),
    ).toHaveCount(3);

    for (const viewport of tablets) {
        await display.page.setViewportSize(viewport);
        // A csonk a tábla 40 px-es margóján belül marad (05/12: 768 × 1024-en a jobb margóba lógott).
        const stub = (await now.locator('.ticket-stub').boundingBox())!;
        expect
            .soft(
                stub.x + stub.width,
                `kijelző ${viewport.width}×${viewport.height}: a csonk jobb széle`,
            )
            .toBeLessThanOrEqual(viewport.width - 40);
    }

    await check(display.page, 'kijelzo-negy-hivas', tablets);

    await display.page.context().setOffline(true);
    await expect(
        display.page.getByRole('heading', { name: 'Újracsatlakozás…' }),
    ).toBeVisible();
    await check(display.page, 'kijelzo-ujracsatlakozas', tablets);
    await display.page.context().setOffline(false);

    // Szünet: a munkatárs a várólista alján szünetelteti a kódkiadást (a kapcsoló a szerver válasza után vált).
    await staff
        .getByRole('switch', { name: 'Kódkiadás szüneteltetése' })
        .click();
    await expect(staff.getByText('A kódkiadás szünetel.')).toBeVisible();
    await kiosk.page.reload();
    await expect(kiosk.page.getByText('Most nem kérhető kód')).toBeVisible();
    await check(kiosk.page, 'sorszam-szunet', tablets);

    // Zárva: a mai nap nyitvatartása törlődik a foglalo_test-ben (a globalSetup zárja alatt).
    execFileSync(
        'docker',
        [
            'compose',
            '-f',
            'compose.yaml',
            '-f',
            'compose.e2e.yaml',
            'exec',
            '-T',
            'app-e2e',
            'php',
            'artisan',
            'tinker',
            '--execute',
            'App\\Domains\\Schedule\\OpeningHour::where("weekday", now(config("clinic.timezone"))->dayOfWeekIso)->delete();',
        ],
        { cwd: resolve(import.meta.dirname, '../..'), encoding: 'utf8' },
    );
    await kiosk.page.reload();
    await expect(
        kiosk.page.getByRole('heading', { name: 'Zárva' }),
    ).toBeVisible();
    await check(kiosk.page, 'sorszam-zarva', tablets);

    expect([...kiosk.blocked(), ...display.blocked()]).toEqual([]);
});

/** A keret (sáv sora, admin fülsor, tartalom) bal és jobb margója a nézet szélétől, képpontban. */
async function frameMargins(
    page: Page,
): Promise<{ part: string; left: number; right: number }[]> {
    return page.evaluate(() =>
        [
            ['sáv', document.querySelector('header > div')],
            [
                'fülsor',
                document.querySelector('nav[aria-label="Admin"]')
                    ?.parentElement,
            ],
            ['tartalom', document.querySelector('#tartalom')],
        ].flatMap(([part, element]) => {
            if (!(element instanceof Element)) {
                return [];
            }

            const box = element.getBoundingClientRect();

            return [
                {
                    part: part as string,
                    left: Math.round(box.left),
                    right: Math.round(
                        document.documentElement.clientWidth - box.right,
                    ),
                },
            ];
        }),
    );
}

/*
 * Demó-visszajelzés 07: széles kijelzőn a sáv, a fülsor és a tartalom egy középre igazított, korlátozott szélességű
 * oszlopban áll (a bal és a jobb margó ±2 px-en belül egyezik, és nem nulla). A várólista 1440 px-en legalább
 * másfélszer olyan széles, mint a korábbi 300 px. A napi nézet 390 px-en sem lóg ki, és nincs 48 px alatti vezérlője.
 * Képernyőképek: .impeccable/review/demo-07/<felület>-<sz>x<m>.png.
 */
test('Elrendezés 390–1920 px: középre rendezett keret, szélesebb várólista, napi nézet telefonon', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { arrivable } = fixture.appointments;
    const code = codeFrom(
        await waitForMessage(arrivable.email, 'Visszaigazolt időpont'),
    );
    const doctor = await staffPage(browser, fixture.staff.a);

    // A várólistán behívott („Saját”) és várakozó, panaszos jegy is van.
    await doctor
        .getByRole('listitem')
        .filter({ hasText: arrivable.petName })
        .getByRole('button', { name: /^Érkeztetés/ })
        .click();
    await callFromQueue(doctor, code);
    const phonePage = await (await browser.newContext(mobile)).newPage();
    const walkInCode = await walkIn(phonePage, 'Kitalált próbapanasz: sántít.');
    await expect(
        waitingList(doctor).getByRole('radio', {
            name: new RegExp(`^${spaced(walkInCode)}`),
        }),
    ).toBeAttached();
    const admin = await staffPage(browser, fixture.admin);
    const dir = '.impeccable/review/demo-07';
    const wide = [
        { width: 1440, height: 900 },
        { width: 1920, height: 1080 },
    ];

    for (const [page, path, surface] of [
        [doctor, '/nap', 'nap-orvos'],
        [admin, '/nap', 'nap-admin'],
        [admin, '/admin/osszesites', 'admin-ossznezet'],
        [admin, '/admin/beosztas', 'admin-beosztas'],
        [admin, '/admin/szolgaltatasok', 'admin-szolgaltatasok'],
    ] as const) {
        await page.goto(path);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

        if (path === '/nap') {
            await check(page, surface, [...phone, ...tablets], dir);
        } else {
            // Az admin oldalak 768 és 1024 px-es mérése a fenti személyzeti próbában van; itt csak a kép készül.
            for (const viewport of [...phone, ...tablets]) {
                await page.setViewportSize(viewport);
                await page.waitForTimeout(250);
                await page.screenshot({
                    path: `${dir}/${surface}-${viewport.width}x${viewport.height}.png`,
                    fullPage: true,
                    animations: 'disabled',
                });
            }
        }

        for (const viewport of wide) {
            await page.setViewportSize(viewport);
            await page.waitForTimeout(250);
            await page.screenshot({
                path: `${dir}/${surface}-${viewport.width}x${viewport.height}.png`,
                fullPage: true,
                animations: 'disabled',
            });
            const margins = await frameMargins(page);
            const where = `${surface} ${viewport.width}×${viewport.height}`;
            console.log(`${where}: ${JSON.stringify(margins)}`);

            for (const { part, left, right } of margins) {
                expect
                    .soft(Math.abs(left - right), `${where}: ${part} középen`)
                    .toBeLessThanOrEqual(2);
                expect
                    .soft(left, `${where}: ${part} nem ér a nézet széléig`)
                    .toBeGreaterThan(0);
                expect
                    .soft(
                        Math.abs(left - margins[0].left),
                        `${where}: ${part} a sávhoz igazodik`,
                    )
                    .toBeLessThanOrEqual(2);
            }

            if (path === '/nap') {
                const queueWidth = (await waitingList(page).boundingBox())!
                    .width;
                console.log(`${where}: várólista ${queueWidth} px`);

                if (viewport.width === 1440) {
                    expect.soft(queueWidth).toBeGreaterThanOrEqual(450);
                }
            }
        }
    }
});
