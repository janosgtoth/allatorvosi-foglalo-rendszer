import { test, type Page } from '@playwright/test';
import {
    arrivalLinkFrom,
    messagesTo,
    waitForMessage,
} from '../support/mailpit';
import {
    guardExternalRequests,
    takeBlockedRequests,
} from '../support/external-guard';
import { prepareScenario, type Atvetel04Fixture } from '../support/prepare';
import {
    codeFrom,
    decide,
    expect,
    pageSource,
    publicEntrance,
    staffPage,
    waitingList,
} from './support';

/**
 * ATVETEL 04 · 5.: a munkatársi napi nézet (belső bejárat, 1024 × 768) és az admin. A gazdi levelei a Mailpitből,
 * csak a futás saját (runId-s) címére szűrve. A jegyműveletek a 05/03 ágai, a kézi foglalás és az átfoglalás a 04/12-é.
 */
test.describe.configure({ timeout: 180_000 });
test.beforeEach(({ context }) => void guardExternalRequests(context));
test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

const tablet = { width: 1024, height: 768 };
const spaced = (code: string) => code.split('').join(' ');
/** A holnapi nap (ÉÉÉÉ-HH-NN) a rendelő időzónájában. */
const tomorrow = () =>
    new Date(Date.now() + 86_400_000).toLocaleDateString('sv-SE', {
        timeZone: 'Europe/Budapest',
    });

async function toast(page: Page, message: string): Promise<void> {
    await expect(page.getByText(message, { exact: true })).toBeVisible();
}

/** A vizit sora a napi nézetben (a sor szövege a kisállat nevét tartalmazza). */
function row(page: Page, petName: string) {
    return page.getByRole('listitem').filter({ hasText: petName });
}

/** POST a ticket-útvonalra a „Saját” rész gombjával; megvárja a sikeres választ. */
async function ownTicketAction(
    page: Page,
    label: string,
    code: string,
    slug: string,
): Promise<void> {
    const [response] = await Promise.all([
        page.waitForResponse(
            (candidate) =>
                candidate.request().method() === 'POST' &&
                candidate.url().endsWith(`/${slug}`),
        ),
        page
            .getByRole('region', { name: 'Saját' })
            .getByRole('button', {
                name: new RegExp(`^${label}\\s*:\\s*${code}$`),
            })
            .click(),
    ]);
    expect(response.status()).toBeLessThan(400);
}

test('5. pont: elfogadás, elutasítás, érkeztetés, behívás, ismétlés, ellátás kezdete és vége egy napi nézetből', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { approve, reject, arrivable } = fixture.appointments;
    const code = codeFrom(
        await waitForMessage(arrivable.email, 'Visszaigazolt időpont'),
    );
    const staff = await staffPage(browser, fixture.staff.a);
    await staff.setViewportSize(tablet);

    await decide(staff, approve.petName, 'Elfogadás');
    await toast(staff, 'Elfogadva. A gazdi visszaigazoló e-mailt kap.');
    await expect(row(staff, approve.petName)).toContainText('Visszaigazolva');
    const approved = await waitForMessage(
        approve.email,
        'Visszaigazolt időpont',
    );
    expect(codeFrom(approved)).toMatch(/^[A-Z0-9]{4}$/);

    await decide(staff, reject.petName, 'Elutasítás');
    await toast(staff, 'Elutasítva.');
    // A felszabadult vizit a listából is eltűnik; a jelölőnégyzettel visszahozható.
    await expect(row(staff, reject.petName)).toHaveCount(0);
    await staff.getByLabel(/^Lemondottak mutatása/).check();
    await expect(row(staff, reject.petName)).toContainText('Elutasítva');
    await staff.getByLabel(/^Lemondottak mutatása/).uncheck();
    await waitForMessage(reject.email, 'Elutasított kérelem');

    await row(staff, arrivable.petName)
        .getByRole('button', { name: /^Érkeztetés/ })
        .click();
    await toast(staff, 'Érkeztetve.');
    // A rádiógomb neve a kóddal kezdődik („M W P E Előjegyzés 14:01 …”); a `has` belső lokátora a címkéhez relatív.
    const entry = staff.getByRole('radio', {
        name: new RegExp(`^${spaced(code)}`),
    });
    await expect(waitingList(staff).getByRole('radio')).toHaveCount(1);
    await expect(waitingList(staff).locator(entry)).toHaveCount(1);

    await waitingList(staff).locator('label').filter({ has: entry }).click();
    await staff.getByRole('button', { name: `${code} behívása` }).click();
    const own = staff.getByRole('region', { name: 'Saját' });
    await expect(own).toContainText(spaced(code));
    await expect(own).toContainText('Behívva');

    await ownTicketAction(staff, 'Ismétlés', code, 'ismetles');
    await expect(own).toContainText('Behívva');

    await ownTicketAction(staff, 'Ellátás kezdete', code, 'ellatas-kezdete');
    await expect(own).toContainText('Ellátás alatt');

    await ownTicketAction(staff, 'Ellátás vége', code, 'ellatas-vege');
    // Saját jegy nélkül a „Saját” rész el is tűnik.
    await expect(own.getByText(spaced(code))).toHaveCount(0);
    await expect(row(staff, arrivable.petName)).toContainText('Ellátva');
    expect(staff.url()).toMatch(/\/nap$/);
});

