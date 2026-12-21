import { useCallback, useEffect, useRef, useState } from 'react';
import { useWaitingRoomSignal } from '@/lib/echo';
import type { WaitingRoomChannel } from '@/lib/echo';
import { connectionStatus, createLiveReloader } from '@/lib/live-status';
import type { LiveReloader } from '@/lib/live-status';
import type { ConnectionStatus } from '@/types/foglalo';

/**
 * Az oldal egyetlen feliratkozása a várótermi jelzésre: jelzésre (és tartalékként lekérdezéssel)
 * újraolvas, és a kliens számolja a kapcsolatállapotot. `enabled` hamis (előnézet, párosítatlan
 * kijelző): nincs Echo-kapcsolat és lekérdezés, az állapot az `initial`.
 */
export function useLiveReload(
    channel: WaitingRoomChannel,
    reload: () => Promise<boolean>,
    {
        enabled,
        initial,
        alwaysPoll = false,
    }: { enabled: boolean; initial: ConnectionStatus; alwaysPoll?: boolean },
): { status: ConnectionStatus; request: () => void } {
    const latestReload = useRef(reload);
    const reloader = useRef<LiveReloader | null>(null);
    const [lastReloadOk, setLastReloadOk] = useState<boolean | null>(null);
    const request = useCallback(() => reloader.current?.request(), []);
    const channelLive = useWaitingRoomSignal(channel, request, enabled);

    useEffect(() => {
        latestReload.current = reload;
    });

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const current = createLiveReloader(
            () => latestReload.current(),
            setLastReloadOk,
            alwaysPoll,
        );
        reloader.current = current;

        return () => {
            current.stop();
            reloader.current = null;
            setLastReloadOk(null);
        };
    }, [enabled, alwaysPoll]);

    useEffect(() => {
        reloader.current?.setChannelLive(channelLive);
    }, [channelLive, enabled, alwaysPoll]);

    return {
        status: enabled
            ? connectionStatus(channelLive, lastReloadOk, initial)
            : initial,
        request,
    };
}
