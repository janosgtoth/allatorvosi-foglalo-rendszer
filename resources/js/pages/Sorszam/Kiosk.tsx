import {
    Check,
    CirclePause,
    DoorClosed,
    ServerOff,
    Ticket,
} from 'lucide-react';
import { http } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { Ref } from 'react';
import { ConnectionState } from '@/components/foglalo/connection-state';
import { DeviceMessage } from '@/components/foglalo/device-message';
import {
    DevicePairing,
    pairOnServer,
} from '@/components/foglalo/device-pairing';
import { Logo } from '@/components/foglalo/logo';
import { TicketStub } from '@/components/foglalo/ticket-stub';
import { UrgentNotice } from '@/components/foglalo/urgent-notice';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import DeviceLayout from '@/layouts/device-layout';
import { formatDay, formatTime } from '@/lib/format';
import { pair as pairKiosk, state as kioskStateRoute } from '@/routes/kiosk';
import { store as storeTicket } from '@/routes/kiosk/tickets';
import type { ClinicInfo, KioskState, PairingResult } from '@/types/foglalo';
import {
    applyPolledState,
    KIOSK_POLL_MS,
    kioskStateFrom,
    shouldPollKiosk,
} from './kiosk-poll';
import { createRequestKey } from './request-key';

export type KioskProps = {
    /** Induló állapot a szervertől: kész, szünetel, zárva, nincs kapcsolat vagy nincs párosítva. */
    state: KioskState;
    /** A közös `clinic` prop (config/clinic.php): a „nincs kapcsolat” képernyő telefonszáma. */
    clinic: ClinicInfo;
    /**
     * Új jegy kérése. A választ (új kód, szünet vagy zárva) mindig a szerver adja; hibánál a
     * „nincs kapcsolat” képernyő jön, helyben generált kód soha. Alapból POST /sorszam;
     * az előnézet szimulálja.
     */
    requestCode?: (requestKey: string) => Promise<KioskState>;
    /**
     * A nem párosított tablet párosítókódjának ellenőrzése. Alapból a szerveren: siker után az
     * oldal újratölt, és a szerver adja az állapotot. Az előnézet szimulálja.
     */
    pair?: (code: string) => Promise<PairingResult>;
    /**
     * A kódkiadás állapotának lekérése 30 másodpercenként (szünet, zárva, visszavont eszköz).
     * Alapból GET /sorszam/allapot; null: nincs lekérdezés (előnézet).
     */
    fetchState?: (() => Promise<KioskState>) | null;
    /** Előnézet: a legutóbb elutasított párosítókód (a hibaállapot mélylinkje). */
    failedPairingCode?: string;
};

/** Ennyi után a beragadt kérés megszakad, és a „nincs kapcsolat” képernyő jön. */
const REQUEST_TIMEOUT_MS = 10_000;

/**
 * POST /sorszam. Visszavont vagy ismeretlen eszköznél (401) a nem párosított képernyő jön.
 * Az ismételt kulcsra a szerver ugyanazt a kódot adja, új jegy nélkül.
 */
function requestCodeFromServer(requestKey: string): Promise<KioskState> {
    return kioskStateFrom(() =>
        http.getClient().request({
            method: 'post',
            url: storeTicket.url(),
            data: { requestKey },
            headers: { Accept: 'application/json' },
            signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
        }),
    );
}

/** GET /sorszam/allapot: 401-nél nem párosított, hibánál „nincs kapcsolat”. */
function fetchStateFromServer(): Promise<KioskState> {
    return kioskStateFrom(() =>
        http.getClient().request({
            method: 'get',
            url: kioskStateRoute.url(),
            headers: { Accept: 'application/json' },
            signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
        }),
    );
}

/**
 * Sorszámkiadó tablet a bejáratnál. Nincs név, jegylista vagy navigáció; a kód
 * 30 másodperc vagy a „Feljegyeztem” után eltűnik.
 */
