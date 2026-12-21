import { test, type Page } from '@playwright/test';
import { expect, staffPage } from './atvetel04/support';
import { prepareScenario, type WaitingRoomFixture } from './support/prepare';

/*
 * Demó-visszajelzés 01: a napléptető nyilai léptetéskor és dátumválasztáskor nem mozdulnak el (±1 px),
 * pedig a fejléc dátumszövegének szélessége napról napra változik.
 */
test.describe.configure({ timeout: 120_000 });

type Spot = { prev: { x: number; y: number }; next: { x: number; y: number } };

async function arrows(page: Page): Promise<Spot> {
    const box = async (name: string) => {
        const { x, y } = (await page
            .getByRole('link', { name })
            .boundingBox())!;

        return { x, y };
    };

    return { prev: await box('Előző nap'), next: await box('Következő nap') };
}

for (const viewport of [
    { width: 390, height: 844 },
    { width: 1024, height: 768 },
]) {
    test(`A napléptető nyilai helyben maradnak, ${viewport.width} px`, async ({
        browser,
    }) => {
        const fixture = prepareScenario<WaitingRoomFixture>('WaitingRoom');
        const page = await staffPage(browser, fixture.staff.a);
        await page.setViewportSize(viewport);
        const start = await arrows(page);
        const titles: string[] = [];

        const expectStill = async (step: string) => {
            const title = await page
                .getByRole('heading', { level: 1 })
                .innerText();
            titles.push(title);
            const now = await arrows(page);
            const drift = Math.max(
                ...(['prev', 'next'] as const).flatMap((arrow) => [
                    Math.abs(now[arrow].x - start[arrow].x),
                    Math.abs(now[arrow].y - start[arrow].y),
                ]),
            );
            expect
                .soft(
                    drift,
                    `${step}: „${title}” ${JSON.stringify(now)} ≠ ${JSON.stringify(start)}`,
                )
                .toBeLessThanOrEqual(1);
        };

        for (let step = 1; step <= 3; step++) {
            const before = page.url();
            await page.getByRole('link', { name: 'Következő nap' }).click();
            await expect(page).not.toHaveURL(before);
            await expectStill(`${step}. léptetés`);
        }

        // Dátumválasztó: a natív mező változása ugyanúgy navigál (hosszú hónapnév, hosszú napnév).
        await page.locator('input[type=date]').fill('2027-09-30');
        await expect(page).toHaveURL(/datum=2027-09-30/);
        await expectStill('dátumválasztó');

        expect(new Set(titles).size).toBe(titles.length);
    });
}
