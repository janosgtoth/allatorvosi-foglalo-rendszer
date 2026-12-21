import { http } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ConnectionState } from '@/components/foglalo/connection-state';
import {
    DevicePairing,
    pairOnServer,
} from '@/components/foglalo/device-pairing';
import { Logo } from '@/components/foglalo/logo';
import { useLiveReload } from '@/hooks/use-live-reload';
import DeviceLayout from '@/layouts/device-layout';
import { nextRefetchDelay } from '@/lib/display-state';
import { displayFailure } from '@/lib/live-status';
import { CallBoard } from '@/pages/Kijelzo/components/call-board';
import { pair as pairDisplay, state as displayState } from '@/routes/display';
import type {
    ConnectionStatus,
    DisplayState,
    DisplayStateResponse,
    IsoDateTime,
    PairingResult,
} from '@/types/foglalo';

export type DisplayProps = {
    /** Valódi tableten a szerver képe (DisplayBoard), előnézetben a selectDisplayState eredménye. */
    state: DisplayState;
    connection: ConnectionStatus;
    /** false: a tablet nincs párosítva, a párosítókód mezője látszik. */
    paired?: boolean;
    /**
     * A párosítókód ellenőrzése. Alapból a szerveren: siker után az oldal újratölt, és a szerver
     * adja a kijelző állapotát. Az előnézet szimulálja.
     */
    pair?: (code: string) => Promise<PairingResult>;
    /** Előnézet: a legutóbb elutasított párosítókód (a hibaállapot mélylinkje). */
    failedPairingCode?: string;
    /**
     * Valódi tablet: 5 másodpercenként lekéri az állapotot (GET /kijelzo/allapot). Visszavont
     * eszköznél (401) a párosító képernyőre vált, más hibánál elrejti a kódokat.
     */
    live?: boolean;
    /** Valódi tablet: a szerver ideje az induló állapothoz, ebből számolja az első lejáratot. */
    now?: IsoDateTime;
};

/**
 * Váróterem · behívókijelző (eszközprofil, csak olvas). Nincs név, állatnév, panasz,
 * foglalási idő és kezelőgomb. Kapcsolathibánál a kódok rejtve maradnak.
 */
export default function Display({
    state,
    connection,
    paired: initiallyPaired = true,
    pair = (code) => pairOnServer(pairDisplay.url(), code),
    failedPairingCode,
    live = false,
    now,
}: DisplayProps) {
    const [paired, setPaired] = useState(initiallyPaired);
    // A szerver legutóbbi képe a szerver idejével; ebből számolja a következő lejáratot.
    const [snapshot, setSnapshot] = useState<
        DisplayState & { now?: IsoDateTime }
    >({ ...state, now });

    const fetchState = () =>
        http
            .getClient()
            .request({
                method: 'get',
                url: displayState.url(),
                headers: { Accept: 'application/json' },
                // A beragadt kérés megszakad: a következő lekérdezés indulhat, hiba esetén a kódok eltűnnek.
                signal: AbortSignal.timeout(4000),
            })
            .then(
                (response) => {
                    setSnapshot(
                        JSON.parse(response.data) as DisplayStateResponse,
                    );

                    return true;
                },
                (error: { response?: { status: number } }) => {
                    if (displayFailure(error.response?.status) === 'unpaired') {
                        setPaired(false);
                    }

                    return false;
                },
            );

    // A jelzés azonnali lekérést indít; az 5 másodperces lekérdezés a csatornától függetlenül marad.
    const { status: link, request } = useLiveReload(
        'waiting-room.display',
        fetchState,
        { enabled: live && paired, initial: connection, alwaysPoll: true },
    );

    // A legkorábbi kód lejáratakor új hívás nélkül is lekér, hogy a kód időben eltűnjön.
    useEffect(() => {
        const serverNow = snapshot.now;

        if (!live || !paired || !serverNow) {
            return;
        }

        const delay = nextRefetchDelay({ ...snapshot, now: serverNow });

        if (delay === null) {
            return;
        }

        const timer = window.setTimeout(request, delay);

        return () => window.clearTimeout(timer);
    }, [live, paired, snapshot, request]);

    const board = { current: snapshot.current, history: snapshot.history };

    return (
        <DeviceLayout
            title="Behívókijelző"
            footer={<ConnectionState status={link} />}
            className={paired ? undefined : 'gap-8 px-10 py-8'}
        >
            {paired ? (
                <CallBoard state={board} connection={link} />
            ) : (
                <>
                    <Logo className="text-[26px]" />
                    <div className="flex flex-1 flex-col justify-center">
                        <DevicePairing
                            title="Ez a kijelző nincs párosítva"
                            pair={pair}
                            onPaired={() => setPaired(true)}
                            failedCode={failedPairingCode}
                        />
                    </div>
                </>
            )}
        </DeviceLayout>
    );
}
