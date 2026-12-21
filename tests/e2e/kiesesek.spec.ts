import {
    expect,
    test,
    type Browser,
    type BrowserContextOptions,
    type Page,
    type Response,
} from '@playwright/test';
import { pairTablet } from './support/devices';
import { guardExternalRequests } from './support/external-guard';
import {
    prepareScenario,
    type Login,
    type WaitingRoomFixture,
} from './support/prepare';
import {
    e2eService,
    recreateE2e,
    resolveInAppE2e,
    tinkerIn,
} from './support/stack';

/*
 * ATVETEL 06/04: kiesések az E2E-példányon, valódi konténerleállítással (internet, Reverb, szerver). A fejlesztői
 * konténerekhez nem nyúl. Amit egy próba leállít vagy átállít, azt a `finally` visszaindítja.
 * Mindegyik próba a WaitingRoom forgatókönyvvel és a külső kérések őrével fut, 1024 × 768-ban; a gazdi 390 × 844-ben.
 */
test.describe.configure({ timeout: 5 * 60_000 });

const LIVE = { timeout: 7_000 };
const LOAD = { timeout: 20_000 };
// A pusher-js újracsatlakozása visszalépéssel próbálkozik; ez nem a 7 s-os frissítési határ.
const RECONNECT = { timeout: 45_000 };
const REQUEST_CODE = 'Nincs időpontom, kódot kérek';
const RECONNECTING = 'Újracsatlakozás…';
const DAY_HIDDEN = 'A nap és a várólista most rejtve';
const publicEntrance = 'http://127.0.0.1:8091';
const tablet = { width: 1024, height: 768 };
const phone = { width: 390, height: 844 };
const shots = '.impeccable/review/atvetel-06';

const spaced = (code: string) => code.split('').join(' ');

type Session = {
    fixture: WaitingRoomFixture;
    open: (options?: BrowserContextOptions) => Promise<Page>;
    blocked: () => string[];
};

/** A forgatókönyv betöltése; minden új böngészőkörnyezet a külső kérések őrével indul. */
function start(browser: Browser, baseURL: string | undefined): Session {
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
    const guards: (() => string[])[] = [];

    return {
        fixture,
        async open(options = {}) {
            const context = await browser.newContext({
                baseURL,
                viewport: tablet,
                ...options,
            });
            guards.push(guardExternalRequests(context));

            return context.newPage();
        },
        blocked: () => guards.flatMap((blocked) => blocked()),
    };
}

async function logIn(page: Page, account: Login): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím').fill(account.email);
    await page.getByLabel('Jelszó', { exact: true }).fill(account.password);
    await page
        .getByRole('button', { name: 'Bejelentkezés', exact: true })
        .click();
    await expect(page).not.toHaveURL(/\/login$/, LOAD);
}

/** A kijelző aktuális kódja (üres lista, ha nincs). */
async function currentOnBoard(display: Page): Promise<string[]> {
    return (
        await display
            .locator('[aria-labelledby="kijelzo-most"] .sr-only')
            .allTextContents()
    ).map((text) => text.replaceAll(' ', ''));
}

const isKioskIssue = (response: Response) =>
    response.request().method() === 'POST' &&
    new URL(response.url()).pathname === '/sorszam';

/** Kódkérés a sorszámkiadón, a kód a szerver válaszából; „Feljegyeztem” után a kezdőképernyő. */
async function issueOnKiosk(kiosk: Page): Promise<string> {
    const [response] = await Promise.all([
        kiosk.waitForResponse(isKioskIssue),
        kiosk.getByRole('button', { name: REQUEST_CODE }).click(),
    ]);
    const { code } = (await response.json()) as { code: string };
    await expect(kiosk.getByText(spaced(code)).first()).toBeVisible();
    await kiosk.getByRole('button', { name: 'Feljegyeztem' }).click();
    await expect(
        kiosk.getByRole('button', { name: REQUEST_CODE }),
    ).toBeVisible();

    return code;
}

