/**
 * Időtengelyes napi rács munkatársanként: az Admin › Össznézet és a napi nézet naptár módja (08) is ezt használja.
 * A határok és a rácson való foglalás számítása az `overview-grid`-ben van.
 */
import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { CSSProperties, PointerEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import { CallCode } from '@/components/foglalo/call-code';
import {
    Pill,
    StatusBadge,
    statusFill,
} from '@/components/foglalo/status-badge';
import type { BadgeStatus } from '@/components/foglalo/status-badge';
import { formatTime, formatTimeRange, minutesBetween } from '@/lib/format';
import { ANONYMIZED } from '@/lib/labels';
import { cn } from '@/lib/utils';
import { minuteOfDay, timeOfMinutes } from '@/pages/Admin/lib';
import {
    checkPick,
    dayGridBounds,
    endMinute,
    minuteAt,
    normalizePick,
    PICK_STEP,
} from '@/pages/Admin/overview-grid';
import type { BookableRow } from '@/pages/Admin/overview-grid';
import type {
    Appointment,
    AppointmentStatus,
    DayRow,
    IsoDateTime,
    StaffDay,
} from '@/types/foglalo';

/** Kattintás (vég: null, a vizittípus hossza számít) vagy húzás egy oszlop szabad idejére; percek éjfél óta. */
export type GridPick = (
    day: StaffDay,
    zone: BookableRow,
    start: number,
    end: number | null,
) => void;

/** Egy 10 perces rácssor magassága (rem). */
const ROW_REM = 2.25;
const TIME_COLUMN = '4.5rem';
/** A szerver kapacitásával egyezően: a lemondott, elutasított és lejárt vizit nem foglal. */
const BOOKED_STATUSES: AppointmentStatus[] = [
    'pending',
    'confirmed',
    'completed',
    'no_show',
];

/** Lemondott, elutasított vagy lejárt: a vizit ideje újra szabad (a lista alapból el is rejti). */
export function isReleased(appointmentStatus: AppointmentStatus): boolean {
    return !BOOKED_STATUSES.includes(appointmentStatus);
}

/**
 * A mai rács első perce: a jelen félórája, vagy a még látszó (folyó, csúszó) vizit korábbi kezdetének félórája; a
 * rendelési idő eleje előtt soha.
 */
export function todayGridStart(
    boundsStart: number,
    nowMinute: number,
    visibleStarts: number[],
): number {
    return Math.max(
        boundsStart,
        Math.floor(Math.min(nowMinute, ...visibleStarts) / 30) * 30,
    );
}

/** A gazdi a váróban vagy a rendelőben van: a vizit akkor is folyamatban van, ha a tervezett vége elmúlt (csúszás). */
const PRESENT_TICKETS = ['waiting', 'called', 'serving'];

/** Lezajlott: a tervezett vége elmúlt, és a gazdi már nincs a váróban vagy a rendelőben. */
export function isOver(appointment: Appointment, now: IsoDateTime): boolean {
    return (
        Date.parse(appointment.endsAt) <= Date.parse(now) &&
        !PRESENT_TICKETS.includes(appointment.ticket?.status ?? '')
    );
}

/**
 * A lemondott, elutasított és lejárt vizit idejét a szerver szabadnak adja: a rácson ne takarja el a foglalás elől.
 * Csak a kifejezetten erre az állapotra szűrt Össznézet mutatja.
 */
export function hiddenOnGrid(
    appointmentStatus: AppointmentStatus,
    filter: AppointmentStatus | 'all',
): boolean {
    return isReleased(appointmentStatus) && filter !== appointmentStatus;
}

/** Megérkezett vagy behívott vizitnél a jegy állapota a beszédesebb. */
function badgeFor(appointment: Appointment): BadgeStatus {
    const ticket = appointment.ticket;

    return appointment.status === 'confirmed' &&
        ticket &&
        ticket.status !== 'reserved'
        ? ticket.status
        : appointment.status;
}

/** A keret; a háttér a statusFill-ből jön, ugyanúgy, mint a napi listában. */
function blockTone(status: BadgeStatus): string {
    switch (status) {
        case 'pending':
            return 'border-dashed border-amber-ink';
        case 'confirmed':
            return 'border-teal';
        case 'waiting':
        case 'called':
        case 'serving':
            return 'border-ink';
        default:
            return 'border-line';
    }
}

function daySummary(day: StaffDay) {
    let booked = 0;
    let free = 0;
    let pending = 0;

    for (const row of day.rows) {
        if (row.kind === 'free') {
            free += minutesBetween(row.startsAt, row.endsAt);
        } else if (
            row.kind === 'appointment' &&
            BOOKED_STATUSES.includes(row.appointment.status)
        ) {
            booked += row.appointment.durationMin;
            pending += row.appointment.status === 'pending' ? 1 : 0;
        }
    }

    return { booked, free, pending };
}

export function Minutes({
    value,
    className,
}: {
    value: number;
    className?: string;
}) {
    return (
        <span className={cn('font-mono font-medium text-ink', className)}>
            {value}
        </span>
    );
}

export function DayGrid({
    days,
    now,
    status = 'all',
    openHref,
    onOpen,
    onPick,
    fromNow = false,
}: {
    days: StaffDay[];
    /** Csak a mai napon: az „élőfej” vonala. */
    now: IsoDateTime | null;
    /**
     * A mai napi nézet: az elmúlt idő nem látszik. A rács a jelen félórájától indul, vagy a még folyó (folynia kellő) vizit
     * kezdetétől, ha az korábbi (felhasználói visszajelzés, 2026-12-16).
     */
    fromNow?: boolean;
    status?: AppointmentStatus | 'all';
    /** A vizit megnyitása a munkatárs napi nézetében (élőben; az előnézetben nincs). */
    openHref?: (appointment: Appointment) => string;
    /** A napi nézet naptár módja: a vizit gombja a részleteket nyitja. */
    onOpen?: (appointment: Appointment) => void;
    /** A napi nézet naptár módja: foglalás kattintással vagy húzással. */
    onPick?: GridPick;
}) {
    const bounds = dayGridBounds(days);

    if (bounds === null) {
        return (
            <p className="border-t-2 border-ink py-10 text-lg text-mute">
                Ezen a napon a kiválasztott munkatársak nem rendelnek.
            </p>
        );
    }

    const nowMinute = now ? minuteOfDay(now) : null;
    const visibleStarts = days.flatMap((day) =>
        day.rows.flatMap((row) =>
            row.kind === 'appointment' &&
            !hiddenOnGrid(row.appointment.status, status)
                ? [minuteOfDay(row.appointment.startsAt)]
                : [],
        ),
    );
    const gridStart =
        fromNow && nowMinute !== null
            ? todayGridStart(bounds.start, nowMinute, visibleStarts)
            : bounds.start;
    const gridEnd = bounds.end;

    if (gridStart >= gridEnd) {
        return (
            <p className="border-t-2 border-ink py-10 text-lg text-mute">
                A mai rendelési idő véget ért. A listanézet a nap összes
                vizitjét mutatja.
            </p>
        );
    }

    /** Az elmúlt, már nem látszó időbe eső sáv. */
    const beforeGrid = (endsAt: IsoDateTime) => endMinute(endsAt) <= gridStart;
    const rowCount = (gridEnd - gridStart) / 10;
    const columns = `${TIME_COLUMN} repeat(${days.length}, minmax(15rem, 1fr))`;
    const top = (minute: number) =>
        `${((minute - gridStart) / 10) * ROW_REM}rem`;
    const rows = (
        startsAt: IsoDateTime,
        endsAt: IsoDateTime,
    ): CSSProperties => ({
        // A 10 perces rácson kívüli idő (pl. 16:43) tört sorszám volna, és a kártya a rács alá csúszna: a sor kifelé kerekít.
        // A rács előtt kezdődő sáv (pl. a reggel óta tartó műszak) a rács tetejétől látszik.
        gridRow: `${Math.max(1, Math.floor((minuteOfDay(startsAt) - gridStart) / 10) + 1)} / ${Math.ceil((endMinute(endsAt) - gridStart) / 10) + 1}`,
    });
    const labels = Array.from(
        { length: rowCount / 3 + 1 },
        (_, index) => gridStart + index * 30,
    );

    return (
        <div className="overflow-x-auto pb-2">
            {/* Széles kijelzőn sem nyúlnak 34 rem fölé az oszlopok: a címke közel marad a vizithez. */}
            <div
                className="min-w-fit"
                style={{
                    maxWidth: `calc(${TIME_COLUMN} + ${days.length * 34}rem)`,
                }}
            >
                <div
                    className="grid border-b-2 border-ink"
                    style={{ gridTemplateColumns: columns }}
                >
                    <div />
                    {days.map((day) => {
                        const summary = daySummary(day);

                        return (
                            <div
                                key={day.staff.id}
                                className="flex flex-col gap-1 px-3 pb-3"
                            >
                                <h2 className="text-lg font-bold">
                                    {day.staff.displayName}
                                </h2>
                                <p className="text-sm text-mute">
                                    {day.shift ? (
                                        <>
                                            Műszak{' '}
                                            <span className="font-mono font-medium text-ink">
                                                {formatTimeRange(
                                                    day.shift.startsAt,
                                                    day.shift.endsAt,
                                                )}
                                            </span>
                                        </>
                                    ) : (
                                        'Nem rendel'
                                    )}
                                </p>
                                <p className="text-sm text-mute">
                                    <Minutes value={summary.booked} /> perc
                                    foglalt · <Minutes value={summary.free} />{' '}
                                    perc szabad
                                    {summary.pending > 0 && (
                                        <>
                                            {' · '}
                                            <span className="font-semibold text-amber-ink">
                                                {summary.pending} függő
                                            </span>
                                        </>
                                    )}
                                </p>
                            </div>
                        );
                    })}
                </div>

                <div
                    className="relative mt-3 grid"
                    style={{
                        gridTemplateColumns: columns,
                        gridTemplateRows: `repeat(${rowCount}, ${ROW_REM}rem)`,
                    }}
                >
                    {labels.map((minute) => (
                        <span
                            key={minute}
                            aria-hidden="true"
                            className={cn(
                                'absolute left-0 -translate-y-1/2 pr-3 text-right font-mono text-[13px] leading-none',
                                minute % 60 === 0
                                    ? 'font-extrabold text-ink'
                                    : 'font-medium text-mute',
                            )}
                            style={{ top: top(minute), width: TIME_COLUMN }}
                        >
                            {timeOfMinutes(minute)}
                        </span>
                    ))}

                    {days.map((day, index) => (
                        <ColumnBackground
                            key={day.staff.id}
                            column={index + 2}
                            shiftRows={
                                day.shift && !beforeGrid(day.shift.endsAt)
                                    ? rows(day.shift.startsAt, day.shift.endsAt)
                                    : null
                            }
                        />
                    ))}

                    {onPick &&
                        days.map((day, index) => (
                            <PickLayer
                                key={day.staff.id}
                                day={day}
                                column={index + 2}
                                gridStart={gridStart}
                                gridEnd={gridEnd}
                                nowMinute={nowMinute}
                                onPick={onPick}
                            />
                        ))}

                    <div
                        aria-hidden="true"
                        className="pointer-events-none border-b border-mute"
                        style={{
                            gridColumn: '2 / -1',
                            gridRow: '1 / -1',
                            backgroundImage: `repeating-linear-gradient(to bottom, var(--color-mute) 0 1px, transparent 1px ${ROW_REM * 6}rem), repeating-linear-gradient(to bottom, var(--color-line) 0 1px, transparent 1px ${ROW_REM}rem)`,
                        }}
                    />

                    {days.map((day, index) =>
                        day.rows.map((row) =>
                            row.kind === 'free' ||
                            (row.kind === 'appointment'
                                ? hiddenOnGrid(row.appointment.status, status)
                                : beforeGrid(row.endsAt)) ? null : (
                                <DayBlock
                                    key={`${day.staff.id}-${row.kind === 'appointment' ? row.appointment.id : row.startsAt}`}
                                    row={row}
                                    status={status}
                                    href={
                                        row.kind === 'appointment'
                                            ? openHref?.(row.appointment)
                                            : undefined
                                    }
                                    onOpen={onOpen}
                                    style={{
                                        gridColumn: index + 2,
                                        ...(row.kind === 'appointment'
                                            ? rows(
                                                  row.appointment.startsAt,
                                                  row.appointment.endsAt,
                                              )
                                            : rows(row.startsAt, row.endsAt)),
                                    }}
                                />
                            ),
                        ),
                    )}

                    {now &&
                        nowMinute !== null &&
                        nowMinute >= gridStart &&
                        nowMinute <= gridEnd && (
                            <div
                                className="pointer-events-none absolute right-0 z-[5] border-t-2 border-ink"
                                style={{
                                    left: TIME_COLUMN,
                                    top: top(nowMinute),
                                }}
                            >
                                <span className="absolute -top-2.5 right-full mr-1.5 rounded bg-ink px-1.5 py-0.5 font-mono text-xs leading-none font-extrabold text-white">
                                    <span className="sr-only">Most: </span>
                                    {formatTime(now)}
                                </span>
                            </div>
                        )}
                </div>
            </div>
        </div>
    );
}

/** A munkatárs oszlopa: sraffozott, ahol nincs műszak; fehér a műszak idején. */
function ColumnBackground({
    column,
    shiftRows,
}: {
    column: number;
    shiftRows: CSSProperties | null;
}) {
    return (
        <>
            <div
                aria-hidden="true"
                className="border-l border-line bg-paper bg-[repeating-linear-gradient(135deg,transparent_0_7px,var(--color-line)_7px_8px)]"
                style={{ gridColumn: column, gridRow: '1 / -1' }}
            />
            {shiftRows && (
                <div
                    aria-hidden="true"
                    className="border-l border-line bg-white"
                    style={{ gridColumn: column, ...shiftRows }}
                />
            )}
        </>
    );
}

function DayBlock({
    row,
    status,
    href,
    onOpen,
    style,
}: {
    row: Exclude<DayRow, { kind: 'free' }>;
    status: AppointmentStatus | 'all';
    href?: string;
    onOpen?: (appointment: Appointment) => void;
    style: CSSProperties;
}) {
    const base = 'z-10 mx-2 my-0.5 flex min-w-0 rounded-md px-3';

    if (row.kind === 'break') {
        return (
            <div
                style={style}
                className={cn(
                    base,
                    // A kattintás a foglalási rétegre esik, az mondja meg, miért nem foglalható.
                    'pointer-events-none items-center gap-3 bg-ground text-mute',
                )}
            >
                <span className="font-mono text-sm font-medium">
                    {formatTimeRange(row.startsAt, row.endsAt)}
                </span>
                <span className="text-[15px] font-semibold">Szünet</span>
            </div>
        );
    }

    if (row.kind === 'internal_window') {
        return (
            <div
                style={style}
                className={cn(
                    base,
                    'pointer-events-none flex-col gap-1 border-2 border-dashed border-mute bg-paper py-1.5',
                )}
            >
                <div className="flex items-center justify-between gap-2">
                    <span className="font-mono text-sm font-medium">
                        {formatTimeRange(row.startsAt, row.endsAt)}
                    </span>
                    <Pill tone="muted">Belső sáv</Pill>
                </div>
                <p className="text-[15px]">
                    <span className="font-semibold">{row.label}</span> · csak
                    személyzet · {row.free ? 'szabad' : 'foglalt'}
                </p>
            </div>
        );
    }

    const appointment = row.appointment;
    const badge = badgeFor(appointment);
    const dimmed = status !== 'all' && appointment.status !== status;
    // A blokk egésze kattintható (kifeszített link), a megnyitás a napi nézetben történik.
    const title = onOpen ? (
        <button
            type="button"
            onClick={() => onOpen(appointment)}
            aria-label={`${appointment.serviceName}, ${formatTimeRange(appointment.startsAt, appointment.endsAt)}: részletek`}
            className="text-left font-semibold after:absolute after:inset-0 after:rounded-md hover:underline focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-ink"
        >
            {appointment.serviceName}
        </button>
    ) : href ? (
        <Link
            href={href}
            aria-label={`${appointment.serviceName}, ${formatTimeRange(appointment.startsAt, appointment.endsAt)}: megnyitás a napi nézetben`}
            className="font-semibold after:absolute after:inset-0 hover:underline"
        >
            {appointment.serviceName}
        </Link>
    ) : (
        <span className="font-semibold">{appointment.serviceName}</span>
    );
    const who: ReactNode = (
        <>
            {appointment.details && (
                <> · {appointment.details.petName ?? ANONYMIZED}</>
            )}
            {appointment.ticket && (
                <>
                    {' · '}
                    <CallCode code={appointment.ticket.code} />
                </>
            )}
        </>
    );

    return (
        <article
            style={style}
            className={cn(
                base,
                'relative border-2',
                appointment.durationMin <= 10
                    ? 'items-center gap-3'
                    : 'flex-col gap-1 py-1.5',
                blockTone(badge),
                statusFill[badge],
                // Csak a tartalom halványul: az átlátszatlan háttér takarja a rácsot és az időjelző vonalat.
                dimmed && 'border-solid border-line *:opacity-40',
            )}
        >
            {appointment.durationMin <= 10 ? (
                <>
                    <span className="font-mono text-sm font-medium">
                        {formatTime(appointment.startsAt)}
                    </span>
                    <p className="min-w-0 flex-1 truncate text-[15px]">
                        {title}
                        {who}
                    </p>
                    <StatusBadge status={badge} className="min-h-0 py-0.5" />
                </>
            ) : (
                <>
                    <div className="flex items-center justify-between gap-2">
                        <span className="font-mono text-sm font-medium">
                            {formatTimeRange(
                                appointment.startsAt,
                                appointment.endsAt,
                            )}
                        </span>
                        <StatusBadge status={badge} />
                    </div>
                    <p className="truncate text-[15px]">
                        {title}
                        {who}
                    </p>
                </>
            )}
            {dimmed && <span className="sr-only"> (a szűrésen kívül)</span>}
        </article>
    );
}

/**
 * Egy oszlop foglalási rétege a vizitek alatt. Egér: kattintás vagy húzás (a kijelölt sáv látszik). Érintés és toll:
 * csak koppintás; a görgetés a böngészőé (pointercancel), ezért húzás érintéssel nincs.
 */
function PickLayer({
    day,
    column,
    gridStart,
    gridEnd,
    nowMinute,
    onPick,
}: {
    day: StaffDay;
    column: number;
    gridStart: number;
    gridEnd: number;
    nowMinute: number | null;
    onPick: GridPick;
}) {
    const [drag, setDrag] = useState<{
        anchor: number;
        current: number;
        mouse: boolean;
    } | null>(null);
    const minute = (event: PointerEvent<HTMLDivElement>) => {
        const rect = event.currentTarget.getBoundingClientRect();

        return minuteAt(
            event.clientY - rect.top,
            rect.height,
            gridStart,
            gridEnd,
        );
    };
    const isDrag = (anchor: number, current: number) =>
        Math.abs(current - anchor) >= PICK_STEP;
    const span =
        drag?.mouse && isDrag(drag.anchor, drag.current)
            ? normalizePick(drag.anchor, drag.current)
            : null;
    const percent = (value: number) =>
        `${((value - gridStart) / (gridEnd - gridStart)) * 100}%`;

    function finish(event: PointerEvent<HTMLDivElement>) {
        if (!drag) {
            return;
        }

        setDrag(null);
        const current = minute(event);
        const { start, end } =
            drag.mouse && isDrag(drag.anchor, current)
                ? normalizePick(drag.anchor, current)
                : {
                      start: Math.floor(drag.anchor / PICK_STEP) * PICK_STEP,
                      end: null,
                  };
        const result = checkPick(
            day.rows,
            start,
            end ?? start + PICK_STEP,
            nowMinute,
        );

        if ('error' in result) {
            toast.error(result.error);

            return;
        }

        onPick(day, result.zone, start, end);
    }

    return (
        <div
            aria-hidden="true"
            data-testid={`foglalas-${day.staff.id}`}
            className="relative cursor-pointer select-none"
            style={{ gridColumn: column, gridRow: '1 / -1' }}
            onPointerDown={(event) => {
                if (event.button !== 0) {
                    return;
                }

                const mouse = event.pointerType === 'mouse';

                if (mouse) {
                    // Szövegkijelölés helyett húzás; a mutató az oszlopon kívül is ide tartozik.
                    event.preventDefault();
                    event.currentTarget.setPointerCapture(event.pointerId);
                }

                const at = minute(event);
                setDrag({ anchor: at, current: at, mouse });
            }}
            onPointerMove={(event) => {
                if (drag?.mouse) {
                    setDrag({ ...drag, current: minute(event) });
                }
            }}
            onPointerUp={finish}
            onPointerCancel={() => setDrag(null)}
        >
            {span && (
                <div
                    className="absolute inset-x-2 flex items-start rounded-md border-2 border-teal bg-teal/10 px-2 py-1"
                    style={{
                        top: percent(span.start),
                        height: `calc(${percent(span.end)} - ${percent(span.start)})`,
                    }}
                >
                    <span className="font-mono text-sm font-medium text-ink">
                        {timeOfMinutes(span.start)}–{timeOfMinutes(span.end)}
                    </span>
                </div>
            )}
        </div>
    );
}
