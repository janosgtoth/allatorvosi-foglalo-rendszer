import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { useEffect, useRef, useState } from 'react';

export type WaitingRoomChannel = 'waiting-room.queue' | 'waiting-room.display';

const signalEvents: Record<WaitingRoomChannel, string> = {
    'waiting-room.queue': '.queue.changed',
    'waiting-room.display': '.display.changed',
};

let echo: Echo<'reverb'> | null = null;

/**
 * Lusta Echo-kapcsolat az első feliratkozáskor. Kulcs nélkül, Vitestben és előnézetben nincs kapcsolat.
 * A WebSocket a lap saját címén és portján megy (Caddy /app/* → reverb), így a LAN-tabletek is elérik.
 */
function getEcho(): Echo<'reverb'> | null {
    const key: unknown = import.meta.env.VITE_REVERB_APP_KEY;

    if (
        typeof key !== 'string' ||
        key === '' ||
        import.meta.env.MODE === 'test' ||
        typeof window === 'undefined' ||
        window.location.pathname.startsWith('/elonezet')
    ) {
        return null;
    }

    if (echo === null) {
        const secure = window.location.protocol === 'https:';
        const port = Number(window.location.port) || (secure ? 443 : 80);

        echo = new Echo({
            broadcaster: 'reverb',
            key,
            Pusher,
            wsHost: window.location.hostname,
            wsPort: port,
            wssPort: port,
            forceTLS: secure,
            enabledTransports: ['ws', 'wss'],
            channelAuthorization: {
                endpoint: '/broadcasting/auth',
                transport: 'ajax',
                // A layoutban nincs csrf-meta: a Laravel XSRF-TOKEN sütijét minden engedélykéréskor frissen olvassuk.
                headersProvider: () => {
                    const token = /(?:^|; )XSRF-TOKEN=([^;]*)/.exec(
                        document.cookie,
                    )?.[1];

                    return token
                        ? { 'X-XSRF-TOKEN': decodeURIComponent(token) }
                        : {};
                },
            },
        });
    }

    return echo;
}

/**
 * Feliratkozik a csatorna jelzésére (`.queue.changed`, illetve `.display.changed`), és leiratkozik, ha a komponens eltűnik.
 * Igazat ad, amíg a kapcsolat és a feliratkozás is él; különben a hívó a lekérdezésre támaszkodik.
 * A `leave` a csatorna minden figyelőjét leveszi: oldalanként egy komponens iratkozzon fel (useLiveReload).
 * `enabled` hamis (pl. visszavont kijelző): nincs feliratkozás, a meglévő megszűnik.
 */
export function useWaitingRoomSignal(
    channel: WaitingRoomChannel,
    onSignal: () => void,
    enabled = true,
): boolean {
    const [live, setLive] = useState(false);
    const latestOnSignal = useRef(onSignal);

    useEffect(() => {
        latestOnSignal.current = onSignal;
    });

    useEffect(() => {
        const client = enabled ? getEcho() : null;

        if (client === null) {
            return;
        }

        let subscribed = false;
        let connected = client.connector.connectionStatus() === 'connected';
        const update = () => setLive(connected && subscribed);

        const stopWatching = client.connector.onConnectionChange((status) => {
            connected = status === 'connected';
            // Újracsatlakozáskor a pusher-js újra feliratkozik; addig nem számít élőnek (pl. visszavont eszköz).
            if (!connected) {
                subscribed = false;
            }
            update();
        });

        client
            .private(channel)
            .subscribed(() => {
                subscribed = true;
                update();
            })
            .error(() => {
                subscribed = false;
                update();
            })
            .listen(signalEvents[channel], () => latestOnSignal.current());

        // Hálózatvesztéskor (pl. Wi-Fi) a nyitva maradt WebSocket még percekig élőnek látszana: addig a lekérdezés dönt.
        const onNetworkChange = () => {
            connected =
                navigator.onLine &&
                client.connector.connectionStatus() === 'connected';
            update();
        };
        window.addEventListener('offline', onNetworkChange);
        window.addEventListener('online', onNetworkChange);

        return () => {
            window.removeEventListener('offline', onNetworkChange);
            window.removeEventListener('online', onNetworkChange);
            stopWatching();
            client.leave(channel);
            setLive(false);
        };
    }, [channel, enabled]);

    return live;
}
