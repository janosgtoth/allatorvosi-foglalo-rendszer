import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import {
    expect,
    test,
    type Browser,
    type Page,
    type Response,
} from '@playwright/test';
import { pairTablet } from './support/devices';
import { guarded, takeBlockedRequests } from './support/external-guard';
import {
    prepareScenario,
    type Login,
    type WaitingRoomFixture,
} from './support/prepare';

/*
 * ATVETEL 05 négy (és több) független böngészőben: gazdi (belépés nélkül), A és B munkatárs, sorszámkiadó, kijelző,
 * egy QR-os gazdi és az admin. A várakozási határ mindenütt legfeljebb 7 s (jelzés vagy 5 s-os lekérdezés).
 * Az E2E-példányban CALL_VISIBLE_MINUTES=1, ezért a „tízperces” lejárat itt egy perc (compose.e2e.yaml).
 */

const LIVE = { timeout: 7_000 };
// A Vite dev szerver első betöltése párhuzamos terhelés mellett lassú lehet; ez nem az élő frissítés határa.
const LOAD = { timeout: 20_000 };
const VISIBLE_MS = 60_000;
const URGENT = 'Sürgős esetben azonnal szóljon a személyzetnek!';
const REQUEST_CODE = 'Nincs időpontom, kódot kérek';
const publicEntrance = 'http://127.0.0.1:8091';
const tablet = { width: 1024, height: 768 };
const phone = { width: 390, height: 844 };
const shots = '.impeccable/review/atvetel-05';

/** A CallCode a képernyőolvasónak betűnként adja a kódot („K 7 M 4”); a szöveges keresés ehhez igazodik. */
const spaced = (code: string) => code.split('').join(' ');

/** Az E2E-adatbázis (foglalo_test) sorainak száma, a globalSetup zárja alatt. */
function countInE2e(model: string): number {
    const output = execFileSync(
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
            `echo ${model}::count();`,
        ],
        { cwd: resolve(import.meta.dirname, '../..'), encoding: 'utf8' },
    );

    return Number.parseInt(output.trim(), 10);
}

