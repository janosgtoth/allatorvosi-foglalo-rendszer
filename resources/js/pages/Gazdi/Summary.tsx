import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import PublicLayout from '@/layouts/public-layout';
import { formatDuration } from '@/lib/format';
import { SPECIES_LABELS } from '@/lib/labels';
import type { BookingDetails } from '@/types/foglalo';
import { BookingHead } from './components/booking-head';
import { FormAlert } from './components/qr-form';
import { DayTime, Receipt } from '@/components/foglalo/receipt';
import type { VisitChoice } from './types';

export type SummaryProps = {
    visit: VisitChoice;
    details: BookingDetails;
    /** POST /foglalasok: a választás még nem foglal, csak a sikeres beküldés. */
    submitUrl: string;
    /** Ismételt megnyomásnál vagy újratöltésnél ugyanaz a kulcs: nem lesz második foglalás. */
    submissionKey: string;
    editSlotHref: string;
    editDetailsHref: string;
    backHref: string;
};

export type SummaryViewProps = Omit<
    SummaryProps,
    'submitUrl' | 'submissionKey'
> & {
    sending: boolean;
    /** Az előző küldés hálózati hiba miatt nem ért célba. */
    offline?: boolean;
    onSubmit: () => void;
};

/** Az összesítő megjelenése; a küldési állapotot a hívó adja (oldal vagy előnézet). */
export function SummaryView({
    visit,
    details,
    editSlotHref,
    editDetailsHref,
    backHref,
    sending,
    offline = false,
    onSubmit,
}: SummaryViewProps) {
    const manual = visit.approvalMode === 'manual';
    const pet = details.returning
        ? details.petName
        : `${details.petName} (${details.species ? `${SPECIES_LABELS[details.species]}, ` : ''}új páciens)`;

    return (
        <PublicLayout title="Összesítés" back={{ href: backHref }}>
            <BookingHead step="summary" title="Ellenőrizze az adatokat" />

            <div className="mt-7 flex flex-col gap-4">
                <Receipt
                    rows={[
                        {
                            label: 'Vizit',
                            value: `${visit.serviceName} · ${formatDuration(visit.durationMin)}`,
                        },
                        {
                            label: 'Időpont',
                            value: (
                                <DayTime
                                    startsAt={visit.startsAt}
                                    endsAt={visit.endsAt}
                                />
                            ),
                        },
                        { label: 'Munkatárs', value: visit.staffName },
                    ]}
                    footer={
                        <Button asChild variant="link" size="sm">
                            <Link href={editSlotHref}>Időpont módosítása</Link>
                        </Button>
                    }
                />

                <Receipt
                    rows={[
                        { label: 'Gazdi', value: details.ownerName },
                        { label: 'Kisállat', value: pet },
                        {
                            label: 'E-mail',
                            value: (
                                <span className="break-words">
                                    {details.email}
                                </span>
                            ),
                        },
                        ...(details.note
                            ? [{ label: 'Panasz', value: details.note }]
                            : []),
                    ]}
                    footer={
                        <Button asChild variant="link" size="sm">
                            <Link href={editDetailsHref}>
                                Adatok módosítása
                            </Link>
                        </Button>
                    }
                />
            </div>

            <p className="mt-6 text-lg text-pretty">
                {manual
                    ? 'Ezt a vizitet a rendelő hagyja jóvá. A behívókódot a jóváhagyás után '
                    : 'Foglalás után azonnal '}
                <span className="whitespace-nowrap">e-mailben</span>
                {manual
                    ? ' küldjük.'
                    : ' visszaigazoljuk, a behívókóddal együtt.'}
            </p>

            {offline && (
                <div className="mt-5">
                    <FormAlert tone="offline" title="Nincs kapcsolat.">
                        <p className="text-pretty">
                            A foglalás nem ment el. Ellenőrizze az
                            internetkapcsolatot, majd nyomja meg újra a gombot.
                        </p>
                    </FormAlert>
                </div>
            )}

            <Button
                type="button"
                size="lg"
                // Küldés közben letiltva, de olvasható marad (nem halványul el).
                className="mt-5 w-full disabled:cursor-wait disabled:opacity-100"
                disabled={sending}
                aria-busy={sending || undefined}
                onClick={onSubmit}
            >
                {sending ? (
                    <>
                        <Spinner decorative className="size-5" />
                        Küldés folyamatban…
                    </>
                ) : manual ? (
                    'Kérelem elküldése'
                ) : (
                    'Időpont foglalása'
                )}
            </Button>
        </PublicLayout>
    );
}

/** Összesítés és beküldés. A gomb a küldés alatt letiltva: dupla koppintás sem küld kétszer. */
export default function Summary({
    submitUrl,
    submissionKey,
    ...props
}: SummaryProps) {
    const form = useForm({ submissionKey });
    const [offline, setOffline] = useState(false);

    return (
        <SummaryView
            {...props}
            sending={form.processing}
            offline={offline}
            onSubmit={() => {
                if (form.processing) {
                    return;
                }

                setOffline(false);
                // Az újraküldés biztonságos: ugyanazzal a submissionKey-jel nem lesz második foglalás.
                form.post(submitUrl, {
                    onNetworkError: () => {
                        setOffline(true);

                        return false;
                    },
                });
            }}
        />
    );
}
