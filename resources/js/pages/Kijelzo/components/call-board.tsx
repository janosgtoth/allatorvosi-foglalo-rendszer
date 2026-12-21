import type { ReactNode } from 'react';
import { CallCode } from '@/components/foglalo/call-code';
import { Logo } from '@/components/foglalo/logo';
import type { ConnectionStatus, DisplayState } from '@/types/foglalo';

export type CallBoardProps = {
    state: DisplayState;
    /** offline: a szerver nem érhető el, minden kód rejtve (elavult kódot nem mutatunk). */
    connection: ConnectionStatus;
};

const tearIn = 'animate-tear-in motion-reduce:animate-none';

/**
 * A váróterem behívótáblája a választott vázlat szerint: „MOST HÍVJUK”, óriási kód jegycsonkon
 * (ugyanaz a tárgy, mint a várólistán és a sorszámkiadón), célállomás, tépővonal, legfeljebb
 * három korábbi behívás. A méretek a rendelkezésre álló mezőhöz
 * (container query) igazodnak, így a kód álló és fekvő tableten sem lóg ki.
 * Új hívásnál az új csonk és az előzmények élére kerülő előző kód „beszakad” (200 ms).
 */
export function CallBoard({ state, connection }: CallBoardProps) {
    const { current, history } = state;
    const hidden = connection === 'offline';

    return (
        <div className="[container-type:size] flex min-h-0 flex-1 flex-col p-10">
            <p className="sr-only" aria-live="polite">
                {!hidden && current
                    ? `Most hívjuk: ${current.code.split('').join(' ')}${current.destination ? `, ${current.destination}` : ''}`
                    : ''}
            </p>

            {hidden ? (
                <Notice>Újracsatlakozás…</Notice>
            ) : !current ? (
                <Notice>Kérjük, figyelje a kijelzőt!</Notice>
            ) : (
                <>
                    <section
                        aria-labelledby="kijelzo-most"
                        className="flex min-h-0 flex-1 flex-col justify-center"
                    >
                        <h1
                            id="kijelzo-most"
                            className="text-[length:min(4cqh,4cqw)] leading-none font-extrabold tracking-[0.12em] uppercase"
                        >
                            Most hívjuk
                        </h1>
                        <div key={current.sequence} className={tearIn}>
                            <div className="ticket-stub mt-[2cqh] inline-flex px-[4cqw] py-[2.5cqh] [--stub-notch:18px]">
                                <CallCode
                                    code={current.code}
                                    className="flex text-[length:min(36cqh,32cqw)] portrait:text-[length:min(30cqh,30cqw)]"
                                />
                            </div>
                            {current.destination && (
                                <p className="mt-[1.5cqh] text-[length:min(7.5cqh,7.5cqw)] leading-tight font-semibold">
                                    {current.destination}
                                </p>
                            )}
                        </div>
                    </section>

                    {history.length > 0 && (
                        <section
                            aria-labelledby="kijelzo-korabbi"
                            className="mt-[3cqh] border-t-[3px] border-dashed border-ink pt-[3cqh]"
                        >
                            <h2
                                id="kijelzo-korabbi"
                                className="text-[length:min(3cqh,3cqw)] leading-none font-extrabold tracking-[0.12em] uppercase"
                            >
                                Korábbi behívások
                            </h2>
                            <ol className="mt-[1.5cqh] grid landscape:grid-cols-3 landscape:gap-x-10">
                                {history.map((call) => (
                                    <li
                                        key={call.sequence}
                                        className={`flex items-baseline justify-between gap-6 border-b-[1.5px] border-ink/35 py-[1.5cqh] landscape:flex-col landscape:items-start landscape:gap-[1cqh] ${tearIn}`}
                                    >
                                        <CallCode
                                            code={call.code}
                                            className="-ml-[0.07em] text-[length:min(12cqh,13cqw)] portrait:text-[length:min(10cqh,13cqw)]"
                                        />
                                        {call.destination && (
                                            <span className="text-[length:min(4.2cqh,4.2cqw)] leading-tight font-semibold">
                                                {call.destination}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </section>
                    )}
                </>
            )}
        </div>
    );
}

/** Kód nélküli állapot: nincs érvényes hívás, vagy kapcsolathiba miatt rejtve. */
function Notice({ children }: { children: ReactNode }) {
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-[6cqh] text-center">
            <h1 className="max-w-[12em] text-[length:min(10cqh,8cqw)] leading-tight font-extrabold text-balance">
                {children}
            </h1>
            <Logo className="text-[length:min(3.5cqh,3.5cqw)]" />
        </div>
    );
}
