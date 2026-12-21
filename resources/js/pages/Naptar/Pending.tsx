import { Link } from '@inertiajs/react';
import { useState } from 'react';
import StaffLayout, { BarChip } from '@/layouts/staff-layout';
import { formatDay, formatTimeRange, upperFirst } from '@/lib/format';
import { ANONYMIZED } from '@/lib/labels';
import type { Command } from '@/lib/staff-commands';
import { formatAgo, localDate } from '@/pages/Admin/lib';
import { day as dayRoute } from '@/routes/staff';
import type { Appointment, IsoDateTime } from '@/types/foglalo';
import { CommandList } from './components/command-buttons';
import { ConfirmDialog } from './components/confirm-dialog';
import { AppointmentDetails } from './components/day-rows';
import { sendStaffAction } from './send-action';

type PendingAppointment = Appointment & {
    staffName: string;
    /** A kérelem beérkezése. */
    requestedAt: IsoDateTime;
};

type Props = {
    appointments: PendingAppointment[];
    /** null: az admin minden orvos kérelmét látja. */
    staff: { id: number; displayName: string } | null;
    now: IsoDateTime;
};

const visitLine = (appointment: PendingAppointment) =>
    `${appointment.details?.petName ?? ANONYMIZED} · ${appointment.serviceName} · ${formatTimeRange(appointment.startsAt, appointment.endsAt)}`;

/**
 * A jóváhagyásra váró kérelmek külön listája a mai naptól, napokra bontva (a sáv „jóváhagyásra vár” chipjéről).
 * Elfogadni és elutasítani helyben lehet; a szerver ide irányít vissza, így a döntött kérelem eltűnik.
 */
export default function NaptarPending({ appointments, staff, now }: Props) {
    const [dialog, setDialog] = useState<{
        kind: 'approve' | 'reject';
        appointment: PendingAppointment;
    } | null>(null);
    const days = Map.groupBy(appointments, (appointment) =>
        localDate(appointment.startsAt),
    );
    const close = () => setDialog(null);
    const decide = (kind: 'approve' | 'reject') => () => {
        if (dialog) {
            // A döntés nem ad ígéretet (csak a kézi foglalás); a választ a szerver toastja hozza.
            void sendStaffAction({
                type: kind,
                appointmentId: dialog.appointment.id,
                publicId: dialog.appointment.publicId,
            });
        }
    };

    return (
        <StaffLayout
            title="Jóváhagyásra vár"
            chip={
                <BarChip
                    href={dayRoute.url(
                        staff ? { query: { munkatars: staff.id } } : undefined,
                    )}
                >
                    Vissza a napi nézethez
                </BarChip>
            }
            className="flex flex-col gap-6 px-5 pt-4 pb-8"
        >
            <p className="text-mute">
                {staff?.displayName ?? 'Minden orvos'} · a mai naptól
            </p>

            {appointments.length === 0 ? (
                <div className="rounded-lg border border-dashed border-mute px-4 py-5">
                    <p className="font-semibold">
                        Nincs jóváhagyásra váró kérelem.
                    </p>
                    <p className="mt-1 text-[15px] text-mute">
                        Az új online kérelmek itt és a napi nézetben jelennek
                        meg.
                    </p>
                </div>
            ) : (
                [...days].map(([date, items]) => (
                    <section
                        key={date}
                        aria-labelledby={`nap-${date}`}
                        className="flex flex-col"
                    >
                        <h2
                            id={`nap-${date}`}
                            className="pb-2 text-lg font-extrabold"
                        >
                            {upperFirst(formatDay(date))}
                            <span className="font-normal text-mute">
                                {' '}
                                · {items.length} kérelem
                            </span>
                        </h2>
                        <ul>
                            {items.map((appointment) => {
                                const commands: Command[] = [
                                    {
                                        key: 'approve',
                                        label: 'Elfogadás',
                                        tone: 'primary',
                                        run: () =>
                                            setDialog({
                                                kind: 'approve',
                                                appointment,
                                            }),
                                    },
                                    {
                                        key: 'reject',
                                        label: 'Elutasítás',
                                        tone: 'destructive',
                                        run: () =>
                                            setDialog({
                                                kind: 'reject',
                                                appointment,
                                            }),
                                    },
                                ];

                                return (
                                    <li
                                        key={appointment.id}
                                        className="flex flex-col gap-2 border-t border-line py-3"
                                    >
                                        <p className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                            <span className="font-mono font-medium">
                                                {formatTimeRange(
                                                    appointment.startsAt,
                                                    appointment.endsAt,
                                                )}
                                            </span>
                                            <span className="font-semibold">
                                                {appointment.details?.petName ??
                                                    ANONYMIZED}
                                            </span>
                                            <span>
                                                {appointment.serviceName}
                                            </span>
                                            {!staff && (
                                                <span className="text-mute">
                                                    {appointment.staffName}
                                                </span>
                                            )}
                                            <span className="text-sm text-mute">
                                                kérelem{' '}
                                                {formatAgo(
                                                    appointment.requestedAt,
                                                    now,
                                                )}
                                            </span>
                                        </p>
                                        <AppointmentDetails
                                            id={`kerelem-${appointment.id}`}
                                            appointment={appointment}
                                            scrollOnMount={false}
                                            className="mb-0 md:ml-0"
                                            commands={
                                                <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                                                    <CommandList
                                                        commands={commands}
                                                        subject={visitLine(
                                                            appointment,
                                                        )}
                                                    />
                                                    <Link
                                                        href={dayRoute.url({
                                                            query: {
                                                                datum: date,
                                                                munkatars:
                                                                    appointment.staffId,
                                                            },
                                                        })}
                                                        className="text-[15px] font-semibold text-teal-ink underline underline-offset-4"
                                                    >
                                                        Megnyitás a napi
                                                        nézetben
                                                    </Link>
                                                </div>
                                            }
                                        />
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                ))
            )}

            {dialog?.kind === 'approve' && (
                <ConfirmDialog
                    title="Elfogadja a kérelmet?"
                    confirmLabel="Elfogadás"
                    onConfirm={decide('approve')}
                    onClose={close}
                >
                    <p className="font-semibold">
                        {visitLine(dialog.appointment)}
                    </p>
                    <p>
                        A gazdi visszaigazoló e-mailt kap a behívókóddal és a
                        „Megérkeztem” linkkel.
                    </p>
                </ConfirmDialog>
            )}
            {dialog?.kind === 'reject' && (
                <ConfirmDialog
                    title="Elutasítja a kérelmet?"
                    confirmLabel="Elutasítás"
                    destructive
                    onConfirm={decide('reject')}
                    onClose={close}
                >
                    <p className="font-semibold">
                        {visitLine(dialog.appointment)}
                    </p>
                    <p>
                        Az időpont felszabadul, a gazdi e-mailben értesítést
                        kap. Az elutasítás nem vonható vissza.
                    </p>
                </ConfirmDialog>
            )}
        </StaffLayout>
    );
}
