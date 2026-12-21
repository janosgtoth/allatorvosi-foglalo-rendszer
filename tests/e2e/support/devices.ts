import { expect, type Page } from '@playwright/test';

const screens = {
    kiosk: { path: '/sorszam', home: 'Nincs időpontom, kódot kérek' },
    display: { path: '/kijelzo', home: 'Kérjük, figyelje a kijelzőt!' },
} as const;

/**
 * A tablet párosítása a saját képernyőjén: a nem párosított oldalon beírja a kódot, és megvárja a kezdőképernyőt.
 */
export async function pairTablet(
    page: Page,
    code: string,
    profile: keyof typeof screens,
): Promise<void> {
    const screen = screens[profile];

    await page.goto(screen.path);
    await page.getByLabel('Párosítókód').fill(code);
    await page.getByRole('button', { name: 'Párosítás', exact: true }).click();
    await expect(page.getByText(screen.home)).toBeVisible();
}
