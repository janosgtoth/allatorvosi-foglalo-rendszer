import { router, usePage } from '@inertiajs/react';
import { CalendarSearch, CalendarX2 } from 'lucide-react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import { AppDialog } from '@/components/foglalo/app-dialog';
import { DayGrid, isOver, isReleased } from '@/components/foglalo/day-grid';
import { panelId, tabId, Tabs } from '@/components/foglalo/tabs';
import { Button } from '@/components/ui/button';
import { useLiveReload } from '@/hooks/use-live-reload';
import StaffLayout from '@/layouts/staff-layout';
import { ANONYMIZED } from '@/lib/labels';
import {
    formatDate,
    formatDay,
    formatTimeRange,
    upperFirst,
} from '@/lib/format';
import type { Appointment, KioskSettings, StaffAction } from '@/types/foglalo';
import { appointmentCommands } from '@/lib/staff-commands';
import type { CommandContext } from '@/lib/staff-commands';
import { atMinute } from '@/pages/Admin/overview-grid';
import { BookingDialog } from './components/booking-dialog';
import { CommandList } from './components/command-buttons';
import { DateSwitcher } from '@/components/foglalo/date-switcher';
import { AppointmentDetails, DayRows } from './components/day-rows';
import {
    IssuingSwitch,
    saveIssuingOnServer,
} from './components/issuing-switch';
import { PendingNav } from '@/components/foglalo/pending-nav';
import { pending } from '@/routes/staff';
import { ConfirmDialog } from './components/confirm-dialog';
import {
    RescheduleDialog,
    fetchRescheduleOptions,
} from './components/reschedule-dialog';
import type { RescheduleOptionsLoader } from './components/reschedule-dialog';
import { WaitingQueue } from './components/waiting-queue';
import { reloadDay, trackActions } from './reload-day';
import { sendStaffAction } from './send-action';
import { selectedWaitingTicket } from './ticket-actions';
import type { NaptarDayProps, NaptarDialog as DialogState } from './types';

type Props = NaptarDayProps & {
    /** A műveletek küldése. Alapból a szerver végpontjai; az előnézet helyben utánozza. */
    onAction?: (action: StaffAction) => void | Promise<boolean>;
    /** Az átfoglalás szabad kezdései. Alapból GET /vizitek/{public_id}/atfoglalas; az előnézet a demóadatból adja. */
    loadRescheduleOptions?: RescheduleOptionsLoader;
    /** A kódkiadás kapcsolója. Alapból PUT /varoterem/kodkiadas; az előnézet helyben tartja. */
    onIssuingChange?: (settings: KioskSettings) => void;
};

const ACTIVE: Appointment['status'][] = ['pending', 'confirmed', 'completed'];

/** Csendes időszakban is ennyi időnként újraolvas: a `now` frissül (várakozási idő, „Nem jelent meg” a vég után). */
const CLOCK_MS = 60_000;

/** A „Lista | Naptár” váltó (08): az eszköz megjegyzi, így a dátumléptetés és az újratöltés is megtartja. */
type DayMode = 'list' | 'calendar';
const MODE_KEY = 'foglalo.napiNezet';
const modeListeners = new Set<() => void>();
const readMode = (): DayMode =>
    localStorage.getItem(MODE_KEY) === 'calendar' ? 'calendar' : 'list';

function subscribeMode(listener: () => void): () => void {
    modeListeners.add(listener);

    return () => {
        modeListeners.delete(listener);
    };
}

function saveMode(mode: DayMode): void {
    localStorage.setItem(MODE_KEY, mode);
    modeListeners.forEach((listener) => listener());
}

