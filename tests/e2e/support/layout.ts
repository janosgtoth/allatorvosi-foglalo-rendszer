import type { Page } from '@playwright/test';

export type LayoutMeasurement = {
    /** Ennyi képponttal lóg túl jobbra a dokumentum vagy a legszélesebb látható elem a nézeten (0: nincs túlcsordulás). */
    overflowX: number;
    /** A túllógó látható elemek leírása, a hibaüzenethez. */
    overflowing: string[];
    /** A 48 px-nél alacsonyabb látható vezérlők leírása („button „Mentés” 36 px”). */
    smallTargets: string[];
};

/**
 * Az aktuális nézet mérése (ATVETEL 06/03). Vízszintes túlcsordulás: a dokumentum `scrollWidth`-je és azok a látható
 * elemek, amelyek jobb széle túllépi a nézetet. Kis célterület: a 48 px-nél alacsonyabb látható vezérlő; jelölőnégyzetnél
 * és rádiógombnál a körülvevő címke, kifeszített linknél a kártya a célterület. A képernyőolvasós (sr-only) és a rejtett
 * elemek kimaradnak.
 */
export async function measureLayout(page: Page): Promise<LayoutMeasurement> {
    return page.evaluate(() => {
        const describe = (element: Element, size: string) =>
            `${element.tagName.toLowerCase()} „${(element.getAttribute('aria-label') ?? element.textContent ?? '').trim().slice(0, 40)}” ${size}`;
        const viewportWidth = document.documentElement.clientWidth;
        let overflowX = Math.max(
            0,
            document.documentElement.scrollWidth - viewportWidth,
        );
        const overflowing: string[] = [];

        for (const element of document.body.querySelectorAll('*')) {
            const rect = element.getBoundingClientRect();

            if (
                rect.width <= 1 ||
                rect.height <= 1 ||
                rect.right <= viewportWidth + 0.5 ||
                getComputedStyle(element).visibility === 'hidden'
            ) {
                continue;
            }

            overflowX = Math.max(overflowX, rect.right - viewportWidth);
            overflowing.push(
                describe(element, `jobb széle ${Math.round(rect.right)} px`),
            );
        }

        const smallTargets: string[] = [];

        for (const element of document.querySelectorAll<HTMLElement>(
            'button, a[href], input:not([type=hidden]), select, textarea, [role=combobox], [role=tab]',
        )) {
            const rect = element.getBoundingClientRect();
            const isToggle =
                ['checkbox', 'radio'].includes(
                    element.getAttribute('type') ?? '',
                ) ||
                ['checkbox', 'radio'].includes(
                    element.getAttribute('role') ?? '',
                );
            // Kifeszített link (after:absolute after:inset-0): a célterület a pozícionált szülő, pl. az egész kártya.
            const isStretched =
                getComputedStyle(element, '::after').position === 'absolute';
            const target = isToggle
                ? (element.closest('label') ?? element)
                : isStretched
                  ? (element.offsetParent ?? element)
                  : element;
            const height = target.getBoundingClientRect().height;

            if (rect.width <= 1 || rect.height <= 1 || height >= 47.5) {
                continue;
            }

            smallTargets.push(describe(element, `${Math.round(height)} px`));
        }

        return {
            overflowX: Math.round(overflowX),
            overflowing: overflowing.slice(0, 10),
            smallTargets,
        };
    });
}
