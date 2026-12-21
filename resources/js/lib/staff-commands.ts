/**
 * Melyik művelet érhető el egy vizitnél vagy jegynél (MUSZAKI-TERV 4. fejezet). A napi sor és a
 * várólista ugyanezt a listát használja; az első elem a fő művelet. A szerver minden
 * állapotváltást újra ellenőriz, ez csak a felajánlott gombokat adja.
 */
import { formatTime } from '@/lib/format';
import type {
    Appointment,
    IsoDateTime,
    QueueTicket,
    StaffAction,
} from '@/types/foglalo';

/** Megerősítést kérő művelet párbeszédablaka (elbírálás, lemondás, „Nem jelent meg”, érvénytelenítés). */
export type CommandDialog =
    | {
          kind: 'approve' | 'reject' | 'cancel' | 'no_show' | 'reschedule';
          appointmentId: number;
      }
    | { kind: 'void'; ticketId: number };

export type Command = {
    key: string;
    label: string;
    run: () => void;
    tone: 'primary' | 'secondary' | 'destructive';
    /** Ha nem null, a gomb tiltott, és ez a magyarázat látszik mellette. */
    disabledReason?: string | null;
};

export type CommandContext = {
    onAction: (action: StaffAction) => void;
    openDialog: (dialog: CommandDialog) => void;
    /** A behívás célállomása (szabad szöveg, üresen nincs célállomás). */
    destination: string;
};

export function ticketCommands(
    ticket: QueueTicket,
    ctx: CommandContext,
): Command[] {
    const ticketId = ticket.id;
    const run = (type: 'repeat' | 'requeue' | 'start' | 'finish') => () =>
        ctx.onAction({ type, ticketId });
    const voidTicket: Command = {
        key: 'void',
        label: 'Érvénytelenítés',
        tone: 'destructive',
        run: () => ctx.openDialog({ kind: 'void', ticketId }),
    };

    switch (ticket.status) {
        case 'waiting':
            return [
                {
                    key: 'call',
                    label: 'Behívás',
                    tone: 'primary',
                    run: () =>
                        ctx.onAction({
                            type: 'call',
                            ticketId,
                            destination: ctx.destination.trim() || null,
                        }),
                },
                voidTicket,
            ];
        case 'called':
            return [
                {
                    key: 'start',
                    label: 'Ellátás kezdete',
                    tone: 'primary',
                    run: run('start'),
                },
                {
                    key: 'repeat',
                    label: 'Ismétlés',
                    tone: 'secondary',
                    run: run('repeat'),
                },
                {
                    key: 'requeue',
                    label: 'Vissza a sorba',
                    tone: 'secondary',
                    run: run('requeue'),
                },
                voidTicket,
            ];
        case 'serving':
            return [
                {
                    key: 'finish',
                    label: 'Ellátás vége',
                    tone: 'primary',
                    run: run('finish'),
                },
            ];
    }
}

/**
 * A vizit műveletei. Az érkezés után a várólista-jegy dönt (behívás, ellátás); érkeztetés és
 * „Nem jelent meg” csak a mai napon, az utóbbi a tervezett vég után. Lemondani függő vagy
 * visszaigazolt vizitet lehet, amíg a jegye nincs a várólistán; átfoglalni ugyanekkor.
 */
export function appointmentCommands(
    appointment: Appointment,
    queueTicket: QueueTicket | undefined,
    ctx: CommandContext & { now: IsoDateTime; isToday: boolean },
): Command[] {
    const appointmentId = appointment.id;
    const ticket = appointment.ticket;
    // Az átfoglalás feltételei a lemondáséval azonosak, ezért mindig együtt szerepelnek.
    const changeVisit: Command[] = [
        {
            key: 'reschedule',
            label: 'Átfoglalás',
            tone: 'secondary',
            run: () => ctx.openDialog({ kind: 'reschedule', appointmentId }),
        },
        {
            key: 'cancel',
            label: 'Lemondás',
            tone: 'destructive',
            run: () => ctx.openDialog({ kind: 'cancel', appointmentId }),
        },
    ];

    if (appointment.status === 'pending') {
        return [
            {
                key: 'approve',
                label: 'Elfogadás',
                tone: 'primary',
                run: () => ctx.openDialog({ kind: 'approve', appointmentId }),
            },
            {
                key: 'reject',
                label: 'Elutasítás',
                tone: 'destructive',
                run: () => ctx.openDialog({ kind: 'reject', appointmentId }),
            },
            ...changeVisit,
        ];
    }

    if (appointment.status !== 'confirmed') {
        return [];
    }

    if (ticket?.status === 'reserved' && ctx.isToday) {
        const ended = new Date(ctx.now) >= new Date(appointment.endsAt);

        return [
            {
                key: 'arrive',
                label: 'Érkeztetés',
                tone: 'primary',
                run: () =>
                    ctx.onAction({
                        type: 'arrive',
                        appointmentId,
                        publicId: appointment.publicId,
                    }),
            },
            {
                key: 'no_show',
                label: 'Nem jelent meg',
                tone: 'secondary',
                run: () => ctx.openDialog({ kind: 'no_show', appointmentId }),
                disabledReason: ended
                    ? null
                    : `A tervezett vég (${formatTime(appointment.endsAt)}) után állítható be.`,
            },
            ...changeVisit,
        ];
    }

    if (!ticket || ticket.status === 'reserved' || ticket.status === 'void') {
        return changeVisit;
    }

    // Behívott vagy ellátás alatt lévő jegyet csak a behívó munkatárs kezel.
    if (
        !queueTicket ||
        (queueTicket.status !== 'waiting' && !queueTicket.isOwn)
    ) {
        return [];
    }

    return ticketCommands(queueTicket, ctx);
}
