/**
 * A tabletek kapcsolatállapota: az Admin › Eszközök oldal és a napi nézet kijelző-figyelmeztetése (10) közös szabálya.
 */
import { useEffect, useState } from 'react';
import { formatAgo } from '@/pages/Admin/lib';
import { formatTime } from '@/lib/format';
import type { IsoDateTime } from '@/types/foglalo';

/** Ennyi idő után „nem jelentkezik” (a tabletek 5 másodpercenként frissítenek). */
export const OFFLINE_AFTER_MS = 2 * 60_000;

type Elapsed = { serverNow: IsoDateTime; ms: number };

/** A szerver ideje plusz az azóta eltelt idő; egy korábbi serverNow-hoz mért eltelt idő nem számít. */
export function clockAt(serverNow: IsoDateTime, elapsed: Elapsed): number {
    return (
        Date.parse(serverNow) +
        (elapsed.serverNow === serverNow ? elapsed.ms : 0)
    );
}

/** A szerver órája másodpercenként továbbléptetve; minden új serverNow-tól újraindul (a visszaszámláláshoz). */
export function useClock(serverNow: IsoDateTime): number {
    const [elapsed, setElapsed] = useState<Elapsed>({ serverNow, ms: 0 });

    useEffect(() => {
        const startedAt = Date.now();
        const id = window.setInterval(
            () => setElapsed({ serverNow, ms: Date.now() - startedAt }),
            1000,
        );

        return () => window.clearInterval(id);
    }, [serverNow]);

    return clockAt(serverNow, elapsed);
}

export function isDeviceOnline(
    lastSeenAt: IsoDateTime | null,
    clock: number,
): boolean {
    return (
        lastSeenAt !== null && clock - Date.parse(lastSeenAt) < OFFLINE_AFTER_MS
    );
}

/** A napi nézet kijelzőállapota (DayController `displayStatus`): van-e párosított kijelző, és mikor jelentkezett utoljára. */
export type DisplayStatus = { paired: boolean; lastSeenAt: IsoDateTime | null };

/** A behívó figyelmeztetése; null, ha a kijelző rendben van. */
export function displayWarning(
    status: DisplayStatus,
    clock: number,
): { title: string; text: string } | null {
    if (!status.paired) {
        return {
            title: 'Nincs párosított kijelző.',
            text: 'A behívott kódot a váróteremben senki nem látja.',
        };
    }

    if (isDeviceOnline(status.lastSeenAt, clock)) {
        return null;
    }

    return {
        title: status.lastSeenAt
            ? `A kijelző ${formatAgo(status.lastSeenAt, new Date(clock).toISOString())} nem jelentkezik (utolsó kapcsolat: ${formatTime(status.lastSeenAt)}).`
            : 'A kijelző még nem jelentkezett.',
        text: 'A gazdit szóban is hívja.',
    };
}
