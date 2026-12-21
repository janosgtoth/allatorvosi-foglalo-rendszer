import { test } from '@playwright/test';
import {
    guardExternalRequests,
    takeBlockedRequests,
} from '../support/external-guard';
import { waitForMessage } from '../support/mailpit';
import { prepareScenario, type Atvetel04Fixture } from '../support/prepare';
import {
    arrivals,
    codeFrom,
    expect,
    expectNoLeak,
    mobile,
    pageSource,
    pick,
    publicEntrance,
    staffPage,
    waitingList,
} from './support';

/**
 * ATVETEL 04 · 4., a futás idejéhez igazítva (a pontos 15:29 / 15:30 / 16:31 határokat a Pest igazolja): a +60 perces
 * vizit linkje még korai, a +5 perces GET nem érkeztet, a POST egyszer érkeztet, és a QR-belépő a hibás név után sem
 * mutat foglalási adatot. A kódot a gazdi a saját visszaigazoló leveléből veszi.
 */
test.use(mobile);
test.describe.configure({ timeout: 180_000 });
test.beforeEach(({ context }) => void guardExternalRequests(context));
test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

test('A most + 60 perces vizit linkje még korai: nincs „Megérkeztem”, a jegy nincs a várólistán', async ({
    page,
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { tooEarly, arrivable, pending } = fixture.appointments;
    const code = codeFrom(
        await waitForMessage(tooEarly.email, 'Visszaigazolt időpont'),
    );

    await page.goto(tooEarly.arrivalUrl);
    await expect(
        page.getByRole('heading', { name: 'Még korai jelezni az érkezést' }),
    ).toBeVisible();
    await expect(page.getByRole('button', { name: 'Megérkeztem' })).toHaveCount(
        0,
    );
    await expectNoLeak(page, [
        tooEarly.note,
        arrivable.petName,
        arrivable.email,
        pending.petName,
        pending.email,
    ]);
    expect(arrivals(tooEarly.email)).toHaveLength(0);

    const staff = await staffPage(browser, fixture.staff.a);
    await expect(waitingList(staff)).toBeVisible();
    await expect(waitingList(staff)).not.toContainText(code);
});

test('A most + 5 perces vizit: a GET nem érkeztet, a „Megérkeztem” egyszer, a második POST sem újra', async ({
    page,
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { arrivable, tooEarly, pending } = fixture.appointments;
    const code = codeFrom(
        await waitForMessage(arrivable.email, 'Visszaigazolt időpont'),
    );
    const staff = await staffPage(browser, fixture.staff.a);

    await page.goto(arrivable.arrivalUrl);
    await expect(
        page.getByRole('heading', { name: 'Megérkezett a rendelőbe?' }),
    ).toBeVisible();
    expect(arrivals(arrivable.email)).toHaveLength(0);
    await staff.reload();
    await expect(waitingList(staff)).not.toContainText(code);

    await page.getByRole('button', { name: 'Megérkeztem' }).click();
    await expect(
        page.getByRole('heading', { name: 'Köszönjük, jelezte érkezését!' }),
    ).toBeVisible();
    await expect(page.getByText(code, { exact: true })).toBeVisible();

    await page.reload();
    await expect(
        page.getByRole('heading', { name: 'Érkezését már jelezte' }),
    ).toBeVisible();

    // Adatvédelem (6.): a saját kisállat látszik (a forrásellenőrzés tehát lát props-ot), a panasz és más vizit nem.
    expect(await pageSource(page)).toContain(arrivable.petName);
    await expectNoLeak(page, [
        arrivable.note,
        tooEarly.petName,
        tooEarly.email,
        pending.petName,
        pending.email,
    ]);

    const [firstArrival] = arrivals(arrivable.email);
    const xsrf = (await page.context().cookies()).find(
        (cookie) => cookie.name === 'XSRF-TOKEN',
    );
    const second = await page.request.post(arrivable.arrivalUrl, {
        headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf!.value) },
        maxRedirects: 0,
    });
    // Átirányítás vissza az érkezési oldalra: a kérés célba ért (nem 419-es CSRF- vagy 429-es korláthiba).
    expect([302, 303]).toContain(second.status());
    expect(arrivals(arrivable.email)).toEqual([firstArrival]);

    await staff.reload();
    // Várakozó jegyenként egy választható címke; a kód a csonkon betűnként olvasható („H 8 8 C”), ezért a szövegére szűrünk.
    await expect(
        waitingList(staff)
            .locator('label')
            .filter({ has: staff.getByRole('radio') })
            .filter({ hasText: code }),
    ).toHaveCount(1);
});

test('QR-érkezés: matrica › „Van időpontom” › hibás név (nincs foglalási adat) › „bödri ” › siker', async ({
    page,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { arrivable, tooEarly, pending } = fixture.appointments;
    const code = codeFrom(
        await waitForMessage(arrivable.email, 'Visszaigazolt időpont'),
    );
    const others = [
        arrivable.note,
        tooEarly.petName,
        tooEarly.email,
        tooEarly.note,
        pending.petName,
        pending.email,
    ];

    await page.goto(`${publicEntrance}/erkezes`);
    await pick(page, 'Van időpontom');
    await expect(page).toHaveURL(/\/erkezes\/idoponttal$/);

    await page.getByLabel('Behívókód').fill(code);
    await expect(page.getByLabel('Behívókód')).toHaveValue(code);
    await page.getByLabel('Kisállat neve').fill('Rexi');
    await page.getByRole('button', { name: 'Megérkeztem' }).click();
    await expect(page.getByText('A kód és a név nem egyezik.')).toBeVisible();
    await expectNoLeak(page, [
        arrivable.petName,
        arrivable.email,
        'Próba Gazdi',
        ...others,
    ]);
    expect(arrivals(arrivable.email)).toHaveLength(0);

    // A kitöltött kódmezőbe beillesztett teljes kód felülírja a régit (04/16: korábban XDNY → XDNX lett belőle).
    const codeField = page.getByLabel('Behívókód');
    await expect(codeField).toHaveValue(code);
    await codeField.focus();
    await codeField.evaluate((input, pasted) => {
        const clipboardData = new DataTransfer();
        clipboardData.setData('text/plain', pasted);
        input.dispatchEvent(
            new ClipboardEvent('paste', {
                clipboardData,
                bubbles: true,
                cancelable: true,
            }),
        );
    }, code);
    await expect(codeField).toHaveValue(code);
    await page.getByLabel('Kisállat neve').fill('bödri ');
    await page.getByRole('button', { name: 'Megérkeztem' }).click();
    await expect(
        page.getByRole('heading', { name: 'Köszönjük, jelezte érkezését!' }),
    ).toBeVisible();
    expect(await pageSource(page)).toContain(code);
    await expectNoLeak(page, others);
    expect(arrivals(arrivable.email)).toHaveLength(1);
});
