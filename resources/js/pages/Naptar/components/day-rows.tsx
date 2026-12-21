import { ChevronDown } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { CallCode } from '@/components/foglalo/call-code';
import {
    Pill,
    StatusBadge,
    statusFill,
} from '@/components/foglalo/status-badge';
import type { BadgeStatus } from '@/components/foglalo/status-badge';
import {
    formatDay,
    formatDuration,
    formatTimeRange,
    minutesBetween,
    upperFirst,
} from '@/lib/format';
import { ANONYMIZED, SPECIES_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import type {
    Appointment,
    DayRow,
    IsoDateTime,
    QueueTicket,
} from '@/types/foglalo';
import { appointmentCommands } from '@/lib/staff-commands';
import type { CommandContext } from '@/lib/staff-commands';
import type { BookingRange } from '../types';
import { CommandButton, CommandList } from './command-buttons';

type DayRowsProps = {
    rows: DayRow[];
    now: IsoDateTime;
    isToday: boolean;
    queue: QueueTicket[];
    expandedId: number | null;
    onToggle: (appointmentId: number) => void;
    onBook: (range: BookingRange) => void;
    ctx: CommandContext;
};

/**
 * Idő | vizit + állat · kód | állapot | egy fő művelet. A rács a két tabletméreten azonos. Telefonon két sor:
 * idő és vizit, alatta állapot és művelet.
 */
const ROW_GRID =
    'grid min-h-16 grid-cols-[8rem_minmax(0,1fr)] items-center gap-x-4 gap-y-1 px-3 py-2 max-md:*:last:justify-self-end md:grid-cols-[7rem_minmax(0,1fr)_9rem_9.5rem]';

const INACTIVE: Appointment['status'][] = [
    'rejected',
    'expired',
    'cancelled',
    'no_show',
];

/** A sor címkéje: megérkezés után a jegy állapota, előtte a foglalásé. */
function badgeStatus(appointment: Appointment): BadgeStatus {
    const ticket = appointment.ticket;

    if (
        appointment.status === 'confirmed' &&
        ticket &&
        ticket.status !== 'reserved'
    ) {
        return ticket.status;
    }

    return appointment.status;
}

function TimeCell({ start, end }: { start: IsoDateTime; end: IsoDateTime }) {
    return (
        <span className="font-mono text-[15px] font-medium whitespace-nowrap">
            {formatTimeRange(start, end)}
        </span>
    );
}

function Title({
    title,
    sub,
    muted = false,
}: {
    title: string;
    sub?: ReactNode;
    muted?: boolean;
}) {
    return (
        <span className="flex min-w-0 flex-col">
            <span
                className={cn(
                    'truncate text-base font-semibold',
                    muted && 'text-mute',
                )}
            >
                {title}
            </span>
            {sub && (
                <span className="truncate text-[13px] text-mute">{sub}</span>
            )}
        </span>
    );
}

export function DayRows({
    rows,
    now,
    isToday,
    queue,
    expandedId,
    onToggle,
    onBook,
    ctx,
}: DayRowsProps) {
    return (
        <ol className="border-b border-line">
            {rows.map((row) => {
                if (row.kind === 'appointment') {
                    const appointment = row.appointment;
                    const code = appointment.ticket?.code;

                    return (
                        <AppointmentRow
                            key={`a-${appointment.id}`}
                            appointment={appointment}
                            queueTicket={queue.find((t) => t.code === code)}
                            expanded={expandedId === appointment.id}
                            onToggle={() => onToggle(appointment.id)}
                            now={now}
                            isToday={isToday}
                            ctx={ctx}
                        />
                    );
                }

                const minutes = minutesBetween(row.startsAt, row.endsAt);

                return (
                    <li
                        key={`${row.kind}-${row.startsAt}`}
                        className={cn(
                            ROW_GRID,
                            'border-t border-line',
                            // Ugyanaz a szürke, mint a naptár szünetén.
                            row.kind === 'break' && 'bg-ground',
                        )}
                    >
                        <TimeCell start={row.startsAt} end={row.endsAt} />
                        {row.kind === 'break' && (
                            <>
                                <Title title="Szünet" muted />
                                <span />
                                <span />
                            </>
                        )}
                        {row.kind === 'free' && (
                            <>
                                <Title
                                    title="Szabad"
                                    sub={formatDuration(minutes)}
                                />
                                <span />
                                <BookButton
                                    onClick={() =>
                                        onBook({
                                            startsAt: row.startsAt,
                                            endsAt: row.endsAt,
                                            internalLabel: null,
                                        })
                                    }
                                    subject={formatTimeRange(
                                        row.startsAt,
                                        row.endsAt,
                                    )}
                                />
                            </>
                        )}
                        {row.kind === 'internal_window' && (
                            <>
                                <Title
                                    title={row.label}
                                    sub={`Csak személyzet · ${row.free ? 'szabad' : 'foglalt'}`}
                                />
                                <span>
                                    <Pill tone="neutral">Belső sáv</Pill>
                                </span>
                                {row.free ? (
                                    <BookButton
                                        onClick={() =>
                                            onBook({
                                                startsAt: row.startsAt,
                                                endsAt: row.endsAt,
                                                internalLabel: row.label,
                                            })
                                        }
                                        subject={`belső sáv, ${row.label}`}
                                    />
                                ) : (
                                    <span />
                                )}
                            </>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}

function BookButton({
    onClick,
    subject,
}: {
    onClick: () => void;
    subject: string;
}) {
    return (
        <CommandButton
            command={{
                key: 'book',
                label: 'Foglalás',
                tone: 'secondary',
                run: onClick,
            }}
            subject={subject}
        />
    );
}

function AppointmentRow({
    appointment,
    queueTicket,
    expanded,
    onToggle,
    now,
    isToday,
    ctx,
}: {
    appointment: Appointment;
    queueTicket: QueueTicket | undefined;
    expanded: boolean;
    onToggle: () => void;
    now: IsoDateTime;
    isToday: boolean;
    ctx: CommandContext;
}) {
    const details = appointment.details;
    const code = appointment.ticket?.code;
    const panelId = `reszletek-${appointment.id}`;
    const inactive = INACTIVE.includes(appointment.status);
    const badge = badgeStatus(appointment);
    const commands = appointmentCommands(appointment, queueTicket, {
        ...ctx,
        now,
        isToday,
    });
    const subject = details?.petName ?? code ?? appointment.serviceName;
    // A függő kérelemnél a fő művelet a részletek megnyitása: döntés előtt látszik a panasz.
    const primary =
        appointment.status === 'pending'
            ? {
                  key: 'review',
                  label: 'Elbírálás',
                  tone: 'primary' as const,
                  run: onToggle,
              }
            : // A lemondás csak a részletek között kínálkozik, a sorban nem fő művelet.
              commands.find(
                  (command) =>
                      !command.disabledReason && command.tone !== 'destructive',
              );

    return (
        <li className={cn('border-t border-line', statusFill[badge])}>
            <div className={ROW_GRID}>
                <TimeCell
                    start={appointment.startsAt}
                    end={appointment.endsAt}
                />
                <button
                    type="button"
                    aria-expanded={expanded}
                    aria-controls={panelId}
                    onClick={onToggle}
                    className="-mx-2 flex min-h-12 min-w-0 items-center gap-2 rounded-md px-2 text-left hover:bg-white/60"
                >
                    <Title
                        title={appointment.serviceName}
                        muted={inactive}
                        sub={
                            <>
                                {details
                                    ? (details.petName ?? ANONYMIZED)
                                    : 'Foglalt'}
                                {code && (
                                    <>
                                        {' · '}
                                        <span className="font-mono font-medium">
                                            {code}
                                        </span>
                                    </>
                                )}
                                {details?.returning === false &&
                                    ' · első látogatás'}
                            </>
                        }
                    />
                    <ChevronDown
                        aria-hidden="true"
                        className={cn(
                            'ml-auto size-5 shrink-0 text-mute transition-transform motion-reduce:transition-none',
                            expanded && 'rotate-180',
                        )}
                    />
                </button>
                <span>
                    <StatusBadge status={badge} />
                </span>
                {primary ? (
                    <CommandButton command={primary} subject={subject} />
                ) : (
                    <span />
                )}
            </div>
            {expanded && (
                <AppointmentDetails
                    id={panelId}
                    appointment={appointment}
                    commands={
                        <CommandList commands={commands} subject={subject} />
                    }
                />
            )}
        </li>
    );
}

/** A vizit részletei és műveletei: a listában a sor alatt, a naptár módban a részletek ablakában. */
export function AppointmentDetails({
    id,
    appointment,
    commands,
    className,
    scrollOnMount = true,
}: {
    id: string;
    appointment: Appointment;
    commands: ReactNode;
    className?: string;
    /** Listában (jóváhagyásra várók) hamis: ott minden panel nyitva van, nem görgethet mind. */
    scrollOnMount?: boolean;
}) {
    const details = appointment.details;
    const panel = useRef<HTMLElement>(null);

    // Megnyitáskor a döntés gombjai is a képernyőre kerülnek (a lista alján is).
    useEffect(() => {
        if (!scrollOnMount) {
            return;
        }

        const reduce = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;
        panel.current?.scrollIntoView({
            block: 'nearest',
            behavior: reduce ? 'auto' : 'smooth',
        });
    }, [scrollOnMount]);

    return (
        <section
            ref={panel}
            id={id}
            aria-label={`Részletek: ${details?.petName ?? appointment.serviceName}`}
            className={cn(
                'mb-3 flex flex-col gap-4 rounded-lg bg-paper p-4 md:ml-[7.5rem]',
                className,
            )}
        >
            {details ? (
                <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-[15px]">
                    <Field label="Gazdi">
                        {details.ownerName ?? ANONYMIZED}
                    </Field>
                    <Field label="Elérhetőség">
                        <span className="break-all">
                            {/* Név nélkül anonimizált; névvel a kézi foglalás e-mail nélkül is érvényes. */}
                            {details.email ??
                                (details.ownerName === null
                                    ? ANONYMIZED
                                    : 'Nincs megadva')}
                        </span>
                    </Field>
                    <Field label="Kisállat">
                        {details.petName ?? ANONYMIZED}
                        {details.species &&
                            `, ${SPECIES_LABELS[details.species]}`}
                    </Field>
                    <Field label="Látogatás">
                        {details.returning === null ? (
                            <span className="text-mute">Nincs megadva</span>
                        ) : details.returning ? (
                            'Járt már nálunk'
                        ) : (
                            <Pill tone="neutral">Első látogatás</Pill>
                        )}
                    </Field>
                    <Field label="Vizit">
                        {appointment.serviceName} ·{' '}
                        {formatDuration(appointment.durationMin)}
                    </Field>
                    <Field label="Időpont">
                        {upperFirst(formatDay(appointment.startsAt))},{' '}
                        <span className="font-mono">
                            {formatTimeRange(
                                appointment.startsAt,
                                appointment.endsAt,
                            )}
                        </span>
                    </Field>
                    <Field label="Panasz" wide>
                        {details.note ?? (
                            <span className="text-mute">Nincs megadva.</span>
                        )}
                    </Field>
                    <Field label="Foglalás">
                        {appointment.source === 'online'
                            ? 'Online, a gazdi foglalta'
                            : 'A személyzet rögzítette'}
                    </Field>
                    <Field label="Behívókód">
                        {appointment.ticket ? (
                            <CallCode
                                code={appointment.ticket.code}
                                className="text-xl"
                            />
                        ) : (
                            <span className="text-mute">
                                {appointment.status === 'pending'
                                    ? 'Elfogadáskor készül.'
                                    : 'Nincs érvényes kód.'}
                            </span>
                        )}
                    </Field>
                </dl>
            ) : (
                <p>A foglalás részletei ebben a nézetben nem láthatók.</p>
            )}
            {commands}
        </section>
    );
}

function Field({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div className={cn('flex flex-col gap-0.5', wide && 'col-span-2')}>
            <dt className="text-[13px] font-semibold text-mute">{label}</dt>
            <dd>{children}</dd>
        </div>
    );
}
