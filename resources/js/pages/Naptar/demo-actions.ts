/**
 * DEMÓ – csak az előnézethez. A munkatársi műveletek helyi utánzata (MUSZAKI-TERV 4. fejezet),
 * hogy az előnézet végigkattintható legyen. Élesben a szerver dönt és újratölti a nézetet;
 * ezt a fájlt a valódi oldal nem használja.
 */
import { demoAddMinutes } from '@/demo/clinic';
import { formatTime } from '@/lib/format';
import type {
    Appointment,
    DayRow,
    IsoDateTime,
    QueueTicket,
    PendingDay,
    Service,
    SlotOption,
    StaffAction,
    StaffDay,
    TicketStatus,
} from '@/types/foglalo';

export type DemoState = {
    day: StaffDay;
    queue: QueueTicket[];
    bookingOptions: Record<number, SlotOption[]>;
};

/** A függő kérelmek naponként a napok soraiból (élesben a szerver számolja). */
export function pendingDays(days: StaffDay[]): PendingDay[] {
    return days
        .map((day) => ({
            date: day.date,
            count: day.rows.filter(
                (row) =>
                    row.kind === 'appointment' &&
                    row.appointment.status === 'pending',
            ).length,
        }))
        .filter((day) => day.count > 0)
        .sort((a, b) => a.date.localeCompare(b.date));
}

/** Kitalált, jól megkülönböztethető kódok az előnézetben elfogadott és rögzített vizitekhez. */
const DEMO_NEW_CODES = ['M3W7', 'X4P9', 'B6Y2', 'V9C4', 'F3H8'];

function rowStart(row: DayRow): IsoDateTime {
    return row.kind === 'appointment' ? row.appointment.startsAt : row.startsAt;
}

const byStart = (a: DayRow, b: DayRow) =>
    new Date(rowStart(a)).getTime() - new Date(rowStart(b)).getTime();

function mapAppointments(
    rows: DayRow[],
    match: (appointment: Appointment) => boolean,
    change: (appointment: Appointment) => Appointment,
): DayRow[] {
    return rows.map((row) =>
        row.kind === 'appointment' && match(row.appointment)
            ? { ...row, appointment: change(row.appointment) }
            : row,
    );
}

function nextCode(state: DemoState): string {
    const used = new Set([
        ...state.queue.map((ticket) => ticket.code),
        ...state.day.rows.flatMap((row) =>
            row.kind === 'appointment' && row.appointment.ticket
                ? [row.appointment.ticket.code]
                : [],
        ),
    ]);

    return DEMO_NEW_CODES.find((code) => !used.has(code)) ?? 'Z7K2';
}

const overlaps = (
    a: { startsAt: string; endsAt: string },
    b: { startsAt: string; endsAt: string },
) =>
    new Date(a.startsAt) < new Date(b.endsAt) &&
    new Date(b.startsAt) < new Date(a.endsAt);

