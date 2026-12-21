/**
 * Élő frissítés (docs/MUSZAKI-TERV.md 5. „Élő frissítés”): a jelzés csak újraolvasást indít, és a
 * kapcsolatállapotot a kliens számolja. DOM nélkül, hamis időzítővel tesztelhető.
 */
import type { ConnectionStatus } from '@/types/foglalo';

/** Ha a csatorna nem él (vagy a legutóbbi lekérés hibázott), ilyen gyakran olvas újra. */
export const POLL_MS = 5000;

/**
 * A legutóbbi újraolvasás: `null`, amíg nem volt; különben sikerült-e. A sikertelen újraolvasás
 * elrejti az elavult adatot; az első csatorna- vagy lekérési esemény előtt a szerver kezdőértéke marad.
 */
export function connectionStatus(
    channelLive: boolean,
    lastReloadOk: boolean | null,
    initial: ConnectionStatus,
): ConnectionStatus {
    if (lastReloadOk === false) {
        return 'offline';
    }

    if (channelLive) {
        return 'online';
    }

    return lastReloadOk === null ? initial : 'reconnecting';
}

/** A kijelző lekérési hibája: a visszavont vagy ismeretlen eszköz (401) a párosító képernyőre megy. */
export function displayFailure(
    status: number | undefined,
): 'unpaired' | 'offline' {
    return status === 401 ? 'unpaired' : 'offline';
}

export type LiveReloader = {
    /** Jelzés vagy lejárat: újraolvasás. Egyszerre egy fut, és utána legfeljebb egy követi. */
    request: () => void;
    setChannelLive: (live: boolean) => void;
    stop: () => void;
};

/**
 * Összevont újraolvasás. `reload` igazzal teljesül, ha a szerver válaszolt, hamissal hálózati hibánál
 * vagy 5xx-nél. Lekérdez, amíg a csatorna nem él, a legutóbbi újraolvasás hibázott, vagy `alwaysPoll`.
 */
export function createLiveReloader(
    reload: () => Promise<boolean>,
    onOutcome: (ok: boolean) => void,
    alwaysPoll = false,
): LiveReloader {
    let channelLive = false;
    let failed = false;
    let running = false;
    let queued = false;
    let stopped = false;
    let timer: ReturnType<typeof setInterval> | undefined;

    const schedule = () => {
        const shouldPoll = !stopped && (alwaysPoll || !channelLive || failed);

        if (shouldPoll && timer === undefined) {
            timer = setInterval(request, POLL_MS);
        } else if (!shouldPoll && timer !== undefined) {
            clearInterval(timer);
            timer = undefined;
        }
    };

    const request = () => {
        if (stopped) {
            return;
        }

        if (running) {
            queued = true;

            return;
        }

        running = true;
        void reload()
            .catch(() => false)
            .then((ok) => {
                running = false;

                if (stopped) {
                    return;
                }

                failed = !ok;
                onOutcome(ok);
                schedule();

                if (queued) {
                    queued = false;
                    request();
                }
            });
    };

    schedule();

    return {
        request,
        setChannelLive(live) {
            const changed = live !== channelLive;
            channelLive = live;
            schedule();

            // Kieséskor és (újra)csatlakozáskor is újraolvas: a feliratkozás előtt vagy közben kimaradt jelzést pótolja.
            if (changed) {
                request();
            }
        },
        stop() {
            stopped = true;
            schedule();
        },
    };
}
