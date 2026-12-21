import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import {
    expect as baseExpect,
    type Browser,
    type Locator,
    type Page,
} from '@playwright/test';
import { guarded } from '../support/external-guard';
import type { MailpitMessage } from '../support/mailpit';
import type { Login } from '../support/prepare';

export const publicEntrance = 'http://127.0.0.1:8091';
export const internalEntrance = 'http://127.0.0.1:8090';

/** A közös E2E-környezet párhuzamos terhelés mellett lassú lehet: a várakozási határ nagyobb, a próba ugyanaz. */
export const expect = baseExpect.configure({ timeout: 15_000 });

/** A gazdi telefonja: 390 × 844, érintéses, a nyilvános bejáraton. */
export const mobile = {
    baseURL: publicEntrance,
    viewport: { width: 390, height: 844 },
    hasTouch: true,
    isMobile: true,
};

export type Owner = {
    ownerName: string;
    petName: string;
    email: string;
    note: string;
    returning: boolean;
};

/** A próba saját gazdija: a cím a futás runId-jét és a próba címkéjét viseli, így más próba levelei nem keverednek bele. */
export function owner(runId: string, tag: string, petName: string): Owner {
    return {
        ownerName: 'Próba Gazdi',
        petName,
        email: `gazdi-${runId}-${tag}@example.test`,
        note: `Panasz-${tag}: köhög`,
        returning: true,
    };
}

function sql(query: string): string {
    return execFileSync(
        'docker',
        [
            'compose',
            'exec',
            '-T',
            '-e',
            'PGOPTIONS=-c default_transaction_read_only=on',
            'db',
            'psql',
            '-U',
            'foglalo',
            '-d',
            'foglalo_test',
            '-Atc',
            query,
        ],
        { cwd: resolve(import.meta.dirname, '../../..'), encoding: 'utf8' },
    ).trim();
}

function emailLiteral(email: string): string {
    if (!/^[\w.@+-]+$/.test(email)) {
        throw new Error(`Váratlan cím a lekérdezéshez: ${email}`);
    }

    return `'${email}'`;
}

const ticketsOf = (email: string) =>
    `from tickets t join booking_details d on d.appointment_id = t.appointment_id where d.email = ${emailLiteral(email)}`;

/** Csak olvasó lekérdezés a foglalo_test-en: a címhez tartozó vizitek száma. */
export function visitCount(email: string): number {
    return Number(
        sql(
            `select count(*) from booking_details where email = ${emailLiteral(email)}`,
        ),
    );
}

/** A címhez tartozó élő (reserved, waiting, called, serving) jegyek száma. */
export function liveTicketCount(email: string): number {
    return Number(
        sql(
            `select count(*) ${ticketsOf(email)} and t.status in ('reserved', 'waiting', 'called', 'serving')`,
        ),
    );
}

/** A címhez tartozó jegyek rögzített érkezési ideje (érkezésenként egy sor). */
export function arrivals(email: string): string[] {
    return sql(
        `select t.arrived_at ${ticketsOf(email)} and t.arrived_at is not null`,
    )
        .split('\n')
        .filter(Boolean);
}

/** A levél szöveges változatából a behívókód. */
export function codeFrom(message: MailpitMessage): string {
    const code = message.Text.match(/BEHÍVÓKÓD: ([A-Z0-9]{4})/)?.[1];

    if (code === undefined) {
        throw new Error(`Nincs behívókód a levélben: ${message.Subject}`);
    }

    return code;
}

/** A gazdinak küldött oldal teljes forrása: a HTML és az Inertia-oldal állapota (props), ékezetek szerint visszafejtve. */
export async function pageSource(page: Page): Promise<string> {
    const state = await page.evaluate(() =>
        JSON.stringify(window.history.state),
    );

    return (await page.content()) + state;
}

/** A gazdi oldalán nem szerepelhet más vizit adata, panasz vagy más e-mail-címe. */
export async function expectNoLeak(
    page: Page,
    forbidden: string[],
): Promise<void> {
    const source = await pageSource(page);

    for (const value of forbidden) {
        expect(source, `Nem szerepelhet: ${value}`).not.toContain(value);
    }
}

/** Munkatárs a belső bejáraton, saját (asztali) böngészőkontextusban: a 127.0.0.1 sütijei portfüggetlenek. */
export async function staffPage(
    browser: Browser,
    account: Login,
): Promise<Page> {
    const context = await guarded(
        browser.newContext({
            baseURL: internalEntrance,
            viewport: { width: 1280, height: 900 },
            // A fájl szintű mobil beállítás (test.use) különben ide is öröklődne.
            isMobile: false,
            hasTouch: false,
            locale: 'hu-HU',
            timezoneId: 'Europe/Budapest',
        }),
    );
    const page = await context.newPage();

    await page.goto('/login');
    await page.getByLabel('E-mail-cím').fill(account.email);
    await page.getByLabel('Jelszó', { exact: true }).fill(account.password);
    await page
        .getByRole('button', { name: 'Bejelentkezés', exact: true })
        .click();
    await expect(page).toHaveURL(/\/nap$/);

    return page;
}

