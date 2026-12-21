import { test } from '@playwright/test';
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
    bookByStaff,
    codeFrom,
    decide,
    expect,
    expectConfirmed,
    expectPending,
    liveTicketCount,
    mobile,
    owner,
    publicEntrance,
    staffPage,
} from './support';

/**
 * ATVETEL 04 · 2.: automatikus módban egy visszaigazolás; kézi módban előbb csak átvételi levél, elfogadás után egy
 * végleges levél kóddal és linkkel; elutasítás után kód nélküli levél, és nincs aktív kód. A levelek a Mailpitből,
 * csak a próba saját (runId-s) címére szűrve.
 */
test.use(mobile);
test.describe.configure({ timeout: 180_000 });
test.beforeEach(({ context }) => void guardExternalRequests(context));
test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

test('Automatikus mód: pontosan egy visszaigazoló levél, benne a kód és az érkezési link', async ({
    page,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = owner(fixture.runId, 'auto', 'Pamacs');

    await bookByStaff(
        page,
        fixture.staff.a.name,
        fixture.services.automatic,
        who,
    );
    await expectConfirmed(page);

    const mail = await waitForMessage(who.email, 'Visszaigazolt időpont');
    const code = codeFrom(mail);
    expect(arrivalLinkFrom(mail).startsWith(`${publicEntrance}/erkezes/`)).toBe(
        true,
    );
    await expect(page.getByText(code, { exact: true })).toBeVisible();
    expect(await messagesTo(who.email)).toHaveLength(1);
});

test('Kézi mód: előbb csak átvételi levél, elfogadás után egy végleges levél kóddal és linkkel', async ({
    page,
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = owner(fixture.runId, 'kezi', 'Folti');

    const day = await bookByStaff(
        page,
        fixture.staff.a.name,
        fixture.services.manual,
        who,
    );
    await expectPending(page);

    const received = await waitForMessage(who.email, 'Kérelmét megkaptuk');
    expect(received.Text).not.toContain('BEHÍVÓKÓD');
    expect(received.Text).not.toContain('/erkezes/');
    expect(await messagesTo(who.email)).toHaveLength(1);
    expect(liveTicketCount(who.email)).toBe(0);

    const staff = await staffPage(browser, fixture.staff.a);
    await staff.goto(`/nap?datum=${day}`);
    await decide(staff, who.petName, 'Elfogadás');

    const final = await waitForMessage(who.email, 'Visszaigazolt időpont');
    expect(codeFrom(final)).toMatch(/^[A-Z0-9]{4}$/);
    const all = await messagesTo(who.email);
    expect(all).toHaveLength(2);
    expect(
        all.filter((message) =>
            message.Subject.includes('Visszaigazolt időpont'),
        ),
    ).toHaveLength(1);
    expect(liveTicketCount(who.email)).toBe(1);

    // A gazdi a linket kívülről nyitja meg: a belső bejáraton végzett elfogadás után is a nyilvános címre kell mutatnia.
    expect(arrivalLinkFrom(final)).toMatch(
        new RegExp(`^${publicEntrance}/erkezes/`),
    );
});

test('Elutasítás: kód nélküli elutasító levél, a napi nézetben a vizitnek nincs kódja', async ({
    page,
    browser,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = owner(fixture.runId, 'elutasitas', 'Bundi');

    const day = await bookByStaff(
        page,
        fixture.staff.a.name,
        fixture.services.manual,
        who,
    );
    await expectPending(page);
    await waitForMessage(who.email, 'Kérelmét megkaptuk');

    const staff = await staffPage(browser, fixture.staff.a);
    await staff.goto(`/nap?datum=${day}`);
    await decide(staff, who.petName, 'Elutasítás');

    const rejected = await waitForMessage(who.email, 'Elutasított kérelem');
    expect(rejected.Text).not.toContain('BEHÍVÓKÓD');
    expect(rejected.Text).not.toContain('/erkezes/');
    expect(await messagesTo(who.email)).toHaveLength(2);
    expect(liveTicketCount(who.email)).toBe(0);

    await staff.goto(`/nap?datum=${day}`);
    const row = staff.getByRole('listitem').filter({ hasText: who.petName });
    await row.getByRole('button', { expanded: false }).first().click();
    await expect(
        staff.getByRole('region', { name: `Részletek: ${who.petName}` }),
    ).toContainText('Nincs érvényes kód.');
});