const queueEntry = (page: Page, code: string) =>
    page.getByRole('radio', { name: spaced(code) });

/** Behívás a várólistáról; a „Saját” részben megjelenik a kód. */
async function callFromQueue(page: Page, code: string): Promise<void> {
    await expect(queueEntry(page, code)).toBeAttached(LIVE);
    await page
        .locator('label')
        .filter({ has: queueEntry(page, code) })
        .click();
    await page.getByRole('button', { name: `${code} behívása` }).click();
    await expect(page.getByRole('region', { name: 'Saját' })).toContainText(
        spaced(code),
        LIVE,
    );
}

/** Behívás, és a kijelzőn való megjelenésig eltelt idő ezredmásodpercben. */
async function callAndMeasure(
    staff: Page,
    display: Page,
    code: string,
): Promise<number> {
    await expect(queueEntry(staff, code)).toBeAttached(LIVE);
    await staff
        .locator('label')
        .filter({ has: queueEntry(staff, code) })
        .click();
    const clickedAt = Date.now();
    await staff.getByRole('button', { name: `${code} behívása` }).click();
    await expect
        .poll(() => currentOnBoard(display), { ...LIVE, intervals: [50] })
        .toEqual([code]);

    return Date.now() - clickedAt;
}

test('Internet nélkül: belépés, napi nézet, kézi foglalás, érkeztetés, behívás, kód, kijelző és QR-kódkérés', async ({
    browser,
    baseURL,
}) => {
    try {
        await recreateE2e(true);

        // A külső névfeloldás elvágva, a szolgáltatásnevek feloldódnak.
        const external = resolveInAppE2e('example.com');
        const database = resolveInAppE2e('db');
        const mailpit = resolveInAppE2e('mailpit');
        console.log(
            `getent (offline): example.com → ${external ?? 'hiba'}; db → ${database}; mailpit → ${mailpit}`,
        );
        expect(external).toBeNull();
        expect(database).not.toBeNull();
        expect(mailpit).not.toBeNull();

        const session = start(browser, baseURL);
        const { fixture } = session;
        const kiosk = await session.open();
        const display = await session.open();
        const staff = await session.open();

        await pairTablet(kiosk, fixture.devices.kiosk, 'kiosk');
        await pairTablet(display, fixture.devices.display, 'display');
        await logIn(staff, fixture.staff.a);
        await expect(
            staff.getByRole('heading', { name: 'Várólista' }),
        ).toBeVisible();

        // Kézi foglalás e-mail nélkül a mai nap utolsó szabad sorára (a nyitvatartás egész napos, az első sor már múlt).
        await staff
            .getByRole('button', { name: /^Foglalás/ })
            .last()
            .click();
        // A kezdés és a vég előre kitöltve (a sor első szabad 5 perce, a vizittípus hossza).
        const booking = staff.getByRole('dialog');
        await booking
            .getByRole('group', { name: 'Járt már nálunk?' })
            .locator('label')
            .filter({ hasText: /^Igen$/ })
            .click();
        await booking.getByLabel('Gazdi neve').fill('Offline Próba');
        await booking.getByLabel('Kisállat neve').fill('Kiesés');
        await booking
            .getByRole('button', { name: 'Időpont foglalása' })
            .click();
        await expect(
            staff.getByText('Foglalás rögzítve.', { exact: true }),
        ).toBeVisible();

        // Érkeztetés: a forgatókönyv mai vizitje (Bodri), a kód a várólistára kerül.
        await staff
            .getByRole('listitem')
            .filter({ hasText: 'Bodri' })
            .getByRole('button', { name: /^Érkeztetés/ })
            .click();
        await expect(
            staff.getByText('Érkeztetve.', { exact: true }),
        ).toBeVisible();
        const waiting = staff.getByRole('complementary', { name: 'Várólista' });
        await expect(waiting.getByRole('radio')).toHaveCount(1);
        // A rádiógomb neve a betűnként felolvasott kóddal kezdődik („M W P E Előjegyzés …”).
        const arrivalCode = (
            /radio "((?:[A-Z0-9] ){3}[A-Z0-9])/.exec(
                await waiting.getByRole('radio').ariaSnapshot(),
            )?.[1] ?? ''
        ).replaceAll(' ', '');
        expect(arrivalCode).toMatch(/^[A-Z0-9]{4}$/);

        await callFromQueue(staff, arrivalCode);
        await expect
            .poll(() => currentOnBoard(display), LIVE)
            .toEqual([arrivalCode]);

        const kioskCode = await issueOnKiosk(kiosk);
        await expect(queueEntry(staff, kioskCode)).toBeAttached(LIVE);

        // A gazdi a nyilvános E2E-bejáraton: QR-kódkérés.
        const owner = await session.open({
            baseURL: publicEntrance,
            viewport: phone,
        });
        await owner.goto('/erkezes');
        await owner.getByRole('link', { name: /Nincs időpontom/ }).click();
        await owner
            .getByLabel('Mi a panasz?')
            .fill('Kitalált próbapanasz: nem eszik.');
        await owner.getByRole('button', { name: 'Kódot kérek' }).click();
        await expect(owner.getByText('Itt a behívókódja')).toBeVisible(LOAD);

        // Papíralapú tartalék (K5): az Admin › Össznézet nyomtatási képe.
        const admin = await session.open();
        await logIn(admin, fixture.admin);
        await admin.goto('/admin/osszesites');
        await expect(admin.getByText('Kiesés').first()).toBeVisible();
        await admin.pdf({ path: `${shots}/osszesites-nyomtatas.pdf` });

        expect(session.blocked()).toEqual([]);
    } finally {
        await recreateE2e(false);
    }

    expect(resolveInAppE2e('example.com')).not.toBeNull();
});