/** Elbírálás a nyitott napi nézetben, a kérelem sorából, megerősítő ablakkal. */
export async function decide(
    staff: Page,
    petName: string,
    action: 'Elfogadás' | 'Elutasítás',
): Promise<void> {
    // A gomb neve „Elbírálás : Folti” (a képernyőolvasós tárgy külön elem), ezért a sorra szűrünk.
    const row = staff.getByRole('listitem').filter({ hasText: petName });
    await row.getByRole('button', { name: /^Elbírálás/ }).click();
    await row.getByRole('button', { name: new RegExp(`^${action}`) }).click();
    await staff
        .getByRole('dialog')
        .getByRole('button', { name: action, exact: true })
        .click();
    await expect(staff.getByRole('dialog')).toHaveCount(0);
}

/** A munkatárs várólistája (jobb oldali sáv a napi nézetben). */
export function waitingList(staff: Page): Locator {
    return staff.getByRole('complementary', { name: 'Várólista' });
}

/** Rádiógomb-választás az adatlapon: a natív input rejtett, a címkéje az érinthető felület. */
async function chooseRadio(page: Page, text: string): Promise<void> {
    await page
        .locator('label')
        .filter({ hasText: new RegExp(`^${text}$`) })
        .click();
}

/** Az adatlap kitöltése és elküldése; új állatnál a faj a `species` (felirat), ha megadjuk. */
export async function fillDetails(
    page: Page,
    who: Owner,
    species?: string,
): Promise<void> {
    await expect(page).toHaveURL(/\/foglalas\/adatok$/);
    await chooseRadio(page, who.returning ? 'Igen' : 'Nem');
    await page.getByLabel('Gazdi neve').fill(who.ownerName);
    await page.getByLabel('Kisállat neve').fill(who.petName);

    if (species !== undefined) {
        await chooseRadio(page, species);
    }

    await page.getByLabel('E-mail-cím').fill(who.email);
    await page.getByLabel('Panasz rövid leírása').fill(who.note);
    await page.getByRole('button', { name: 'Tovább az összesítéshez' }).click();
}

/**
 * Választás a foglalás egy lépésében: a link neve a címmel kezdődik. Így a kattintás megvárja a következő oldalt
 * (az előző oldal részletszövegében, pl. „Oltás, Betegvizsgálat”, a cím nem az elején áll).
 */
export async function pick(page: Page, title: string): Promise<void> {
    const escaped = title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    await page.getByRole('link', { name: new RegExp(`^${escaped}`) }).click();
}

/** A munkatárs szakaszának első szabad időpontja a napi rácson. */
export function firstSlot(page: Page, staffName: string): Locator {
    return page
        .getByRole('region', { name: staffName })
        .getByRole('link')
        .first();
}

export function submitButton(page: Page): Locator {
    return page.getByRole('button', {
        name: /^(Időpont foglalása|Kérelem elküldése)$/,
    });
}

/**
 * „Munkatárs szerint” út a munkatárs első szabad időpontjáig, majd az adatlap; a végén az összesítő látszik.
 * Ha ma nincs szabad időpont (a kézi kérelem határideje miatt), a „Következő szabad nap” gombbal lép tovább.
 * A választott kezdés napja (ÉÉÉÉ-HH-NN) a visszatérési érték, a személyzet napi nézetéhez.
 */
export async function toSummary(
    page: Page,
    staffName: string,
    service: string,
    who: Owner,
): Promise<string> {
    await page.goto('/');
    await pick(page, 'Munkatárs szerint');
    await pick(page, staffName);
    await pick(page, service);

    const slot = firstSlot(page, staffName);
    const nextDay = page.getByRole('link', { name: /^Következő szabad nap/ });
    await expect(slot.or(nextDay)).toBeVisible();

    if (await nextDay.isVisible()) {
        await nextDay.click();
    }

    const href = (await slot.getAttribute('href'))!;
    await slot.click();
    await fillDetails(page, who);
    await expect(page).toHaveURL(/\/foglalas\/osszesites$/);

    return new URL(href, publicEntrance).searchParams
        .get('kezdes')!
        .slice(0, 10);
}

/** Foglalás „Munkatárs szerint” úton, beküldésig; a kezdés napja a visszatérési érték. */
export async function bookByStaff(
    page: Page,
    staffName: string,
    service: string,
    who: Owner,
): Promise<string> {
    const day = await toSummary(page, staffName, service, who);
    await submitButton(page).click();
    await expect(page).toHaveURL(/\/foglalas\/eredmeny$/);

    return day;
}

/** Visszaigazolt eredményoldal; a jegycsonk kódja. */
export async function expectConfirmed(page: Page): Promise<void> {
    await expect(page).toHaveURL(/\/foglalas\/eredmeny$/);
    await expect(page.getByText('Foglalását visszaigazoltuk.')).toBeVisible();
}

/** Kézi kérelem eredményoldala: nincs kód. */
export async function expectPending(page: Page): Promise<void> {
    await expect(page).toHaveURL(/\/foglalas\/eredmeny$/);
    await expect(
        page.getByRole('heading', { name: 'Kérelmét megkaptuk' }),
    ).toBeVisible();
}