test('Admin a másik orvos távollétében: Össznézet függő szűrője › napi nézet › elfogadás, levél a Mailpitben', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { pending } = fixture.appointments;
    const admin = await staffPage(browser, fixture.admin);
    await admin.setViewportSize(tablet);

    await admin.goto('/admin/osszesites?allapot=pending');
    // A kérelem holnapra szól; B ma szabadságon van.
    await admin.getByRole('link', { name: 'Következő nap' }).click();
    await expect(admin).toHaveURL(
        new RegExp(
            `datum=${tomorrow()}.*allapot=pending|allapot=pending.*datum=${tomorrow()}`,
        ),
    );
    // B kérelme holnap 10:00-kor (a fixture-ben az egyetlen ilyen).
    await admin
        .getByRole('link', {
            name: /^Oltás, 10:00.*megnyitás a napi nézetben$/,
        })
        .click();
    await expect(admin).toHaveURL(/\/nap\?.*munkatars=/);
    await expect(
        admin.getByRole('heading', { level: 2, name: fixture.staff.b.name }),
    ).toBeVisible();
    await expect(row(admin, pending.petName)).toBeVisible();

    await decide(admin, pending.petName, 'Elfogadás');
    await toast(admin, 'Elfogadva. A gazdi visszaigazoló e-mailt kap.');
    const mail = await waitForMessage(pending.email, 'Visszaigazolt időpont');
    expect(codeFrom(mail)).toMatch(/^[A-Z0-9]{4}$/);
    expect(arrivalLinkFrom(mail).startsWith(`${publicEntrance}/erkezes/`)).toBe(
        true,
    );
});

test('Lemondás, átfoglalás és kézi foglalás a napi nézetből (04/12): új kód, a régi link érvénytelen', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { arrivable, tooEarly } = fixture.appointments;
    const oldCode = codeFrom(
        await waitForMessage(tooEarly.email, 'Visszaigazolt időpont'),
    );
    const staff = await staffPage(browser, fixture.staff.a);
    await staff.setViewportSize(tablet);

    // Lemondás: a részletek között, megerősítéssel.
    await row(staff, arrivable.petName)
        .getByRole('button', { expanded: false })
        .first()
        .click();
    await staff
        .getByRole('region', { name: `Részletek: ${arrivable.petName}` })
        .getByRole('button', { name: /^Lemondás/ })
        .click();
    await staff
        .getByRole('dialog')
        .getByRole('button', { name: /^Lemond/ })
        .click();
    await toast(staff, 'Lemondva.');
    await expect(row(staff, arrivable.petName)).toHaveCount(0);
    await waitForMessage(arrivable.email, 'Lemondott időpont');

    // Átfoglalás holnapra, az első szabad kezdésre.
    await row(staff, tooEarly.petName)
        .getByRole('button', { expanded: false })
        .first()
        .click();
    await staff
        .getByRole('region', { name: `Részletek: ${tooEarly.petName}` })
        .getByRole('button', { name: /^Átfoglalás/ })
        .click();
    const dialog = staff.getByRole('dialog');
    await dialog.getByLabel('Nap').fill(tomorrow());
    await dialog
        .getByRole('group', { name: 'Új kezdés' })
        .locator('label')
        .first()
        .click();
    await dialog
        .getByRole('button', { name: 'Átfoglalás', exact: true })
        .click();
    await toast(staff, 'Átfoglalva. A gazdi e-mailt kap az új időponttal.');

    const moved = await waitForMessage(tooEarly.email, 'Új időpont');
    const newCode = codeFrom(moved);
    expect(newCode).not.toBe(oldCode);
    const newLink = arrivalLinkFrom(moved);
    expect(newLink).not.toBe(tooEarly.arrivalUrl);

    const owner = await browser.newPage();
    await owner.goto(tooEarly.arrivalUrl);
    await expect(
        owner.getByRole('heading', { name: 'Ez a link már nem érvényes' }),
    ).toBeVisible();
    await expect(
        owner.getByRole('button', { name: 'Megérkeztem' }),
    ).toHaveCount(0);
    expect(await pageSource(owner)).not.toContain(oldCode);
    // Az új link él: holnapi vizitnél még korai, de érvényes.
    await owner.goto(newLink);
    await expect(
        owner.getByRole('heading', { name: 'Még korai jelezni az érkezést' }),
    ).toBeVisible();
    await owner.close();

    await staff.goto(`/nap?datum=${tomorrow()}`);
    await expect(row(staff, tooEarly.petName)).toContainText('Visszaigazolva');

    // Kézi foglalás e-mail nélkül a mai nap első szabad sorára.
    await staff.goto('/nap');
    await staff
        .getByRole('button', { name: /^Foglalás/ })
        .first()
        .click();
    const booking = staff.getByRole('dialog');
    // A kezdés és a vég előre kitöltve: a sor első jövőbeli 5 perce, a vég a vizittípus hossza szerint.
    await expect(booking.getByLabel('Kezdés')).toHaveText(/^\d\d:\d\d$/);
    await expect(booking.getByLabel('Vége')).toHaveText(/^\d\d:\d\d$/);
    await booking
        .getByRole('group', { name: 'Járt már nálunk?' })
        .locator('label')
        .filter({ hasText: /^Igen$/ })
        .click();
    await booking.getByLabel('Gazdi neve').fill('Kézi Próba');
    await booking.getByLabel('Kisállat neve').fill('Telefonos');
    await booking.getByRole('button', { name: 'Időpont foglalása' }).click();
    await toast(staff, 'Foglalás rögzítve.');
    await expect(
        staff.getByRole('region', { name: 'Részletek: Telefonos' }),
    ).toBeVisible();
    expect(await messagesTo(tooEarly.email)).toHaveLength(2);
});

