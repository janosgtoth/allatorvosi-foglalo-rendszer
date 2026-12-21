import type { ReactNode } from 'react';
import { TicketStub } from '@/components/foglalo/ticket-stub';
import { formatTime } from '@/lib/format';
import type { IsoDateTime } from '@/types/foglalo';

/**
 * A QR-os út eredménye: a jegycsonk a kóddal és az időponttal, alatta a következő lépés.
 * A telefon a gazdi saját eszköze, ezért a kód nem tűnik el (a sorszámkiadóval ellentétben).
 */
export function QrTicket({
    code,
    timeLabel,
    time,
    children,
}: {
    code: string;
    /** A csonk jobb oldalán, pl. „Érkezett” vagy „Kiadva”. */
    timeLabel: string;
    time: IsoDateTime;
    /** Kiegészítő szöveg a „figyelje a kijelzőt” alatt. */
    children?: ReactNode;
}) {
    return (
        <>
            <TicketStub
                code={code}
                size="lg"
                label="Behívókód"
                className="mt-6 w-full motion-safe:animate-tear-in"
            >
                {timeLabel}
                <br />
                <span className="font-mono font-extrabold">
                    {formatTime(time)}
                </span>
            </TicketStub>
            <p className="mt-6 text-2xl leading-tight font-extrabold text-balance">
                Kérjük, figyelje a kijelzőt!
            </p>
            <p className="mt-2 text-lg text-pretty">
                A váróteremben ezzel a kóddal hívjuk be.
            </p>
            {children}
        </>
    );
}
