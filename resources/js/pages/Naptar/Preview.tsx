/**
 * DEMÓ – előnézeti csomagoló a munkatársi napi nézethez (/elonezet/naptar…, csak helyi környezet).
 * A változatot az útvonal adja propsban, a demóadat a @/demo fixture-jeiből jön, a műveleteket
 * a demo-actions helyben utánozza (élesben a szerver dönt és flash-üzenetet küld).
 */
import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { kioskSettings } from '@/demo/admin';
import { DEMO_DATE, demoAt, services, staffMinta } from '@/demo/clinic';
import {
    DEMO_STAFF_NOW,
    appointmentMogyoro,
    staffBookingOptions,
    staffDayEmpty,
    staffDayMinta,
    staffDaysMintaLater,
} from '@/demo/naptar';
import { queueEmpty, queueForMinta } from '@/demo/waiting-room';
import type { ConnectionStatus, DayRow } from '@/types/foglalo';
import NaptarDay from './Day';
import { applyDemoAction, pendingDays } from './demo-actions';
import type { DemoState } from './demo-actions';
import type { NaptarDialog } from './types';

export type NaptarVariant =
    | 'nap'
    | 'reszletek'
    | 'elbiralas'
    | 'kezi-foglalas'
    | 'belso-sav'
    | 'ellatas'
    | 'ervenytelenites'
    | 'ujracsatlakozas'
    | 'nincs-kapcsolat'
    | 'ures';

const bookingServices = services.filter(
    (service) => service.active && service.staffIds.includes(staffMinta.id),
);

function rowRange(kind: DayRow['kind']) {
    const row = staffDayMinta.rows.find((r) => r.kind === kind);

    return row && row.kind !== 'appointment'
        ? {
              startsAt: row.startsAt,
              endsAt: row.endsAt,
              internalLabel: row.kind === 'internal_window' ? row.label : null,
          }
        : null;
}

function initialState(variant: NaptarVariant): DemoState {
    const base: DemoState = {
        day: staffDayMinta,
        queue: variant === 'ures' ? queueEmpty : queueForMinta,
        bookingOptions: staffBookingOptions,
    };

    if (variant !== 'ellatas') {
        return base;
    }

    // N8T3 ellátás alatt, Bodri (K7M4) behívva: mindkét saját jegy-állapot látszik.
    const called = applyDemoAction(
        base,
        { type: 'call', ticketId: 1, destination: '2. rendelő' },
        DEMO_STAFF_NOW,
        bookingServices,
    ).state;

    return applyDemoAction(
        called,
        { type: 'start', ticketId: 4 },
        DEMO_STAFF_NOW,
        bookingServices,
    ).state;
}

const dialogs: Partial<Record<NaptarVariant, NaptarDialog>> = {
    elbiralas: { kind: 'reject', appointmentId: appointmentMogyoro.id },
    'kezi-foglalas': { kind: 'book', range: rowRange('free') },
    'belso-sav': { kind: 'book', range: rowRange('internal_window') },
    ervenytelenites: { kind: 'void', ticketId: 2 },
};

// Az ellátás-változat később játszódik: P5R2 ekkor már 30 percnél régebben vár (harmadik fokozat).
const nowFor = (variant: NaptarVariant) =>
    variant === 'ellatas' ? demoAt('16:20') : DEMO_STAFF_NOW;

const connections: Partial<Record<NaptarVariant, ConnectionStatus>> = {
    ujracsatlakozas: 'reconnecting',
    'nincs-kapcsolat': 'offline',
};

export default function NaptarPreview({ variant }: { variant: NaptarVariant }) {
    const query = usePage().url.split('?')[1] ?? '';
    const requested = new URLSearchParams(query).get('datum');
    const [state, setState] = useState(() => initialState(variant));
    // A későbbi napok függő kérelmei is elbírálhatók; a várólista csak a mai napé.
    const [laterDays, setLaterDays] = useState(staffDaysMintaLater);
    const [issuing, setIssuing] = useState(kioskSettings);
    const now = nowFor(variant);

    const date =
        requested && /^\d{4}-\d{2}-\d{2}$/.test(requested)
            ? requested
            : variant === 'ures'
              ? staffDayEmpty.date
              : DEMO_DATE;
    // A demóban a vizsgált nap (2027. január 13.) és két későbbi nap van kitöltve, a többi üres.
    const days = [state.day, ...laterDays];
    const day = days.find((d) => d.date === date) ?? { ...staffDayEmpty, date };

    return (
        <NaptarDay
            day={day}
            today={DEMO_DATE}
            now={now}
            queue={state.queue}
            pendingDays={pendingDays(days)}
            bookingServices={bookingServices}
            bookingOptions={state.bookingOptions}
            defaultDestination="2. rendelő"
            rooms={['1. rendelő', '2. rendelő']}
            issuing={issuing}
            onIssuingChange={setIssuing}
            connection={connections[variant] ?? 'online'}
            initialExpandedId={
                variant === 'reszletek' || variant === 'elbiralas'
                    ? appointmentMogyoro.id
                    : null
            }
            initialDialog={dialogs[variant] ?? null}
            // Helyben, végpont nélkül: a demónap kínálata a vizit szolgáltatására, más napon nincs szabad kezdés.
            loadRescheduleOptions={(appointment, requestedDate, staffId) =>
                Promise.resolve({
                    date: requestedDate,
                    staffId,
                    slots:
                        requestedDate === state.day.date
                            ? (state.bookingOptions[appointment.serviceId] ??
                              [])
                            : [],
                })
            }
            onAction={(action) => {
                const result = applyDemoAction(
                    { ...state, day },
                    action,
                    now,
                    bookingServices,
                );

                if (day.date === state.day.date) {
                    setState(result.state);
                } else {
                    setLaterDays(
                        laterDays.map((d) =>
                            d.date === day.date ? result.state.day : d,
                        ),
                    );
                }

                toast(result.message);
            }}
        />
    );
}