test('Leállított Reverb: a kijelző és a napi nézet lekérdezéssel frissül, a kódkiadás működik', async ({
    browser,
    baseURL,
}) => {
    const session = start(browser, baseURL);
    const { fixture } = session;
    const kiosk = await session.open();
    const display = await session.open();
    const staffA = await session.open();
    const staffB = await session.open();

    await pairTablet(kiosk, fixture.devices.kiosk, 'kiosk');
    await pairTablet(display, fixture.devices.display, 'display');
    await logIn(staffA, fixture.staff.a);
    await logIn(staffB, fixture.staff.b);

    const codes = [
        await issueOnKiosk(kiosk),
        await issueOnKiosk(kiosk),
        await issueOnKiosk(kiosk),
    ];

    for (const page of [staffA, staffB, display]) {
        await expect(page.getByText(RECONNECTING)).toHaveCount(0, RECONNECT);
    }

    const withReverb = await callAndMeasure(staffA, display, codes[0]);
    let withoutReverb = 0;

    try {
        await e2eService('stop', 'reverb-e2e');

        // A csatorna valóban kiesett: a napi nézet és a kijelző jelzi, a lekérdezés átveszi.
        await expect(staffB.getByText(RECONNECTING)).toBeVisible(LIVE);
        await expect(display.getByText(RECONNECTING)).toBeVisible(LIVE);

        withoutReverb = await callAndMeasure(staffA, display, codes[1]);
        expect(withoutReverb).toBeLessThan(7_000);

        // A másik munkatárs napi nézete csatorna nélkül is frissül: az új kód megjelenik a várólistáján.
        const issuedWithoutReverb = await issueOnKiosk(kiosk);
        await expect(queueEntry(staffB, issuedWithoutReverb)).toBeAttached(
            LIVE,
        );
    } finally {
        await e2eService('start', 'reverb-e2e');
    }

    for (const page of [staffA, staffB, display]) {
        await expect(page.getByText(RECONNECTING)).toHaveCount(0, RECONNECT);
    }

    const afterRestart = await callAndMeasure(staffA, display, codes[2]);
    console.log(
        `Késleltetés (behívás → kijelző): Reverbbel ${withReverb} ms, leállított Reverbbel ${withoutReverb} ms, újraindítás után ${afterRestart} ms`,
    );
    expect(session.blocked()).toEqual([]);
});

