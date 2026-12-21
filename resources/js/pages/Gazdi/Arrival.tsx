import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import PublicLayout from '@/layouts/public-layout';
import { ANONYMIZED } from '@/lib/labels';
import {
    formatDay,
    formatDuration,
    formatTime,
    upperFirst,
} from '@/lib/format';
import type {
    ArrivalAppointment,
    ArrivalState,
    ClinicInfo,
    StaffMember,
    WaitStatus,
} from '@/types/foglalo';
import { PhoneLink } from '@/components/foglalo/phone-link';
import { DayTime, Receipt } from '@/components/foglalo/receipt';
import type { ReceiptRow } from '@/components/foglalo/receipt';
import { FormAlert } from './components/qr-form';
import { QrTitle } from './components/qr-layout';
import { QrTicket } from './components/qr-ticket';
import { WaitEstimate } from './components/wait-estimate';

export type ArrivalProps = {
    /** A GET semmit nem rögzít; az érkezést csak a „Megérkeztem” POST jelzi. */
    state: ArrivalState;
    /** A foglalás munkatársa; lejárt vagy érvénytelen linknél null. */
    staff: Pick<StaffMember, 'displayName'> | null;
    clinic: ClinicInfo;
    /** POST /erkezes/{public_id} (ugyanaz az aláírt URL). */
    submitUrl: string;
    /** A sikeres POST utáni első megjelenés (különben „már jelezte”). */
    justArrived?: boolean;
    /** GET /erkezes/allapot: a megérkezett jegy várakozási becslése (05/13). Az előnézet nem adja. */
    statusUrl?: string;
    /** Előnézet: rögzített becslés lekérdezés nélkül. */
    waitStatus?: WaitStatus;
};

function appointmentRows(
    appointment: ArrivalAppointment,
    staff: ArrivalProps['staff'],
): ReceiptRow[] {
    return [
        {
            label: 'Időpont',
            value: (
                <DayTime
                    startsAt={appointment.startsAt}
                    endsAt={appointment.endsAt}
                />
            ),
        },
        {
            label: 'Vizit',
            value: `${appointment.serviceName} · ${formatDuration(appointment.durationMin)}`,
        },
        ...(staff ? [{ label: 'Munkatárs', value: staff.displayName }] : []),
        ...(appointment.details
            ? [
                  {
                      label: 'Kisállat',
                      value: appointment.details.petName ?? ANONYMIZED,
                  },
              ]
            : []),
    ];
}

/** Az e-mailes „Megérkeztem” oldal: megerősítés, sikeres jelzés, korai, lejárt és érvénytelen link. */
export default function Arrival({
    state,
    staff,
    clinic,
    submitUrl,
    justArrived = false,
    statusUrl,
    waitStatus,
}: ArrivalProps) {
    const form = useForm({});
    // offline: hálózati hiba, újrapróbálható · failed: a szerver hibával válaszolt.
    const [failure, setFailure] = useState<'offline' | 'failed' | null>(null);

    if (state.kind === 'expired') {
        return (
            <PublicLayout title="Lejárt link">
                <QrTitle>Az érkezést már nem lehet jelezni</QrTitle>
                <p className="mt-3 text-lg text-pretty">
                    A vizit tervezett vége elmúlt. Ha mégis a rendelőben van,
                    kérjük, hívja a rendelőt.
                </p>
                <PhoneLink phone={clinic.phone} className="mt-6" />
            </PublicLayout>
        );
    }

    if (state.kind === 'invalid') {
        return (
            <PublicLayout title="Érvénytelen link">
                <QrTitle>Ez a link már nem érvényes</QrTitle>
                <p className="mt-3 text-lg text-pretty">
                    A foglalást lemondták vagy átfoglalták. Kérjük, hívja a
                    rendelőt.
                </p>
                <PhoneLink phone={clinic.phone} className="mt-6" />
            </PublicLayout>
        );
    }

    const { appointment } = state;

    if (state.kind === 'arrived') {
        return (
            <PublicLayout title="Megérkezett">
                <div role="status">
                    <QrTitle>
                        {justArrived
                            ? 'Köszönjük, jelezte érkezését!'
                            : 'Érkezését már jelezte'}
                    </QrTitle>
                </div>
                {appointment.ticket && (
                    <QrTicket
                        code={appointment.ticket.code}
                        timeLabel="Érkezett"
                        time={state.arrivedAt}
                    />
                )}
                <WaitEstimate statusUrl={statusUrl} initial={waitStatus} />
                <Receipt
                    className="mt-6"
                    rows={appointmentRows(appointment, staff)}
                />
            </PublicLayout>
        );
    }

    if (state.kind === 'too_early') {
        return (
            <PublicLayout title="Érkezés jelzése">
                <QrTitle>Még korai jelezni az érkezést</QrTitle>
                <p className="mt-3 text-lg text-pretty">
                    Érkezését ettől az időponttól jelezheti ezen az oldalon:
                </p>
                <p className="mt-2 text-xl font-semibold">
                    {upperFirst(formatDay(state.opensAt))}
                    <span className="ml-2.5 font-mono text-2xl font-extrabold">
                        {formatTime(state.opensAt)}
                    </span>
                </p>
                <Receipt
                    className="mt-6"
                    rows={appointmentRows(appointment, staff)}
                />
            </PublicLayout>
        );
    }

    return (
        <PublicLayout title="Érkezés jelzése">
            <QrTitle>Megérkezett a rendelőbe?</QrTitle>
            <p className="mt-3 text-lg text-pretty">
                Ha már itt van, jelezze a gombbal. Utána a váróteremben, a
                kijelzőn hívjuk be a kódjával.
            </p>
            <Receipt
                className="mt-6"
                rows={appointmentRows(appointment, staff)}
            />
            {failure === 'offline' && (
                <div className="mt-6">
                    <FormAlert tone="offline" title="Nincs kapcsolat.">
                        <p className="text-pretty">
                            Az érkezés jelzése nem ment el. Ellenőrizze az
                            internetkapcsolatot, majd nyomja meg újra a gombot.
                        </p>
                    </FormAlert>
                </div>
            )}
            {failure === 'failed' && (
                <div className="mt-6">
                    <FormAlert title="Az érkezés jelzése nem sikerült.">
                        <p className="text-pretty">Kérjük, hívja a rendelőt.</p>
                        <PhoneLink phone={clinic.phone} className="mt-2" />
                    </FormAlert>
                </div>
            )}
            <Button
                type="button"
                size="xl"
                className="mt-6 w-full disabled:cursor-wait disabled:opacity-100"
                disabled={form.processing}
                aria-busy={form.processing || undefined}
                onClick={() => {
                    if (form.processing) {
                        return;
                    }

                    setFailure(null);
                    // Az újraküldés biztonságos: a már megérkezett jegyet a RecordArrival nem rögzíti újra.
                    form.post(submitUrl, {
                        onNetworkError: () => {
                            setFailure('offline');

                            return false;
                        },
                        // Pl. 419, 429 vagy 5xx: az alapértelmezett hibaablak helyett a telefonszám.
                        onHttpException: () => {
                            setFailure('failed');

                            return false;
                        },
                    });
                }}
            >
                {form.processing && <Spinner decorative className="size-7" />}
                Megérkeztem
            </Button>
            <p className="mt-4 text-pretty text-mute">
                Az oldal megnyitása még nem jelzi az érkezést.
            </p>
        </PublicLayout>
    );
}