/** Egy művelet alkalmazása; az eredmény az új állapot és a visszajelző üzenet (a szerver flash-üzenete helyett). */
export function applyDemoAction(
    state: DemoState,
    action: StaffAction,
    now: IsoDateTime,
    services: Service[],
): { state: DemoState; message: string } {
    const rows = state.day.rows;
    const withRows = (next: DayRow[], extra: Partial<DemoState> = {}) => ({
        ...state,
        ...extra,
        day: { ...state.day, rows: next },
    });

    if (action.type === 'book') {
        const service = services.find((s) => s.id === action.booking.serviceId);

        if (!service) {
            return { state, message: 'A szolgáltatás nem foglalható.' };
        }

        const startsAt = action.booking.startsAt;
        const appointment: Appointment = {
            id:
                Math.max(
                    0,
                    ...rows.map((r) =>
                        r.kind === 'appointment' ? r.appointment.id : 0,
                    ),
                ) + 1,
            publicId: `demo-kezi-${startsAt}`,
            staffId: state.day.staff.id,
            serviceId: service.id,
            serviceName: service.name,
            durationMin: service.durationMin,
            startsAt,
            endsAt: demoAddMinutes(startsAt, service.durationMin),
            status: 'confirmed',
            source: 'staff',
            approvalMode: service.approvalMode,
            details: action.booking.details,
            ticket: {
                code: nextCode(state),
                status: 'reserved',
                arrivedAt: null,
            },
        };
        const next = rows.flatMap((row): DayRow[] => {
            if (row.kind === 'free' && overlaps(row, appointment)) {
                return [
                    { ...row, endsAt: appointment.startsAt },
                    { ...row, startsAt: appointment.endsAt },
                ].filter(
                    (part) => new Date(part.startsAt) < new Date(part.endsAt),
                );
            }

            if (row.kind === 'internal_window' && overlaps(row, appointment)) {
                return [{ ...row, free: false }];
            }

            return [row];
        });
        next.push({ kind: 'appointment', appointment });
        // Stabil rendezés: azonos kezdésnél a belső sáv a foglalás elé kerül.
        next.sort(byStart);

        const bookingOptions = Object.fromEntries(
            Object.entries(state.bookingOptions).map(([id, slots]) => [
                id,
                slots.filter((slot) => !overlaps(slot, appointment)),
            ]),
        );

        return {
            state: withRows(next, { bookingOptions }),
            message: `Foglalás rögzítve: ${formatTime(startsAt)}, ${service.name}.`,
        };
    }

    if ('appointmentId' in action) {
        const target = rows.find(
            (row) =>
                row.kind === 'appointment' &&
                row.appointment.id === action.appointmentId,
        );

        if (target?.kind !== 'appointment') {
            return { state, message: 'A vizit nem található.' };
        }

        const appointment = target.appointment;
        const pet = appointment.details?.petName ?? 'A gazdi';
        const update = (change: (a: Appointment) => Appointment) =>
            mapAppointments(rows, (a) => a.id === appointment.id, change);

        switch (action.type) {
            case 'approve':
                return {
                    state: withRows(
                        update((a) => ({
                            ...a,
                            status: 'confirmed',
                            ticket: {
                                code: nextCode(state),
                                status: 'reserved',
                                arrivedAt: null,
                            },
                        })),
                    ),
                    message:
                        'Kérelem elfogadva. A gazdi visszaigazoló e-mailt kap.',
                };
            case 'reject':
                return {
                    state: withRows(
                        update((a) => ({ ...a, status: 'rejected' })),
                    ),
                    message: 'Kérelem elutasítva. Az időpont felszabadult.',
                };
            case 'cancel':
                return {
                    state: withRows(
                        update((a) => ({
                            ...a,
                            status: 'cancelled',
                            ticket: a.ticket && { ...a.ticket, status: 'void' },
                        })),
                    ),
                    message: 'Vizit lemondva. Az időpont felszabadult.',
                };
            case 'reschedule': {
                // Az állapot marad; visszaigazolt vizit új kódot kap (E1). A szabad sorokat a demó nem számolja újra.
                const code =
                    appointment.status === 'confirmed' ? nextCode(state) : null;
                const moved = update((a) => ({
                    ...a,
                    staffId: action.staffId,
                    startsAt: action.startsAt,
                    endsAt: demoAddMinutes(action.startsAt, a.durationMin),
                    ticket: code
                        ? { code, status: 'reserved', arrivedAt: null }
                        : a.ticket,
                }));
                moved.sort(byStart);

                return {
                    state: withRows(moved),
                    message: code
                        ? `Átfoglalva: ${formatTime(action.startsAt)}. Új kód: ${code}.`
                        : `Átfoglalva: ${formatTime(action.startsAt)}.`,
                };
            }
            case 'no_show':
                return {
                    state: withRows(
                        update((a) => ({
                            ...a,
                            status: 'no_show',
                            ticket: a.ticket && { ...a.ticket, status: 'void' },
                        })),
                    ),
                    message: `${pet}: nem jelent meg. A jegy érvénytelen.`,
                };
            case 'arrive': {
                const code = appointment.ticket?.code;

                if (!code) {
                    return { state, message: 'Ehhez a vizithez nincs jegy.' };
                }

                return {
                    state: withRows(
                        update((a) => ({
                            ...a,
                            ticket: { code, status: 'waiting', arrivedAt: now },
                        })),
                        {
                            queue: [
                                ...state.queue,
                                {
                                    id:
                                        Math.max(
                                            0,
                                            ...state.queue.map((t) => t.id),
                                        ) + 1,
                                    code,
                                    source: 'appointment',
                                    status: 'waiting',
                                    waitingSince: now,
                                    plannedStart: appointment.startsAt,
                                    isOwn: true,
                                    destination: null,
                                },
                            ],
                        },
                    ),
                    message: `${pet} megérkezett, kódja ${code}.`,
                };
            }
        }
    }

    const ticket = state.queue.find((t) => t.id === action.ticketId);

    if (!ticket) {
        return { state, message: 'A jegy már nincs a várólistán.' };
    }

    /** A kapcsolt foglalás (azonos kód) jegyállapota, lezárásnál a foglalás állapota is. */
    const linkedRows = (status: TicketStatus, linked?: Appointment['status']) =>
        mapAppointments(
            rows,
            (a) => a.ticket?.code === ticket.code,
            (a) => ({
                ...a,
                status: linked ?? a.status,
                ticket: a.ticket && { ...a.ticket, status },
            }),
        );
    const setTicket = (
        change: Pick<QueueTicket, 'status'> & Partial<QueueTicket>,
    ) =>
        withRows(linkedRows(change.status), {
            queue: state.queue.map((t) =>
                t.id === ticket.id ? { ...t, ...change } : t,
            ),
        });
    const removeTicket = (
        status: 'done' | 'void',
        linked?: Appointment['status'],
    ) =>
        withRows(linkedRows(status, linked), {
            queue: state.queue.filter((t) => t.id !== ticket.id),
        });

    switch (action.type) {
        case 'call':
            return {
                state: setTicket({
                    status: 'called',
                    destination: action.destination,
                    isOwn: true,
                }),
                message: action.destination
                    ? `${ticket.code} behívva: ${action.destination}.`
                    : `${ticket.code} behívva.`,
            };
        case 'repeat':
            return { state, message: `${ticket.code} ismét a kijelzőn.` };
        case 'requeue':
            return {
                state: setTicket({ status: 'waiting', destination: null }),
                message: `${ticket.code} visszakerült a sorba.`,
            };
        case 'start':
            return {
                state: setTicket({ status: 'serving' }),
                message: `${ticket.code}: ellátás elkezdve.`,
            };
        case 'finish':
            return {
                state: removeTicket('done', 'completed'),
                message: `${ticket.code}: ellátás lezárva.`,
            };
        case 'void':
            return {
                state: removeTicket('void'),
                message: `${ticket.code} érvénytelenítve.`,
            };
    }
}