for (const outage of [
    {
        service: 'web-e2e',
        title: 'Elérhetetlen szerver, a kapcsolat elutasítva (web-e2e leállítva)',
        // Az app-e2e fut, a szerveroldali változás ott történik.
        tinker: 'app-e2e',
        // A WebSocket is a web-e2e-n át megy: a csatorna kiesik, a napi nézet azonnal újraolvas, és elbukik.
        dayHidesOnStop: true,
    },
    {
        service: 'app-e2e',
        title: 'Elérhetetlen szerver, 502 (app-e2e leállítva)',
        // Az app-e2e áll: ugyanaz a kód és környezet a reverb-e2e konténerben.
        tinker: 'reverb-e2e',
        // A web-e2e és a Reverb fut, a csatorna él, ezért a napi nézet nem kérdez le: az első változás jelzésére
        // olvas újra, és akkor rejt. Alkalmazás nélkül addig adat sem változhat.
        dayHidesOnStop: false,
    },
] as const) {
    test(`${outage.title}: az elavult adat eltűnik, visszatéréskor a tényleges állapot`, async ({
        browser,
        baseURL,
    }) => {
        const session = start(browser, baseURL);
        const { fixture } = session;
        const kiosk = await session.open();
        const display = await session.open();
        const staff = await session.open();

        await pairTablet(kiosk, fixture.devices.kiosk, 'kiosk');
        await pairTablet(display, fixture.devices.display, 'display');
        await logIn(staff, fixture.staff.a);

        const called = await issueOnKiosk(kiosk);
        const next = await issueOnKiosk(kiosk);
        await callFromQueue(staff, called);
        await expect
            .poll(() => currentOnBoard(display), LIVE)
            .toEqual([called]);

        const dayViewHidden = async () => {
            await expect(staff.getByText(DAY_HIDDEN)).toBeVisible(LIVE);
            await expect(queueEntry(staff, next)).toHaveCount(0);
        };

        try {
            await e2eService('stop', outage.service);

            await expect.poll(() => currentOnBoard(display), LIVE).toEqual([]);
            await expect(display.getByText(RECONNECTING).first()).toBeVisible();

            if (outage.dayHidesOnStop) {
                await dayViewHidden();
            }

            await kiosk.getByRole('button', { name: REQUEST_CODE }).click();
            await expect(
                kiosk.getByText('A kódkérés most nem működik'),
            ).toBeVisible(LIVE);
            // Helyben generált kód nincs: a kiadott kód képernyője („Feljegyeztem”) nem jelenik meg.
            await expect(
                kiosk.getByRole('button', { name: 'Feljegyeztem' }),
            ).toHaveCount(0);

            // Leállás közben a szerveren változik az állapot: a hívás visszakerül a sorba, a következő kódot behívják.
            tinkerIn(
                outage.tinker,
                [
                    `$user = App\\Models\\User::where('email', '${fixture.staff.a.email}')->firstOrFail();`,
                    `$ticket = fn ($code) => App\\Domains\\WaitingRoom\\Ticket::where('code', $code)->latest('id')->firstOrFail();`,
                    '$actions = app(App\\Domains\\WaitingRoom\\TicketActions::class);',
                    `$actions->requeue($ticket('${called}'), $user);`,
                    `$actions->call($ticket('${next}'), $user, null);`,
                ].join(' '),
            );

            if (!outage.dayHidesOnStop) {
                await dayViewHidden();
            }
        } finally {
            await e2eService('start', outage.service);
        }

        // Visszatéréskor a megváltozott állapot, nem a leállás előtti.
        await expect.poll(() => currentOnBoard(display), LIVE).toEqual([next]);
        await expect(staff.getByText(DAY_HIDDEN)).toHaveCount(0, LIVE);
        await expect(
            staff.getByRole('region', { name: 'Saját' }),
        ).toContainText(spaced(next));
        await expect(queueEntry(staff, called)).toBeAttached();
        expect(session.blocked()).toEqual([]);
    });
}
