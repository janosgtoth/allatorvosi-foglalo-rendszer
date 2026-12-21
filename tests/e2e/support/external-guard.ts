import type { BrowserContext } from '@playwright/test';

const localHosts = new Set(['127.0.0.1', 'localhost']);
const guards: Array<() => string[]> = [];

/**
 * A külső kérések őre: minden nem helyi hosztra menő kérést megszakít és feljegyez. Build módban
 * (a globalSetup állítja be az E2E_BUILD_MODE-ot) a Vite dev szerver (:5173) is tiltott.
 * A visszaadott függvény a megszakított URL-ek listája; a próba végén üresnek kell lennie.
 */
export function guardExternalRequests(context: BrowserContext): () => string[] {
    const blocked: string[] = [];
    const buildMode = process.env.E2E_BUILD_MODE === '1';

    // A route-regisztráció üzenete a következő navigáció előtt megy ki, így az első kérést is elkapja.
    void context.route('**/*', (route) => {
        const url = new URL(route.request().url());

        if (
            localHosts.has(url.hostname) &&
            !(buildMode && url.port === '5173')
        ) {
            return route.fallback();
        }

        blocked.push(url.href);

        return route.abort('internetdisconnected');
    });

    const list = () => [...blocked];
    guards.push(list);

    return list;
}

/** `browser.newContext()` az őrrel együtt: `await guarded(browser.newContext({ … }))`. */
export async function guarded(
    context: Promise<BrowserContext>,
): Promise<BrowserContext> {
    guardExternalRequests(await context);

    return context;
}

/** Az eddig őrzött összes kontextus megszakított kérései; a listát kiüríti (a próbák `afterEach`-je hívja). */
export function takeBlockedRequests(): string[] {
    return guards.splice(0).flatMap((list) => list());
}
