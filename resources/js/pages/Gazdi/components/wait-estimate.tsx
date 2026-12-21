import { http } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { WaitStatus } from '@/types/foglalo';

/** A telefon a nyilvános bejáraton jön, ott nincs Reverb: ilyen gyakran kérdez. */
const POLL_MS = 30_000;

/**
 * A gazdi saját jegyének várakozási becslése (05/13): hányan várnak előtte, és kb. mikor hívják.
 * `statusUrl`-lel 30 másodpercenként és az oldal újbóli megjelenésekor kérdez; hibánál és 404-nél rejtve marad.
 * Az előnézet `initial`-t ad `statusUrl` nélkül, így valódi végpontot nem hív.
 */
export function WaitEstimate({
    statusUrl,
    initial = null,
}: {
    statusUrl?: string;
    initial?: WaitStatus | null;
}) {
    const [status, setStatus] = useState<WaitStatus | null>(initial);

    useEffect(() => {
        if (!statusUrl) {
            return;
        }

        let active = true;
        const load = () =>
            http
                .getClient()
                .request({
                    method: 'get',
                    url: statusUrl,
                    headers: { Accept: 'application/json' },
                })
                .then(
                    (response) => JSON.parse(response.data) as WaitStatus,
                    () => null,
                )
                .then((next) => active && setStatus(next));
        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                void load();
            }
        };

        void load();
        const timer = window.setInterval(load, POLL_MS);
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            active = false;
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [statusUrl]);

    return (
        <div role="status" aria-live="polite">
            {status?.status === 'called' && (
                <p className="mt-6 border-t-2 border-ink pt-5 text-2xl leading-tight font-extrabold text-balance">
                    Önt szólítják, nézze a kijelzőt.
                </p>
            )}
            {status?.status === 'waiting' && (
                <div className="mt-6 border-t-2 border-ink pt-5">
                    <p className="text-xl font-extrabold">
                        {status.ahead === 0 ? (
                            'Ön előtt nincs várakozó'
                        ) : (
                            <>
                                Ön előtt:{' '}
                                <span className="font-mono">
                                    {status.ahead}
                                </span>{' '}
                                várakozó
                            </>
                        )}
                    </p>
                    <p className="mt-1 text-lg">
                        Várható behívás:{' '}
                        <span className="font-semibold">{status.expected}</span>
                    </p>
                    <p className="mt-2 text-pretty text-mute">
                        A sorrendről a személyzet dönt, ez csak becslés.
                    </p>
                </div>
            )}
        </div>
    );
}
