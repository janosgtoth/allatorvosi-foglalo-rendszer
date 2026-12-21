import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { PhoneLink } from '@/components/foglalo/phone-link';
import { DayTime, Receipt } from '@/components/foglalo/receipt';
import type { ReceiptRow } from '@/components/foglalo/receipt';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import PublicLayout from '@/layouts/public-layout';
import { formatDuration } from '@/lib/format';
import { ANONYMIZED } from '@/lib/labels';
import type {
    ArrivalAppointment,
    ClinicInfo,
    StaffMember,
} from '@/types/foglalo';
import { FormAlert } from './components/qr-form';
import { QrTitle } from './components/qr-layout';

type CancelAppointment = Omit<ArrivalAppointment, 'ticket'>;

/** Az e-mailes lemondási link állapota (CancellationController). A megnyitás semmit nem rögzít. */
export type CancelState =
    /** Lemondható a kezdésig; pending: függő kérelem, ezt „visszavonja”. */
    | { kind: 'ready'; pending: boolean; appointment: CancelAppointment }
    /** Lemondva (ezzel a linkkel vagy a rendelő által); az ismételt küldés is ezt adja. */
    | { kind: 'cancelled'; appointment: CancelAppointment }
    | { kind: 'started'; appointment: CancelAppointment }
    | { kind: 'arrived' }
    /** A kérelemről a kezdésig nem született döntés. */
    | { kind: 'expired' }
    /** Hibás, átfoglalás előtti vagy lezárt (elutasított, teljesült) foglalás linkje. */
    | { kind: 'invalid' };

export type CancelProps = {
    state: CancelState;
    staff: Pick<StaffMember, 'displayName'> | null;
    clinic: ClinicInfo;
    /** POST /lemondas/{public_id} (ugyanaz az aláírt URL). */
    submitUrl: string;
    /** A sikeres POST utáni első megjelenés. */
    justCancelled?: boolean;
};

function rows(
    appointment: CancelAppointment,
    staff: CancelProps['staff'],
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
        ...(staff ? [{ label: 'Orvos', value: staff.displayName }] : []),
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

const NOT_CANCELLABLE: Record<
    'started' | 'arrived' | 'expired' | 'invalid',
    { title: string; text: string }
> = {
    started: {
        title: 'Ez az időpont már nem mondható le',
        text: 'A vizit már elkezdődött. Ha mégsem tud jönni, kérjük, hívja a rendelőt.',
    },
    arrived: {
        title: 'Ez az időpont már nem mondható le',
        text: 'Érkezését már jelezte. Ha mégsem marad, kérjük, szóljon a személyzetnek.',
    },
    expired: {
        title: 'A kérelem lejárt',
        text: 'A kérelemről a vizit kezdéséig nem született döntés, így nem kell visszavonnia.',
    },
    invalid: {
        title: 'Ez a link már nem érvényes',
        text: 'A foglalást átfoglalták vagy lezárták. Az új időpont lemondási linkjét a legutóbbi levelünkben találja, vagy hívja a rendelőt.',
    },
};

/** Az e-mailes lemondás és kérelem-visszavonás: megerősítés, kész, és a nem lemondható esetek. */
export default function Cancel({
    state,
    staff,
    clinic,
    submitUrl,
    justCancelled = false,
}: CancelProps) {
    const form = useForm({});
    const [offline, setOffline] = useState(false);

    if (state.kind === 'cancelled') {
        return (
            <PublicLayout title="Lemondva">
                <div role="status">
                    <QrTitle>
                        {justCancelled
                            ? 'Köszönjük, lemondta az időpontot'
                            : 'Ez az időpont le van mondva'}
                    </QrTitle>
                </div>
                <p className="mt-3 text-lg text-pretty">
                    Az időpont felszabadult. A lemondásról levelet küldünk.
                </p>
                <Receipt
                    className="mt-6"
                    rows={rows(state.appointment, staff)}
                />
            </PublicLayout>
        );
    }

    if (state.kind !== 'ready') {
        const { title, text } = NOT_CANCELLABLE[state.kind];

        return (
            <PublicLayout title="Lemondás">
                <QrTitle>{title}</QrTitle>
                <p className="mt-3 text-lg text-pretty">{text}</p>
                {state.kind === 'started' && (
                    <Receipt
                        className="mt-6"
                        rows={rows(state.appointment, staff)}
                    />
                )}
                {clinic.phone && (
                    <PhoneLink phone={clinic.phone} className="mt-6" />
                )}
            </PublicLayout>
        );
    }

    const action = state.pending ? 'Visszavonom' : 'Lemondom';

    return (
        <PublicLayout
            title={state.pending ? 'Kérelem visszavonása' : 'Időpont lemondása'}
        >
            <QrTitle>
                {state.pending
                    ? 'Visszavonja a kérelmét?'
                    : 'Lemondja az időpontot?'}
            </QrTitle>
            <p className="mt-3 text-lg text-pretty">
                A gomb megnyomása után az időpont felszabadul, és ezt nem lehet
                visszacsinálni. Új időpontot a foglalóban választhat.
            </p>
            <Receipt className="mt-6" rows={rows(state.appointment, staff)} />
            {offline && (
                <div className="mt-6">
                    <FormAlert tone="offline" title="Nincs kapcsolat.">
                        <p className="text-pretty">
                            A lemondás nem ment el. Ellenőrizze az
                            internetkapcsolatot, majd nyomja meg újra a gombot.
                        </p>
                    </FormAlert>
                </div>
            )}
            <Button
                type="button"
                size="xl"
                variant="destructive"
                className="mt-6 w-full disabled:cursor-wait disabled:opacity-100"
                disabled={form.processing}
                aria-busy={form.processing || undefined}
                onClick={() => {
                    if (form.processing) {
                        return;
                    }

                    setOffline(false);
                    // Az újraküldés biztonságos: a már lemondott vizitre a szerver ugyanazt az oldalt adja.
                    form.post(submitUrl, {
                        onNetworkError: () => {
                            setOffline(true);

                            return false;
                        },
                    });
                }}
            >
                {form.processing && <Spinner decorative className="size-7" />}
                {action}
            </Button>
            <p className="mt-4 text-pretty text-mute">
                Az oldal megnyitása még nem mond le semmit.
            </p>
        </PublicLayout>
    );
}
