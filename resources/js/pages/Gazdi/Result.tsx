import { Link } from '@inertiajs/react';
import { StatusBadge } from '@/components/foglalo/status-badge';
import { TicketStub } from '@/components/foglalo/ticket-stub';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';
import { formatDuration, formatOnWeekday } from '@/lib/format';
import { ANONYMIZED } from '@/lib/labels';
import type { Appointment, ClinicInfo, StaffMember } from '@/types/foglalo';
import { PhoneLink } from '@/components/foglalo/phone-link';
import { DayTime, Receipt } from '@/components/foglalo/receipt';

export type ResultProps = {
    /** pending: kézi kérelem átvéve (nincs kód) · confirmed: visszaigazolt foglalás kóddal. */
    appointment: Appointment;
    staff: StaffMember;
    clinic: ClinicInfo;
    homeHref: string;
};

/** A foglalás eredménye: kérelem átvéve, vagy visszaigazolva a behívókóddal. */
export default function Result({
    appointment,
    staff,
    clinic,
    homeHref,
}: ResultProps) {
    const confirmed =
        appointment.status === 'confirmed' && appointment.ticket !== null;
    const pending = appointment.status === 'pending';
    const email = appointment.details?.email;

    const rows = [
        // Visszaigazolásnál az időpont a jegycsonkon áll, a blokkban nem ismételjük.
        ...(confirmed
            ? []
            : [
                  {
                      label: 'Időpont',
                      value: (
                          <DayTime
                              startsAt={appointment.startsAt}
                              endsAt={appointment.endsAt}
                          />
                      ),
                  },
              ]),
        {
            label: 'Vizit',
            value: `${appointment.serviceName} · ${formatDuration(appointment.durationMin)}`,
        },
        { label: 'Munkatárs', value: staff.displayName },
        ...(appointment.details
            ? [
                  {
                      label: 'Kisállat',
                      value: appointment.details.petName ?? ANONYMIZED,
                  },
              ]
            : []),
        {
            label: 'Állapot',
            value: <StatusBadge status={appointment.status} />,
        },
    ];

    return (
        <PublicLayout
            title={
                confirmed
                    ? 'Visszaigazolt foglalás'
                    : pending
                      ? 'Kérelem átvéve'
                      : 'A foglalás állapota'
            }
        >
            {confirmed && appointment.ticket ? (
                <>
                    <h1 className="text-[1.75rem] leading-tight font-extrabold text-balance">
                        Várjuk {formatOnWeekday(appointment.startsAt)}!
                    </h1>
                    <p className="mt-2 text-lg text-pretty">
                        Foglalását visszaigazoltuk. A váróteremben ezzel a
                        kóddal hívjuk be.
                    </p>
                    <TicketStub
                        code={appointment.ticket.code}
                        size="lg"
                        label="Behívókód"
                        className="mt-6 w-full motion-safe:animate-tear-in"
                    >
                        <DayTime
                            startsAt={appointment.startsAt}
                            endsAt={appointment.endsAt}
                        />
                    </TicketStub>
                </>
            ) : pending ? (
                <>
                    <h1 className="text-[1.75rem] leading-tight font-extrabold text-balance">
                        Kérelmét megkaptuk
                    </h1>
                    <p className="mt-2 text-lg text-pretty">
                        Az időpont még jóváhagyásra vár.
                    </p>
                </>
            ) : (
                // Pl. közben elutasított vagy lemondott foglalás: az állapotot a blokk mutatja.
                <h1 className="text-[1.75rem] leading-tight font-extrabold text-balance">
                    A foglalás állapota
                </h1>
            )}

            <Receipt
                className="mt-6"
                rows={[
                    ...rows,
                    {
                        label: 'Rendelő',
                        value: (
                            <>
                                {clinic.name}
                                <br />
                                {clinic.address}
                            </>
                        ),
                    },
                ]}
            />

            <div className="mt-6 flex flex-col gap-3 text-pretty">
                {confirmed ? (
                    <p>
                        Érkezéskor nyissa meg a visszaigazoló levélben kapott
                        linket, és nyomja meg a „Megérkeztem” gombot. Az ajtón
                        lévő QR-kóddal is jelezheti érkezését.
                        {email && (
                            <>
                                {' '}
                                A levelet ide küldtük:{' '}
                                <span className="font-semibold break-words">
                                    {email}
                                </span>
                                .
                            </>
                        )}
                    </p>
                ) : (
                    pending && (
                        <p>
                            Átvételi értesítőt küldtünk
                            {email && (
                                <>
                                    {' '}
                                    ide:{' '}
                                    <span className="font-semibold break-words">
                                        {email}
                                    </span>
                                </>
                            )}
                            . Ha a rendelő jóváhagyja a kérelmet, újabb levélben
                            kapja meg a behívókódot és az érkezéshez szükséges
                            linket.
                        </p>
                    )
                )}
                <p>Módosítás vagy lemondás telefonon:</p>
                <PhoneLink phone={clinic.phone} />
            </div>

            <Button asChild variant="ghost" className="mt-6 -ml-5 px-5">
                <Link href={homeHref}>Vissza a kezdőoldalra</Link>
            </Button>
        </PublicLayout>
    );
}
