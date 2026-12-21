import { Clock } from 'lucide-react';
import { STATUS_LABELS } from '@/components/foglalo/status-badge';
import {
    formatTime,
    formatWaiting,
    isOverdue,
    minutesBetween,
    waitTier,
} from '@/lib/format';
import type { WaitTier } from '@/lib/format';
import { TICKET_SOURCE_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import type { IsoDateTime, QueueTicket } from '@/types/foglalo';

/** Az egyetlen háromlépcsős várakozási skála: halvány, tinta félkövér, tintakitöltés. */
const tierClasses: Record<WaitTier, string> = {
    short: 'text-mute',
    medium: 'font-semibold text-ink',
    long: 'rounded-sm bg-ink px-1.5 font-bold text-white',
};

/**
 * „vár 6 perce” a háromlépcsős skála szerinti kiemeléssel. `overdue`: a tervezett kezdéshez képest 15 percnél többet
 * csúszik, ekkor piros (sürgős) és a felolvasó is kimondja.
 */
export function WaitTime({
    since,
    now,
    overdue = false,
}: {
    since: IsoDateTime;
    now: IsoDateTime;
    overdue?: boolean;
}) {
    const tier = waitTier(minutesBetween(since, now));

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1',
                overdue ? 'font-bold text-urgent-ink' : tierClasses[tier],
            )}
        >
            {(overdue || tier !== 'short') && (
                <Clock
                    aria-hidden="true"
                    className="size-3.5"
                    strokeWidth={2.5}
                />
            )}
            {formatWaiting(since, now)}
            {overdue && (
                <span className="sr-only">
                    , több mint 15 perce csúszik az időpontja
                </span>
            )}
        </span>
    );
}

/**
 * A várólista-csonk info-oldala (a `TicketStub` gyereke). Másik munkatárs előjegyzésénél
 * csak a mód látszik; behívott vagy ellátás alatti jegynél az állapot és a célállomás.
 */
export function StubInfo({
    ticket,
    now,
}: {
    ticket: QueueTicket;
    now: IsoDateTime;
}) {
    if (ticket.source === 'appointment' && !ticket.isOwn) {
        return (
            <>
                <span className="block font-semibold text-ink">Előjegyzés</span>
                <span className="block text-mute">másik munkatársnál</span>
            </>
        );
    }

    if (ticket.status !== 'waiting') {
        return (
            <>
                <span className="block font-semibold text-ink">
                    {STATUS_LABELS[ticket.status]}
                </span>
                <span className="block text-ink">
                    {ticket.destination ?? 'Nincs célállomás'}
                </span>
            </>
        );
    }

    return (
        <>
            <span className="block font-semibold text-ink">
                {ticket.source === 'appointment'
                    ? `Előjegyzés${ticket.plannedStart ? ` ${formatTime(ticket.plannedStart)}` : ''}`
                    : TICKET_SOURCE_LABELS[ticket.source]}
            </span>
            <span className="block">
                <WaitTime
                    since={ticket.waitingSince}
                    now={now}
                    overdue={isOverdue(
                        ticket.plannedStart,
                        ticket.waitingSince,
                        now,
                    )}
                />
            </span>
        </>
    );
}
