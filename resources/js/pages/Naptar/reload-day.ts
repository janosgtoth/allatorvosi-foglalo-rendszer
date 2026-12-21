/**
 * A napi nézet újraolvasása (Naptar/Day): a futó művelet megvárása és az időkorlátos részleges reload.
 */
import { router } from '@inertiajs/react';

/** Ennyi után a beragadt újraolvasás megszakad és hibának számít: különben a `createLiveReloader` zárja minden további frissítést elnyelne. */
export const RELOAD_TIMEOUT_MS = 10_000;

/**
 * A futó művelet (POST és az átirányított GET) vége. Addig az újraolvasás vár: a vele párhuzamos GET a
 * régi munkamenetet írná vissza, és elveszne a művelet toastja.
 */
let actionSettled: Promise<void> = Promise.resolve();

export function trackActions(): () => void {
    return router.on('start', (event) => {
        if (event.detail.visit.method === 'get') {
            return;
        }

        actionSettled = new Promise((resolve) => {
            const off = router.on('finish', (finished) => {
                if (finished.detail.visit.method !== 'get') {
                    off();
                    resolve();
                }
            });
        });
    });
}

/**
 * A nap, a várólista és a függő kérelmek újraolvasása. Hamis: hálózati hiba, 5xx vagy időtúllépés, ilyenkor
 * a nézet elrejti az elavult adatot (a hibamodált elnyeli). A más látogatás által megszakított újraolvasás nem hiba.
 */
export async function reloadDay(): Promise<boolean> {
    await actionSettled;

    return new Promise((resolve) => {
        let ok = true;
        let timer: ReturnType<typeof setTimeout> | undefined;

        router.reload({
            only: [
                'queue',
                'day',
                'now',
                'issuing',
                'pendingDays',
                'bookingOptions',
                'calendar',
                'pendingAlert',
                'displayStatus',
            ],
            // Az Inertiának nincs időkorlátja; a megszakítás után is lefut az onFinish.
            onCancelToken: (token) => {
                timer = setTimeout(() => {
                    ok = false;
                    token.cancel();
                }, RELOAD_TIMEOUT_MS);
            },
            onNetworkError: () => {
                ok = false;

                return false;
            },
            onHttpException: (response) => {
                if (response.status >= 500) {
                    ok = false;

                    return false;
                }
            },
            onFinish: () => {
                clearTimeout(timer);
                resolve(ok);
            },
        });
    });
}