async function open(
    browser: Browser,
    baseURL: string | undefined,
    viewport: { width: number; height: number },
): Promise<Page> {
    return (await guarded(browser.newContext({ baseURL, viewport }))).newPage();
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

/** A kijelző képe: az aktuális kód és az előzmények, sorrendben. */
async function board(
    display: Page,
): Promise<{ current: string[]; history: string[] }> {
    const codes = async (selector: string) =>
        (await display.locator(selector).allTextContents()).map((text) =>
            text.replaceAll(' ', ''),
        );

    return {
        current: await codes('[aria-labelledby="kijelzo-most"] .sr-only'),
        history: await codes('[aria-labelledby="kijelzo-korabbi"] li .sr-only'),
    };
}

const isKioskIssue = (response: Response) =>
    response.request().method() === 'POST' &&
    new URL(response.url()).pathname === '/sorszam';

/** Kódkérés a sorszámkiadón: a kódot a szerver válaszából olvassa, majd „Feljegyeztem”. */
async function issueOnKiosk(kiosk: Page, acknowledge = true): Promise<string> {
    const [response] = await Promise.all([
        kiosk.waitForResponse(isKioskIssue),
        kiosk.getByRole('button', { name: REQUEST_CODE }).click(),
    ]);
    const { code } = (await response.json()) as { code: string };
    await expect(kiosk.getByText(spaced(code)).first()).toBeVisible();

    if (acknowledge) {
        await kiosk.getByRole('button', { name: 'Feljegyeztem' }).click();
        await expect(
            kiosk.getByRole('button', { name: REQUEST_CODE }),
        ).toBeVisible();
    }

    return code;
}

/** A várólista sora (rádiógomb a kóddal) a napi nézeten. */
const queueEntry = (page: Page, code: string) =>
    page.getByRole('radio', { name: spaced(code) });

async function selectInQueue(page: Page, code: string): Promise<void> {
    await page
        .locator('label')
        .filter({ has: queueEntry(page, code) })
        .click();
}

async function callFromQueue(page: Page, code: string): Promise<void> {
    await selectInQueue(page, code);
    await page.getByRole('button', { name: `${code} behívása` }).click();
    await expect(page.getByRole('region', { name: 'Saját' })).toContainText(
        spaced(code),
        LIVE,
    );
}

test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

test('ATVETEL 05: váróterem négy független böngészőben', async ({
    browser,
    baseURL,
}) => {
    test.setTimeout(8 * 60_000);
    const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');

    const kiosk = await open(browser, baseURL, tablet);
    const display = await open(browser, baseURL, tablet);
    const staffA = await open(browser, baseURL, tablet);
    const staffB = await open(browser, baseURL, tablet);
    const owner = await open(browser, baseURL, phone);

    // A sorszámkiadó 30 s-os visszaállását és 30 s-os lekérdezését a böngésző órája gyorsítja.
    await kiosk.clock.install();
    await pairTablet(kiosk, fixture.devices.kiosk, 'kiosk');
    await pairTablet(display, fixture.devices.display, 'display');
    await logIn(staffA, fixture.staff.a);
    await logIn(staffB, fixture.staff.b);

    // ── 1. Érkezés: a gazdi belépés nélkül, a link a nyilvános bejáratra mutat ────────────────────────────────
    expect(fixture.arrivalUrl.startsWith(`${publicEntrance}/erkezes/`)).toBe(
        true,
    );
    await owner.goto(fixture.arrivalUrl);
    await owner.getByRole('button', { name: 'Megérkeztem' }).click();
    await expect(owner.getByText('Köszönjük, jelezte érkezését!')).toBeVisible(
        LOAD,
    );
    const arrivalCode = (await owner
        .locator('.ticket-stub .sr-only')
        .first()
        .textContent())!.replaceAll(' ', '');
    expect(arrivalCode).toMatch(/^[A-Z0-9]{4}$/);
    await expect(owner.getByText('Ön előtt nincs várakozó')).toBeVisible(LIVE);

    for (const staff of [staffA, staffB]) {
        await expect(queueEntry(staff, arrivalCode)).toBeAttached(LIVE);
    }

    await expect(
        display.getByText('Kérjük, figyelje a kijelzőt!'),
    ).toBeVisible();
    await expect(display.getByText(spaced(arrivalCode))).toHaveCount(0);

    // ── 2. Dupla koppintás, eltűnő kód, újrapróbálás ugyanazzal a kulccsal ──────────────────────────────────
    const appointmentsBefore = countInE2e(
        'App\\Domains\\Appointments\\Appointment',
    );
    const ticketsBefore = countInE2e('App\\Domains\\WaitingRoom\\Ticket');
    const kioskPosts: string[] = [];
    kiosk.on('request', (request) => {
        if (
            request.method() === 'POST' &&
            new URL(request.url()).pathname === '/sorszam'
        ) {
            kioskPosts.push(
                (request.postDataJSON() as { requestKey: string }).requestKey,
            );
        }
    });

    await expect(kiosk.getByText(URGENT)).toBeVisible();
    const issued = kiosk.waitForResponse(isKioskIssue);
    // Két koppintás ugyanabban a pillanatban, a React újrarajzolása előtt.
    await kiosk
        .getByRole('button', { name: REQUEST_CODE })
        .evaluate((button: HTMLButtonElement) => {
            button.click();
            button.click();
        });
    const doubleTapCode = ((await (await issued).json()) as { code: string })
        .code;
    await expect(kiosk.getByText(spaced(doubleTapCode)).first()).toBeVisible();
    await expect(kiosk.getByText(URGENT)).toBeVisible();
    expect(kioskPosts).toHaveLength(1);
    expect(countInE2e('App\\Domains\\WaitingRoom\\Ticket')).toBe(
        ticketsBefore + 1,
    );
    expect(countInE2e('App\\Domains\\Appointments\\Appointment')).toBe(
        appointmentsBefore,
    );
    await expect(queueEntry(staffA, doubleTapCode)).toBeAttached(LIVE);

    await kiosk.getByRole('button', { name: 'Feljegyeztem' }).click();
    await expect(
        kiosk.getByRole('button', { name: REQUEST_CODE }),
    ).toBeVisible();
    await expect(kiosk.getByText(spaced(doubleTapCode))).toHaveCount(0);

    const unacknowledgedCode = await issueOnKiosk(kiosk, false);
    await kiosk.clock.runFor(30_000);
    await expect(
        kiosk.getByRole('button', { name: REQUEST_CODE }),
    ).toBeVisible();
    await expect(kiosk.getByText(spaced(unacknowledgedCode))).toHaveCount(0);

    // Elveszett válasz: a szerver kiadja a jegyet, de a tablet hálózati hibát lát.
    let lostCode = '';
    await kiosk.route(
        '**/sorszam',
        async (route) => {
            lostCode = (
                (await (await route.fetch()).json()) as { code: string }
            ).code;
            await route.abort('connectionreset');
        },
        { times: 1 },
    );
    await kiosk.getByRole('button', { name: REQUEST_CODE }).click();
    await expect(kiosk.getByText('A kódkérés most nem működik')).toBeVisible();
    // A 30 s-os állapotlekérdezés visszaadja a kezdőképernyőt. A következő koppintás új kulcsot
    // és új kódot kap, sosem az előzőét.
    await kiosk.clock.runFor(30_000);
    const retryCode = await issueOnKiosk(kiosk);
    expect(retryCode).not.toBe(lostCode);
    expect(new Set(kioskPosts).size).toBe(4);
    expect(countInE2e('App\\Domains\\WaitingRoom\\Ticket')).toBe(
        ticketsBefore + 4,
    );

    // ── QR-matrica: kódkérés a gazdi telefonján, becsléssel ─────────────────────────────────────────────
    const qrOwner = await open(browser, publicEntrance, phone);
    const qrComplaint = 'Kitalált próbapanasz: sántít a bal hátsó lábára.';
    await qrOwner.goto('/erkezes');
    await qrOwner.getByRole('link', { name: /Nincs időpontom/ }).click();
    await qrOwner.getByLabel('Mi a panasz?').fill(qrComplaint);
    await qrOwner.getByRole('button', { name: 'Kódot kérek' }).click();
    await expect(qrOwner.getByText('Itt a behívókódja')).toBeVisible(LOAD);
    await expect(qrOwner.getByText(URGENT)).toBeVisible();
    const qrCode = (await qrOwner
        .locator('.ticket-stub .sr-only')
        .first()
        .textContent())!.replaceAll(' ', '');
    // Előtte: az érkezett gazdi és a sorszámkiadó négy jegye (az elveszett válaszú is).
    await expect(qrOwner.getByText(/Ön előtt:\s*5\s*várakozó/)).toBeVisible(
        LIVE,
    );
    await expect(
        qrOwner.getByText(
            /Várható behívás:\s*(kb\. \d+–\d+ perc|néhány percen belül)/,
        ),
    ).toBeVisible();
    // Élő jeggyel a QR-belépő a saját jegyre visz, ezért ott nincs „vissza” (05/13).
    await expect(
        qrOwner.getByRole('link', { name: 'Vissza a választáshoz' }),
    ).toHaveCount(0);

    // ── 3. Hívásgazda: A és B ugyanazt a kódot hívja egyszerre ────────────────────────────────────────────
    // Időpont nélküli jegy: a „Saját” részbe csak a hívás gazdájánál kerül (az előjegyzett jegy az orvosáé is).
    const raceCode = doubleTapCode;
    await selectInQueue(staffA, raceCode);
    await selectInQueue(staffB, raceCode);
    await Promise.all(
        [staffA, staffB].map((staff) =>
            staff.getByRole('button', { name: `${raceCode} behívása` }).click(),
        ),
    );
    const owns = async (staff: Page) =>
        (await staff.getByRole('region', { name: 'Saját' }).allTextContents())
            .join('')
            .includes(spaced(raceCode));
    await expect
        .poll(
            async () =>
                [await owns(staffA), await owns(staffB)].filter(Boolean),
            LIVE,
        )
        .toHaveLength(1);
    const [winner, loser] = (await owns(staffA))
        ? [staffA, staffB]
        : [staffB, staffA];
    await expect(
        loser.getByText('Ezt a jegyet közben más munkatárs hívta be.'),
    ).toBeVisible(LIVE);
    await expect
        .poll(async () => (await board(display)).current, LIVE)
        .toEqual([raceCode]);

    // Két különböző jegy egyszerre: mindkét kód látszik, a nagyobb sorszámú a kiemelt.
    await selectInQueue(winner, qrCode);
    await selectInQueue(loser, arrivalCode);
    await Promise.all([
        winner.getByRole('button', { name: `${qrCode} behívása` }).click(),
        loser.getByRole('button', { name: `${arrivalCode} behívása` }).click(),
    ]);
    const stateAfterPair = async () =>
        (await display.request.get('/kijelzo/allapot')).json() as Promise<{
            current: { code: string; sequence: number } | null;
            history: { code: string; sequence: number }[];
        }>;
    // A két új hívás az aktuális és az első előzmény, bármelyik sorrendben.
    await expect
        .poll(async () => {
            const state = await stateAfterPair();

            return new Set([state.current?.code, state.history[0]?.code]);
        }, LIVE)
        .toEqual(new Set([qrCode, arrivalCode]));
    const pairState = await stateAfterPair();
    expect(pairState.current!.sequence).toBeGreaterThan(
        pairState.history[0].sequence,
    );
    await expect
        .poll(async () => board(display), LIVE)
        .toEqual({
            current: [pairState.current!.code],
            history: pairState.history.map((call) => call.code),
        });
    await expect(display.getByText(qrComplaint)).toHaveCount(0);

    // Mindkét gazdi telefonja: „Önt szólítják”.
    for (const phonePage of [owner, qrOwner]) {
        await phonePage.reload();
        await expect(
            phonePage.getByText('Önt szólítják, nézze a kijelzőt.'),
        ).toBeVisible(LIVE);
    }

    // ── Kapcsolatvesztés: a kijelző és a napi nézet elrejti az elavult adatot, majd visszaáll ────────────
    await display.context().setOffline(true);
    await expect
        .poll(async () => (await board(display)).current, LIVE)
        .toEqual([]);
    await expect(
        display.getByRole('heading', { name: 'Újracsatlakozás…' }),
    ).toBeVisible();
    await display.context().setOffline(false);
    await expect
        .poll(async () => (await board(display)).current, LIVE)
        .toEqual([pairState.current!.code]);

    await staffA.context().setOffline(true);
    await expect(
        staffA.getByText('A nap és a várólista most rejtve'),
    ).toBeVisible(LIVE);
    await expect(queueEntry(staffA, retryCode)).toHaveCount(0);
    await staffA.context().setOffline(false);
    await expect(queueEntry(staffA, retryCode)).toBeAttached(LIVE);

    // ── 4. A–E sorozat, C ismétlése, lejárat ───────────────────────────────────────────────────────────
    const series: string[] = [];

    for (let index = 0; index < 5; index++) {
        series.push(await issueOnKiosk(kiosk));
    }

    const [, b, c, d, e] = series;

    for (const code of series) {
        await expect(queueEntry(staffA, code)).toBeAttached(LIVE);
        await callFromQueue(staffA, code);
    }

    await expect
        .poll(async () => board(display), LIVE)
        .toEqual({ current: [e], history: [d, c, b] });
    // A 200 ms-os „beszakadás” (clip-path) végállapota kerüljön a képre.
    await display.screenshot({
        path: `${shots}/kijelzo-a-e-utan.png`,
        animations: 'disabled',
    });

    const [repeatResponse] = await Promise.all([
        staffA.waitForResponse(
            (response) =>
                response.request().method() === 'POST' &&
                response.url().endsWith('/ismetles'),
        ),
        staffA
            .getByRole('region', { name: 'Saját' })
            .getByRole('button', {
                name: new RegExp(`^Ismétlés\\s*:\\s*${c}$`),
            })
            .click(),
    ]);
    expect(repeatResponse.status()).toBeLessThan(400);
    const lastCallAnsweredAt = Date.now();
    await expect
        .poll(async () => board(display), LIVE)
        .toEqual({ current: [c], history: [e, d, b] });

    await display.setViewportSize({ width: 768, height: 1024 });
    await display.reload();
    await expect
        .poll(async () => board(display), LOAD)
        .toEqual({ current: [c], history: [e, d, b] });
    const shown = await board(display);
    expect(
        new Set([...shown.current, ...shown.history]).size,
    ).toBeLessThanOrEqual(4);
    await display.screenshot({
        path: `${shots}/kijelzo-c-ismetles-utan.png`,
        animations: 'disabled',
    });

    // A lejárat előtt 10 s-mal C még látszik; a határ után új hívás nélkül minden kód eltűnik.
    await display.waitForTimeout(
        Math.max(0, lastCallAnsweredAt + VISIBLE_MS - 10_000 - Date.now()),
    );
    expect((await board(display)).current).toEqual([c]);
    await display.waitForTimeout(
        Math.max(0, lastCallAnsweredAt + VISIBLE_MS - Date.now()),
    );
    await expect
        .poll(async () => board(display), LIVE)
        .toEqual({ current: [], history: [] });
    await expect(
        display.getByText('Kérjük, figyelje a kijelzőt!'),
    ).toBeVisible();

    // ── 5. Eszközhatárok és visszavonás ───────────────────────────────────────────────────────────────
    expect((await kiosk.request.get('/kijelzo/allapot')).status()).toBe(403);
    const kioskSecondTab = await kiosk.context().newPage();
    await kioskSecondTab.goto('/nap');
    await expect(kioskSecondTab).toHaveURL(/\/login$/);
    await kioskSecondTab.close();

    const xsrf = (await display.context().cookies()).find(
        (cookie) => cookie.name === 'XSRF-TOKEN',
    )!.value;
    const displayIssue = await display.request.post('/sorszam', {
        data: { requestKey: crypto.randomUUID() },
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(xsrf),
        },
    });
    expect(displayIssue.status()).toBe(403);

    const admin = await open(browser, baseURL, tablet);
    await logIn(admin, fixture.admin);
    await admin.goto('/admin/eszkozok');
    await admin
        .getByRole('listitem')
        .filter({ hasText: 'Várótermi kijelző' })
        .getByRole('button', { name: 'Hozzáférés visszavonása' })
        .click();
    await admin
        .getByRole('dialog')
        .getByRole('button', { name: 'Hozzáférés visszavonása' })
        .click();
    await expect(display.getByText('Ez a kijelző nincs párosítva')).toBeVisible(
        LIVE,
    );
    await display.reload();
    await expect(display.getByText('Ez a kijelző nincs párosítva')).toBeVisible(
        LOAD,
    );
    expect(await board(display)).toEqual({ current: [], history: [] });
    expect((await display.request.get('/kijelzo/allapot')).status()).toBe(401);
});
