import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, TriangleAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';
import {
    formatDay,
    formatDuration,
    formatTimeRange,
    upperFirst,
} from '@/lib/format';
import type { BookingDetails, IsoDate, StaffMember } from '@/types/foglalo';
import { BookingHead } from './components/booking-head';
import type { LinkedSlot, NextAvailable, SelectionLine } from './types';

export type ChooseSlotProps = {
    picks: SelectionLine[];
    date: IsoDate;
    /** A nap szabad kezdései (10 perces rács), kezdés szerint rendezve. */
    slots: LinkedSlot[];
    staff: StaffMember[];
    /** Üres napnál a következő szabad nap a 30 napos horizonton belül. */
    nextAvailable: NextAvailable;
    /** null: a horizont széle (ma előtt vagy 30 napon túl). */
    prevDayHref: string | null;
    nextDayHref: string | null;
    /** Beküldéskor ütközés történt (a 03 magyar üzenete), a lista már friss; null: nincs ütközés. */
    conflict?: string | null;
    /** Ütközésnél a megőrzött adatlap (nem kell újra kitölteni). */
    retainedDetails?: BookingDetails | null;
    backHref: string;
};

function DayButton({
    href,
    direction,
}: {
    href: string | null;
    direction: 'prev' | 'next';
}) {
    const Icon = direction === 'prev' ? ChevronLeft : ChevronRight;
    const label = direction === 'prev' ? 'Előző nap' : 'Következő nap';

    if (!href) {
        // A horizont szélén nincs hova lapozni: üres hely, hogy a dátum középen maradjon.
        return <span aria-hidden="true" className="size-12 shrink-0" />;
    }

    return (
        <Button asChild variant="outline" size="icon" className="shrink-0">
            <Link href={href} preserveScroll>
                <Icon aria-hidden="true" className="size-6" strokeWidth={2.5} />
                <span className="sr-only">{label}</span>
            </Link>
        </Button>
    );
}

/** Időpontválasztás egy napra: nap váltása, egész cellás rács munkatársanként. */
export default function ChooseSlot({
    picks,
    date,
    slots,
    staff,
    nextAvailable,
    prevDayHref,
    nextDayHref,
    conflict = null,
    retainedDetails = null,
    backHref,
}: ChooseSlotProps) {
    const groups = staff
        .map((member) => ({
            member,
            slots: slots.filter((slot) => slot.staffId === member.id),
        }))
        .filter((group) => group.slots.length > 0);

    return (
        <PublicLayout title="Időpont választása" back={{ href: backHref }}>
            <BookingHead
                step="slot"
                title="Válasszon időpontot"
                picks={picks}
            />

            {conflict !== null && (
                <div
                    role="alert"
                    className="mt-6 flex gap-3 rounded-lg border-2 border-ink bg-white p-4"
                >
                    <TriangleAlert
                        aria-hidden="true"
                        className="mt-0.5 size-6 shrink-0 text-urgent-ink"
                        strokeWidth={2.25}
                    />
                    <div className="flex flex-col gap-1.5">
                        <p className="text-lg leading-snug font-extrabold text-balance">
                            {conflict ||
                                'Ezt az időpontot közben lefoglalták. Kérjük, válasszon másikat!'}
                        </p>
                        {retainedDetails && (
                            <p className="text-pretty text-mute">
                                Az adatait megőriztük, nem kell újra kitöltenie:
                                <br />
                                {retainedDetails.ownerName} ·{' '}
                                {retainedDetails.petName}
                                <br />
                                <span className="break-words">
                                    {retainedDetails.email}
                                </span>
                            </p>
                        )}
                    </div>
                </div>
            )}

            <div className="mt-7 flex items-center gap-3">
                <DayButton href={prevDayHref} direction="prev" />
                <h2
                    className="flex-1 text-center text-xl leading-tight font-extrabold"
                    aria-live="polite"
                >
                    {upperFirst(formatDay(date))}
                </h2>
                <DayButton href={nextDayHref} direction="next" />
            </div>

            {groups.length === 0 ? (
                <div className="mt-6 flex flex-col gap-4 rounded-lg border border-line bg-paper p-5">
                    <p className="text-lg font-extrabold text-balance">
                        Ezen a napon nincs szabad időpont.
                    </p>
                    {nextAvailable ? (
                        <Button
                            asChild
                            className="h-auto min-h-12 w-full py-3 text-center whitespace-normal"
                        >
                            <Link href={nextAvailable.href}>
                                <span>
                                    Következő szabad nap:{' '}
                                    <span className="whitespace-nowrap">
                                        {formatDay(nextAvailable.date)}
                                    </span>
                                </span>
                            </Link>
                        </Button>
                    ) : (
                        <p className="text-pretty text-mute">
                            A következő 30 napban sincs szabad online időpont.
                            Kérjük, hívja a rendelőt.
                        </p>
                    )}
                </div>
            ) : (
                <div className="mt-5 flex flex-col gap-7">
                    {groups.map((group) => (
                        <section
                            key={group.member.id}
                            aria-labelledby={`munkatars-${group.member.id}`}
                        >
                            <div className="flex items-baseline justify-between gap-3 border-b border-line pb-2">
                                <h3
                                    id={`munkatars-${group.member.id}`}
                                    className="text-lg font-extrabold"
                                >
                                    {group.member.displayName}
                                </h3>
                                <p className="shrink-0 text-sm text-mute">
                                    {group.slots.length} szabad időpont
                                </p>
                            </div>
                            <ul className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                {group.slots.map((slot) => (
                                    <li key={slot.startsAt}>
                                        <Link
                                            href={slot.href}
                                            className="flex min-h-16 flex-col justify-center gap-1 rounded-lg border-2 border-ink bg-white px-3 py-2.5 text-ink transition-colors hover:bg-paper active:bg-ground"
                                        >
                                            <span className="font-mono text-lg leading-none font-extrabold">
                                                {formatTimeRange(
                                                    slot.startsAt,
                                                    slot.endsAt,
                                                )}
                                            </span>
                                            <span className="text-sm text-mute">
                                                {formatDuration(
                                                    slot.durationMin,
                                                )}
                                                <span className="sr-only">
                                                    , {group.member.displayName}
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
            )}
        </PublicLayout>
    );
}
