import { test } from '@playwright/test';
import {
    guardExternalRequests,
    takeBlockedRequests,
} from '../support/external-guard';
import { prepareScenario, type Atvetel04Fixture } from '../support/prepare';
import {
    expect,
    expectConfirmed,
    expectNoLeak,
    expectPending,
    fillDetails,
    firstSlot,
    mobile,
    owner,
    pick,
    submitButton,
    toSummary,
    visitCount,
} from './support';

/**
 * ATVETEL 04 · 1.: a három keresési út a gazdi telefonján, a faj szabálya, az újratöltés, a vissza gomb és a dupla
 * kattintás. Minden próba saját forgatókönyvvel és runId-s címmel indul.
 */
test.use(mobile);
test.describe.configure({ timeout: 180_000 });
test.beforeEach(({ context }) => void guardExternalRequests(context));
test.afterEach(() => expect(takeBlockedRequests()).toEqual([]));

test('Vizittípus szerint: kategória › szolgáltatás › munkatárs › időpont › adatlap › összesítő › visszaigazolás', async ({
    page,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = owner(fixture.runId, 'tipus', 'Pamacs');
    const { arrivable, tooEarly, pending } = fixture.appointments;

    await page.goto('/');
    await pick(page, 'Vizit típusa szerint');
    await pick(page, 'Vizsgálatok');
    await pick(page, fixture.services.automatic);
    await pick(page, fixture.staff.a.name);
    await firstSlot(page, fixture.staff.a.name).click();
    await fillDetails(page, who);
    await expect(page).toHaveURL(/\/foglalas\/osszesites$/);
    await submitButton(page).click();

    await expectConfirmed(page);
    expect(visitCount(who.email)).toBe(1);

    // Adatvédelem (6.): az eredményoldalon a saját kisállat igen, a panasz és más vizit adata nem.
    await expect(page.getByText(who.petName)).toBeVisible();
    await expectNoLeak(page, [
        who.note,
        arrivable.petName,
        tooEarly.petName,
        pending.petName,
        arrivable.email,
        tooEarly.email,
        pending.email,
        arrivable.note,
    ]);
});

test('Munkatárs szerint: munkatárs › szolgáltatás › időpont › adatlap › összesítő › kézi kérelem', async ({
    page,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = owner(fixture.runId, 'munkatars', 'Folti');

    await toSummary(page, fixture.staff.a.name, fixture.services.manual, who);
    await submitButton(page).click();

    await expectPending(page);
    expect(visitCount(who.email)).toBe(1);
});

test('Legkorábbi időpont: szolgáltatás › találat („Bárki”) › adatlap › összesítő › visszaigazolás', async ({
    page,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = owner(fixture.runId, 'legkorabbi', 'Bundi');

    await page.goto('/');
    await pick(page, 'Legkorábbi időpont');
    await pick(page, fixture.services.automatic);

    // B ma szabadságon van, így az első találat A-é; a hivatkozás a „Bárki” módot viszi tovább (04/17).
    const earliest = page
        .getByRole('link', { name: fixture.staff.a.name })
        .first();
    await expect(earliest).toHaveAttribute('href', /[?&]mod=barki(&|$)/);
    await earliest.click();
    await fillDetails(page, who);
    await expect(page).toHaveURL(/\/foglalas\/osszesites$/);
    await submitButton(page).click();

    await expectConfirmed(page);
    expect(visitCount(who.email)).toBe(1);
});

test('Új állatnál a faj nem hagyható ki, visszatérőnél nincs ilyen mező', async ({
    page,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = { ...owner(fixture.runId, 'faj', 'Csoki'), returning: false };

    await page.goto('/');
    await pick(page, 'Munkatárs szerint');
    await pick(page, fixture.staff.a.name);
    await pick(page, fixture.services.automatic);
    await firstSlot(page, fixture.staff.a.name).click();

    await fillDetails(page, who);
    await expect(page.getByRole('group', { name: 'Állatfaj' })).toContainText(
        'Az állatfaj megadása kötelező.',
    );
    await expect(page).toHaveURL(/\/foglalas\/adatok$/);

    await fillDetails(page, { ...who, returning: true });
    await expect(page).toHaveURL(/\/foglalas\/osszesites$/);
    await expect(page.getByRole('group', { name: 'Állatfaj' })).toHaveCount(0);
    expect(visitCount(who.email)).toBe(0);
});

test('Az eredményoldal újratöltése és a vissza gomb utáni ismételt beküldés sem foglal újra', async ({
    page,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = owner(fixture.runId, 'ujratoltes', 'Mazsola');

    await toSummary(
        page,
        fixture.staff.a.name,
        fixture.services.automatic,
        who,
    );
    await submitButton(page).click();
    await expectConfirmed(page);

    await page.reload();
    await expectConfirmed(page);
    expect(visitCount(who.email)).toBe(1);

    await page.goBack();
    await expect(page).toHaveURL(/\/foglalas\/osszesites$/);
    await submitButton(page).click();
    await expectConfirmed(page);
    expect(visitCount(who.email)).toBe(1);
});

test('Dupla kattintás a beküldés gombján is egy vizitet ad', async ({
    page,
}) => {
    const fixture = prepareScenario<Atvetel04Fixture>('Atvetel04');
    const who = owner(fixture.runId, 'dupla', 'Pötyi');

    await toSummary(
        page,
        fixture.staff.a.name,
        fixture.services.automatic,
        who,
    );
    await submitButton(page).dblclick();

    await expectConfirmed(page);
    expect(visitCount(who.email)).toBe(1);
});