export default function Kiosk({
    state,
    clinic,
    requestCode = requestCodeFromServer,
    pair = (code) => pairOnServer(pairKiosk.url(), code),
    fetchState = fetchStateFromServer,
    failedPairingCode,
}: KioskProps) {
    const [screen, setScreen] = useState<KioskState>(state);
    const isRequesting = useRef(false);
    const requestKey = useRef(createRequestKey());
    const headingRef = useRef<HTMLHeadingElement>(null);
    const shownKind = useRef(screen.kind);

    useEffect(() => {
        if (shownKind.current === screen.kind) {
            return;
        }

        shownKind.current = screen.kind;

        // Képernyőcserénél a fókusz az új címre ugrik, így a képernyőolvasó is jelzi.
        if (screen.kind !== 'issuing') {
            headingRef.current?.focus();
        }
    }, [screen.kind]);

    const pollable = shouldPollKiosk(screen.kind);

    useEffect(() => {
        if (!fetchState || !pollable) {
            return;
        }

        const timer = window.setInterval(() => {
            void fetchState().then((polled) =>
                setScreen((current) => applyPolledState(current, polled)),
            );
        }, KIOSK_POLL_MS);

        return () => window.clearInterval(timer);
    }, [fetchState, pollable]);

    function handleRequestCode() {
        // A ref szinkron zárol: két gyors koppintás sem indít két kérést.
        if (isRequesting.current) {
            return;
        }

        isRequesting.current = true;
        setScreen({ kind: 'issuing' });
        void requestCode(requestKey.current.current())
            .catch((): KioskState => ({ kind: 'offline' }))
            .then((next) => {
                // A jegy kiadódhatott, de a válasz elveszett: a következő gazdi új kulcsot kap.
                if (next.kind === 'offline') {
                    requestKey.current.acknowledge();
                }

                setScreen(next);
            })
            .finally(() => {
                isRequesting.current = false;
            });
    }

    /** „Feljegyeztem”, a visszaszámlálás vége vagy a párosítás: a kódot nyugtázták, a következő kérés új kulcsot kap. */
    function showReady() {
        requestKey.current.acknowledge();
        setScreen({ kind: 'ready' });
    }

    const footer =
        screen.kind === 'unpaired' ? undefined : (
            <>
                {screen.kind === 'offline' && (
                    <ConnectionState status="offline" detail={null} />
                )}
                <UrgentNotice />
            </>
        );

    return (
        <DeviceLayout
            title="Sorszámkiadó"
            footer={footer}
            className="touch-manipulation gap-8 px-10 py-8 select-none"
        >
            <Logo className="text-[26px]" />

            <div className="flex flex-1 flex-col justify-center">
                {(screen.kind === 'ready' || screen.kind === 'issuing') && (
                    <div className="grid gap-8 landscape:grid-cols-[minmax(0,7fr)_minmax(0,6fr)]">
                        <AppointmentPanel headingRef={headingRef} />
                        <Button
                            variant="ink"
                            size="xl"
                            disabled={screen.kind === 'issuing'}
                            onClick={handleRequestCode}
                            className="min-h-36 text-4xl text-balance disabled:cursor-wait disabled:bg-ink/75 disabled:opacity-100 portrait:min-h-48"
                        >
                            {screen.kind === 'issuing' ? (
                                <>
                                    <Spinner decorative className="size-10" />
                                    Kód kérése…
                                </>
                            ) : (
                                <>
                                    <Ticket
                                        aria-hidden="true"
                                        className="size-10"
                                    />
                                    Nincs időpontom, kódot kérek
                                </>
                            )}
                        </Button>
                    </div>
                )}

                {screen.kind === 'paused' && (
                    <div className="grid gap-8 landscape:grid-cols-[minmax(0,7fr)_minmax(0,6fr)]">
                        <AppointmentPanel headingRef={headingRef} />
                        <div className="flex flex-col justify-center gap-3 rounded-lg border-2 border-dashed border-ink p-8">
                            <p className="flex items-center gap-3 text-3xl font-extrabold text-balance">
                                <CirclePause
                                    aria-hidden="true"
                                    className="size-9 shrink-0"
                                />
                                Most nem kérhető kód
                            </p>
                            <p className="text-2xl leading-snug">
                                {screen.message}
                            </p>
                        </div>
                    </div>
                )}

                {screen.kind === 'issued' && (
                    <div className="grid items-center gap-x-12 gap-y-8 landscape:grid-cols-[auto_minmax(0,1fr)]">
                        <div className="flex flex-col items-start gap-6">
                            <h1
                                ref={headingRef}
                                tabIndex={-1}
                                className="text-4xl font-extrabold outline-none"
                            >
                                A behívókódja
                            </h1>
                            <TicketStub code={screen.code} size="xl">
                                <span className="font-semibold">
                                    Időpont
                                    <br />
                                    nélkül
                                </span>
                            </TicketStub>
                        </div>
                        <div className="flex flex-col gap-6">
                            <p className="text-2xl leading-snug text-balance">
                                Jegyezze fel vagy fényképezze le a kódot, majd
                                figyelje a kijelzőt.
                            </p>
                            <Button variant="ink" size="xl" onClick={showReady}>
                                <Check aria-hidden="true" />
                                Feljegyeztem
                            </Button>
                            <ResetCountdown
                                key={screen.code}
                                total={screen.resetAfterSeconds}
                                onDone={showReady}
                            />
                        </div>
                    </div>
                )}

                {screen.kind === 'closed' && (
                    <DeviceMessage
                        icon={
                            <DoorClosed
                                aria-hidden="true"
                                className="size-16"
                            />
                        }
                        title="Zárva"
                        headingRef={headingRef}
                    >
                        {screen.nextOpeningAt ? (
                            <p>
                                Legközelebb: {formatDay(screen.nextOpeningAt)}{' '}
                                <span className="font-mono font-extrabold">
                                    {formatTime(screen.nextOpeningAt)}
                                </span>
                            </p>
                        ) : (
                            <p>Kódot most nem adunk ki.</p>
                        )}
                    </DeviceMessage>
                )}

                {screen.kind === 'offline' && (
                    <DeviceMessage
                        icon={
                            <ServerOff aria-hidden="true" className="size-16" />
                        }
                        title="A kódkérés most nem működik"
                        headingRef={headingRef}
                    >
                        <p>
                            Kérjük, hívja a rendelőt:{' '}
                            <span className="font-extrabold whitespace-nowrap tabular-nums">
                                {clinic.phone}
                            </span>
                        </p>
                    </DeviceMessage>
                )}

                {screen.kind === 'unpaired' && (
                    <DevicePairing
                        title="Ez a tablet nincs párosítva"
                        pair={pair}
                        onPaired={showReady}
                        headingRef={headingRef}
                        failedCode={failedPairingCode}
                    />
                )}
            </div>
        </DeviceLayout>
    );
}