/** Munkatársi napi nézet: balra a nap sorai, jobbra a közös várólista. */
export default function NaptarDay({
    day,
    today,
    now,
    queue,
    pendingDays,
    bookingServices,
    bookingOptions,
    defaultServiceId = null,
    defaultDestination,
    rooms = [],
    issuing,
    connection,
    initialExpandedId = null,
    initialDialog = null,
    staffOptions = null,
    calendar = null,
    displayStatus = null,
    onAction = sendStaffAction,
    onIssuingChange = saveIssuingOnServer,
    loadRescheduleOptions = fetchRescheduleOptions,
}: Props) {
    const path = usePage().url.split('?')[0];
    // A kapcsolatállapot a kliensé; a szerver `connection` propja csak a kezdőérték.
    const { status: link, request } = useLiveReload(
        'waiting-room.queue',
        reloadDay,
        {
            enabled: !path.startsWith('/elonezet'),
            initial: connection,
        },
    );
    useEffect(trackActions, []);
    useEffect(() => {
        const timer = setInterval(request, CLOCK_MS);

        return () => clearInterval(timer);
    }, [request]);
    const [expandedId, setExpandedId] = useState(initialExpandedId);
    // A megőrzött állapotú válasz (pl. kézi foglalás) új vizitet nyithat meg: a szerver flash-azonosítója.
    const [shownExpandedId, setShownExpandedId] = useState(initialExpandedId);
    if (initialExpandedId !== shownExpandedId) {
        setShownExpandedId(initialExpandedId);

        if (initialExpandedId !== null) {
            setExpandedId(initialExpandedId);
        }
    }
    const [dialog, setDialog] = useState<DialogState | null>(initialDialog);
    const [destination, setDestination] = useState(defaultDestination ?? '');
    const [selectedId, setSelectedId] = useState<number | null>(null);
    // A lemondott, elutasított és lejárt vizit a listában is rejtve, mint a naptárban (felhasználói döntés, 2026-12-16).
    const [showReleased, setShowReleased] = useState(false);
    // A szerveren és a hidratáláskor lista: a mentett módot csak a böngésző ismeri.
    const mode = useSyncExternalStore(
        subscribeMode,
        readMode,
        (): DayMode => 'list',
    );
    const calendarMode = mode === 'calendar';
    // A munkatárs csak a saját napját kapja; az admin minden rendelő oszlopát.
    const ownColumn = {
        day,
        bookingServices,
        bookingOptions,
        defaultServiceId,
    };
    const columns = calendar ?? [ownColumn];

    const isToday = day.date === today;
    const title = isToday
        ? `Mai nap · ${formatDay(day.date)}`
        : upperFirst(formatDate(day.date));
    const offline = link === 'offline';
    const ctx: CommandContext = {
        onAction: (action) => {
            // Saját behívás után a következő alapértelmezett jegy jön, nem a „kijelölt jegy eltűnt” állapot.
            if (action.type === 'call') {
                setSelectedId(null);
            }

            return onAction(action);
        },
        openDialog: setDialog,
        destination,
    };

    const selected = selectedWaitingTicket(queue, selectedId);
    const isReleasedRow = (row: (typeof day.rows)[number]) =>
        row.kind === 'appointment' && isReleased(row.appointment.status);
    const releasedCount = day.rows.filter(isReleasedRow).length;
    // Ma a naptár csak a hátralévő és a folyamatban lévő vizitet mutatja (felhasználói visszajelzés, 2026-12-16); más nap és a lista mindet.
    const isOverRow = (row: (typeof day.rows)[number]) =>
        isToday &&
        row.kind === 'appointment' &&
        !isReleased(row.appointment.status) &&
        isOver(row.appointment, now);
    const gridDays = columns.map((column) => ({
        ...column.day,
        rows: column.day.rows.filter((row) => !isOverRow(row)),
    }));
    const overCount = columns.reduce(
        (count, column) => count + column.day.rows.filter(isOverRow).length,
        0,
    );
    const listRows = showReleased
        ? day.rows
        : day.rows.filter((row) => !isReleasedRow(row));
    const visits = day.rows.filter(
        (row) =>
            row.kind === 'appointment' &&
            ACTIVE.includes(row.appointment.status),
    ).length;
    const appointments = [day, ...columns.map((column) => column.day)].flatMap(
        (staffDay) =>
            staffDay.rows.flatMap((row) =>
                row.kind === 'appointment' ? [row.appointment] : [],
            ),
    );
    const bookingColumn =
        (dialog?.kind === 'book' &&
            columns.find((column) => column.day.staff.id === dialog.staffId)) ||
        ownColumn;
    const hasDay = calendarMode
        ? columns.some((column) => column.day.shift || column.day.rows.length)
        : day.shift || day.rows.length > 0;
    const dialogAppointment =
        dialog && 'appointmentId' in dialog
            ? appointments.find((a) => a.id === dialog.appointmentId)
            : undefined;
    const dialogTicket =
        dialog?.kind === 'void'
            ? queue.find((t) => t.id === dialog.ticketId)
            : undefined;
    const close = () => setDialog(null);
    const visitLine = (a: Appointment) =>
        `${a.details ? (a.details.petName ?? ANONYMIZED) : 'Foglalt'} · ${a.serviceName} · ${formatTimeRange(a.startsAt, a.endsAt)}`;

    return (
        <StaffLayout
            title={title}
            documentTitle={`${title} – napi nézet`}
            dateSwitcher={
                offline ? undefined : (
                    <DateSwitcher date={day.date} today={today} />
                )
            }
            chip={
                !offline && pendingDays.length > 0 ? (
                    <PendingNav
                        date={day.date}
                        pendingDays={pendingDays}
                        listHref={pending.url({
                            query: { munkatars: day.staff.id },
                        })}
                    />
                ) : undefined
            }
            connection={link}
            className="flex flex-col"
        >
            {offline ? (
                <div className="mx-auto flex max-w-xl flex-col gap-2 px-5 py-16">
                    <h2 className="text-xl font-extrabold">
                        A nap és a várólista most rejtve
                    </h2>
                    <p className="text-mute">
                        Elavult adatot nem mutatunk. A nézet magától visszatér,
                        amint a szerver újra válaszol.
                    </p>
                </div>
            ) : (
                <div className="grid flex-1 grid-rows-[auto_1fr] lg:grid-cols-[minmax(0,1fr)_300px] lg:grid-rows-1 xl:grid-cols-[minmax(0,1fr)_30rem]">
                    <section
                        aria-labelledby="nap-cim"
                        className="px-5 pt-3 pb-8"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 pb-2 text-sm text-mute">
                            <Tabs
                                id="nap-mod"
                                label="Megjelenítés"
                                value={mode}
                                onChange={saveMode}
                                items={[
                                    { value: 'list', label: 'Lista' },
                                    { value: 'calendar', label: 'Naptár' },
                                ]}
                            />
                            <h2
                                id="nap-cim"
                                className={
                                    staffOptions || calendarMode
                                        ? 'sr-only'
                                        : undefined
                                }
                            >
                                {calendarMode && calendar
                                    ? 'Minden rendelő munkatárs'
                                    : day.staff.displayName}
                            </h2>
                            {staffOptions && !calendarMode && (
                                <select
                                    aria-label="Kinek a naptára"
                                    value={day.staff.id}
                                    onChange={(event) =>
                                        router.get(path, {
                                            datum: day.date,
                                            munkatars: event.target.value,
                                        })
                                    }
                                    className="min-h-12 rounded-md border border-input bg-white px-3 text-base font-semibold text-ink"
                                >
                                    {staffOptions.map((option) => (
                                        <option
                                            key={option.id}
                                            value={option.id}
                                        >
                                            {option.displayName}
                                        </option>
                                    ))}
                                </select>
                            )}
                            {day.shift && !calendarMode && (
                                <p className="font-mono font-medium">
                                    {formatTimeRange(
                                        day.shift.startsAt,
                                        day.shift.endsAt,
                                    )}{' '}
                                    · {visits} vizit
                                </p>
                            )}
                            {calendarMode && overCount > 0 && (
                                <p className="text-[15px] text-mute">
                                    {overCount} lezajlott vizit rejtve, a
                                    listanézet mutatja.
                                </p>
                            )}
                            {!calendarMode && releasedCount > 0 && (
                                <label className="flex min-h-12 cursor-pointer items-center gap-2 text-[15px] font-semibold text-ink">
                                    <input
                                        type="checkbox"
                                        checked={showReleased}
                                        onChange={(event) =>
                                            setShowReleased(
                                                event.target.checked,
                                            )
                                        }
                                        className="size-5 shrink-0 cursor-pointer accent-ink"
                                    />
                                    Lemondottak mutatása ({releasedCount})
                                </label>
                            )}
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setDialog({ kind: 'book', range: null })
                                }
                            >
                                <CalendarSearch aria-hidden="true" />
                                Időpont keresése
                            </Button>
                        </div>
                        <div
                            role="tabpanel"
                            id={panelId('nap-mod', mode)}
                            aria-labelledby={tabId('nap-mod', mode)}
                        >
                            {hasDay && calendarMode ? (
                                <DayGrid
                                    days={gridDays}
                                    now={isToday ? now : null}
                                    fromNow={isToday}
                                    onOpen={(appointment) =>
                                        setDialog({
                                            kind: 'details',
                                            appointmentId: appointment.id,
                                        })
                                    }
                                    onPick={(pickDay, zone, start, end) =>
                                        setDialog({
                                            kind: 'book',
                                            staffId: pickDay.staff.id,
                                            range: {
                                                startsAt: zone.startsAt,
                                                endsAt: zone.endsAt,
                                                internalLabel:
                                                    zone.kind ===
                                                    'internal_window'
                                                        ? zone.label
                                                        : null,
                                                pick: {
                                                    startsAt: atMinute(
                                                        zone.startsAt,
                                                        start,
                                                    ),
                                                    endsAt:
                                                        end === null
                                                            ? null
                                                            : atMinute(
                                                                  zone.startsAt,
                                                                  end,
                                                              ),
                                                },
                                            },
                                        })
                                    }
                                />
                            ) : hasDay ? (
                                <DayRows
                                    rows={listRows}
                                    now={now}
                                    isToday={isToday}
                                    queue={queue}
                                    expandedId={expandedId}
                                    onToggle={(id) =>
                                        setExpandedId(
                                            expandedId === id ? null : id,
                                        )
                                    }
                                    onBook={(range) =>
                                        setDialog({ kind: 'book', range })
                                    }
                                    ctx={ctx}
                                />
                            ) : (
                                <div className="flex items-start gap-4 border-y border-line py-8">
                                    <CalendarX2
                                        aria-hidden="true"
                                        className="mt-0.5 size-7 shrink-0 text-mute"
                                    />
                                    <div className="flex flex-col gap-1">
                                        <h3 className="text-xl font-extrabold">
                                            Erre a napra nincs beosztása.
                                        </h3>
                                        <p className="text-pretty text-mute">
                                            Foglalás és szabad idő itt nincs.
                                            Másik napot a fenti dátumváltóval
                                            választhat.
                                        </p>
                                    </div>
                                </div>
                            )}
                        </div>
                    </section>
                    <WaitingQueue
                        queue={queue}
                        now={now}
                        displayStatus={displayStatus}
                        selected={selected}
                        onSelect={setSelectedId}
                        onDestinationChange={setDestination}
                        rooms={rooms}
                        ctx={ctx}
                    >
                        <IssuingSwitch
                            issuing={issuing}
                            onChange={onIssuingChange}
                        />
                    </WaitingQueue>
                </div>
            )}

            {dialog?.kind === 'book' && (
                <BookingDialog
                    day={bookingColumn.day}
                    range={dialog.range}
                    services={bookingColumn.bookingServices}
                    defaultServiceId={bookingColumn.defaultServiceId}
                    options={bookingColumn.bookingOptions}
                    now={isToday ? now : null}
                    columns={columns}
                    onSubmit={(booking) => {
                        const booked = onAction({ type: 'book', booking });
                        const date = booking.startsAt.slice(0, 10);

                        // A keresett időpont más napra vagy más orvoshoz eshet: siker után a napi nézet oda lép.
                        if (
                            booked &&
                            (date !== day.date ||
                                booking.staffId !== day.staff.id)
                        ) {
                            void booked.then(
                                (ok) =>
                                    ok &&
                                    router.get(path, {
                                        datum: date,
                                        ...(staffOptions
                                            ? { munkatars: booking.staffId }
                                            : {}),
                                    }),
                            );
                        }

                        return booked;
                    }}
                    onClose={close}
                />
            )}
            {dialog?.kind === 'details' && dialogAppointment && (
                <AppDialog
                    title="Vizit részletei"
                    description={visitLine(dialogAppointment)}
                    onClose={close}
                    className="sm:max-w-2xl"
                >
                    <AppointmentDetails
                        id={`reszletek-${dialogAppointment.id}`}
                        appointment={dialogAppointment}
                        className="mb-0 bg-transparent p-0 md:ml-0"
                        commands={
                            <CommandList
                                commands={appointmentCommands(
                                    dialogAppointment,
                                    queue.find(
                                        (ticket) =>
                                            ticket.code ===
                                            dialogAppointment.ticket?.code,
                                    ),
                                    { ...ctx, now, isToday },
                                )}
                                subject={
                                    dialogAppointment.details?.petName ??
                                    dialogAppointment.ticket?.code ??
                                    dialogAppointment.serviceName
                                }
                            />
                        }
                    />
                </AppDialog>
            )}
            {dialog?.kind === 'approve' && dialogAppointment && (
                <ConfirmDialog
                    title="Elfogadja a kérelmet?"
                    confirmLabel="Elfogadás"
                    onConfirm={() =>
                        onAction({
                            type: 'approve',
                            appointmentId: dialogAppointment.id,
                            publicId: dialogAppointment.publicId,
                        })
                    }
                    onClose={close}
                >
                    <p className="font-semibold">
                        {visitLine(dialogAppointment)}
                    </p>
                    <p>
                        A gazdi visszaigazoló e-mailt kap a behívókóddal és a
                        „Megérkeztem” linkkel.
                    </p>
                </ConfirmDialog>
            )}
            {dialog?.kind === 'reject' && dialogAppointment && (
                <ConfirmDialog
                    title="Elutasítja a kérelmet?"
                    confirmLabel="Elutasítás"
                    destructive
                    onConfirm={() =>
                        onAction({
                            type: 'reject',
                            appointmentId: dialogAppointment.id,
                            publicId: dialogAppointment.publicId,
                        })
                    }
                    onClose={close}
                >
                    <p className="font-semibold">
                        {visitLine(dialogAppointment)}
                    </p>
                    <p>
                        Az időpont felszabadul, a gazdi e-mailben értesítést
                        kap. Az elutasítás nem vonható vissza.
                    </p>
                </ConfirmDialog>
            )}
            {dialog?.kind === 'cancel' && dialogAppointment && (
                <ConfirmDialog
                    title="Lemondja a vizitet?"
                    confirmLabel="Lemondás"
                    destructive
                    onConfirm={() =>
                        onAction({
                            type: 'cancel',
                            appointmentId: dialogAppointment.id,
                            publicId: dialogAppointment.publicId,
                        })
                    }
                    onClose={close}
                >
                    <p className="font-semibold">
                        {visitLine(dialogAppointment)}
                    </p>
                    <p>
                        Az időpont felszabadul. Ha a gazdi megadta az
                        e-mail-címét, értesítést kap a lemondásról. A korábbi
                        „Megérkeztem” link érvényét veszti. A lemondás nem
                        vonható vissza.
                    </p>
                </ConfirmDialog>
            )}
            {dialog?.kind === 'reschedule' && dialogAppointment && (
                <RescheduleDialog
                    appointment={dialogAppointment}
                    summary={visitLine(dialogAppointment)}
                    today={today}
                    staffOptions={staffOptions}
                    loadOptions={loadRescheduleOptions}
                    onConfirm={(startsAt, staffId) =>
                        onAction({
                            type: 'reschedule',
                            appointmentId: dialogAppointment.id,
                            publicId: dialogAppointment.publicId,
                            startsAt,
                            staffId,
                        })
                    }
                    onClose={close}
                />
            )}
            {dialog?.kind === 'no_show' && dialogAppointment && (
                <ConfirmDialog
                    title="Nem jelent meg?"
                    confirmLabel="Nem jelent meg"
                    destructive
                    onConfirm={() =>
                        onAction({
                            type: 'no_show',
                            appointmentId: dialogAppointment.id,
                            publicId: dialogAppointment.publicId,
                        })
                    }
                    onClose={close}
                >
                    <p className="font-semibold">
                        {visitLine(dialogAppointment)}
                    </p>
                    <p>
                        A foglalás „Nem jelent meg” állapotú lesz, a behívókód
                        érvényét veszti.
                    </p>
                </ConfirmDialog>
            )}
            {dialog?.kind === 'void' && dialogTicket && (
                <ConfirmDialog
                    title={`${dialogTicket.code} érvénytelenítése`}
                    confirmLabel="Érvénytelenítés"
                    destructive
                    reason={{
                        label: 'Indoklás',
                        hint: 'Például: távozott, téves kódkérés. A naplóba kerül.',
                    }}
                    onConfirm={(reason) =>
                        onAction({
                            type: 'void',
                            ticketId: dialogTicket.id,
                            reason,
                        })
                    }
                    onClose={close}
                >
                    <p>A kód lekerül a várólistáról és a kijelzőről.</p>
                    {dialogTicket.source === 'appointment' && (
                        <p>
                            A kapcsolt foglalás megmarad, annak sorsáról külön
                            döntsön.
                        </p>
                    )}
                </ConfirmDialog>
            )}
        </StaffLayout>
    );
}