test('Admin › Levélhibák: a sikertelen levél látszik, címjavítás után kimegy és eltűnik a listából', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const { failedMail } = fixture.appointments;
    const fixed = failedMail.email.replace('-hibas@', '-javitott@');
    const admin = await staffPage(browser, fixture.admin);
    await admin.setViewportSize(tablet);

    await admin.goto('/admin/levelhibak');
    const failures = admin.getByRole('table', { name: 'Sikertelen küldések' });
    const failure = failures
        .getByRole('row')
        .filter({ hasText: failedMail.email });
    await expect(failure).toContainText('Visszaigazolás');

    await failure.getByRole('button', { name: 'Cím javítása' }).click();
    await admin.getByLabel('Javított e-mail-cím').fill(fixed);
    await admin.getByRole('button', { name: 'Mentés és újraküldés' }).click();

    const mail = await waitForMessage(fixed, 'Visszaigazolt időpont');
    expect(codeFrom(mail)).toMatch(/^[A-Z0-9]{4}$/);
    expect(await messagesTo(failedMail.email)).toHaveLength(0);
    await expect(
        failures.getByRole('row').filter({ hasText: failedMail.email }),
    ).toHaveCount(0);
    await expect(
        admin.getByText('Nincs sikertelen küldés.', { exact: false }),
    ).toBeVisible();
});

test('A munkatársi sáv 768 × 1024-en és 1024 × 768-on egy sorban fér el, a felhasználói menü nem törik le', async ({
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const staff = await staffPage(browser, fixture.staff.a);

    for (const viewport of [{ width: 768, height: 1024 }, tablet]) {
        await staff.setViewportSize(viewport);
        const bar = staff.locator('header').first();
        const title = bar.getByRole('heading', { level: 1 });
        const menu = bar.getByRole('button', { name: fixture.staff.a.name });
        // A sáv egy sora: a cím és a menü függőlegesen ugyanott, a sáv nem magasabb egy sornál (min-h-16 + margó).
        const [barBox, titleBox, menuBox] = await Promise.all([
            bar.boundingBox(),
            title.boundingBox(),
            menu.boundingBox(),
        ]);
        console.log(
            `${viewport.width}×${viewport.height}: sáv ${barBox!.height} px, cím y=${titleBox!.y}, menü y=${menuBox!.y}`,
        );
        expect(barBox!.height).toBeLessThanOrEqual(72);
        expect(
            Math.abs(
                titleBox!.y +
                    titleBox!.height / 2 -
                    (menuBox!.y + menuBox!.height / 2),
            ),
        ).toBeLessThan(8);
        expect(menuBox!.x + menuBox!.width).toBeLessThanOrEqual(viewport.width);
    }
});