/** Az előjegyzett gazdi útja: az ajtómatrica QR-kódja vagy az e-mailes „Megérkeztem” link. */
function AppointmentPanel({
    headingRef,
}: {
    headingRef: Ref<HTMLHeadingElement>;
}) {
    return (
        <section className="flex flex-col gap-4 rounded-lg border-2 border-ink bg-paper p-8 portrait:p-10">
            <h1
                ref={headingRef}
                tabIndex={-1}
                className="text-5xl leading-tight font-extrabold text-balance outline-none portrait:text-6xl"
            >
                Van foglalt időpontja?
            </h1>
            <p className="text-2xl leading-snug">
                Ha igen, olvassa be telefonjával az ajtón lévő QR-kódot, vagy
                nyissa meg az e-mailben kapott „Megérkeztem” linket.
            </p>
        </section>
    );
}

/**
 * Szöveges visszaszámlálás (csökkentett mozgásnál is érthető) és egy fogyó sáv.
 * Nulla másodpercnél a képernyő visszaáll, a kód eltűnik.
 */
function ResetCountdown({
    total,
    onDone,
}: {
    total: number;
    onDone: () => void;
}) {
    const [secondsLeft, setSecondsLeft] = useState(total);

    useEffect(() => {
        const timer = window.setInterval(
            () => setSecondsLeft((left) => Math.max(0, left - 1)),
            1000,
        );

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => {
        if (secondsLeft === 0) {
            onDone();
        }
    }, [secondsLeft, onDone]);

    return (
        <div className="flex flex-col gap-3">
            <p className="text-xl">
                A kód{' '}
                <span className="inline-block min-w-[2ch] text-center font-mono font-extrabold">
                    {secondsLeft}
                </span>{' '}
                másodperc múlva eltűnik.
            </p>
            <div
                aria-hidden="true"
                className="h-2 overflow-hidden rounded-full bg-ink/20"
            >
                <div
                    className="h-full origin-left bg-ink transition-transform duration-1000 ease-linear motion-reduce:transition-none"
                    style={{ transform: `scaleX(${secondsLeft / total})` }}
                />
            </div>
        </div>
    );
}
