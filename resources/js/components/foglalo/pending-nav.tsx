import { Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { withDate } from '@/components/foglalo/date-switcher';
import { Button } from '@/components/ui/button';
import { BarChip } from '@/layouts/staff-layout';
import { formatShortDay } from '@/lib/format';
import { overview } from '@/routes/admin';
import { pending } from '@/routes/staff';
import type { IsoDate, PendingAlert, PendingDay } from '@/types/foglalo';

/**
 * A sáv „jóváhagyásra vár” jelzése (Naptár és Admin): a kiválasztott nap függő kérelmei, két oldalt
 * léptetés az előző és a következő olyan napra, amelyen függő kérelem van. A későbbiek száma
 * a következő-gombon áll („jan. 15. · +3”), hogy a sáv 1024 px-en egy sorban maradjon.
 * Mellette piros jelzés, ha egy kérelem két nyitvatartási óránál régebben vár (K7); az `alert`
 * alapból a megosztott `pendingAlert` prop, az előnézet demóadatot ad át. A középső chip a jóváhagyásra várók külön
 * listájára visz (`listHref`, alapból a néző sajátjai, adminnál minden orvosé).
 */
export function PendingNav({
    date,
    pendingDays,
    alert,
    listHref = pending.url(),
}: {
    date: IsoDate;
    pendingDays: PendingDay[];
    alert?: PendingAlert | null;
    listHref?: string;
}) {
    const page = usePage();
    const url = page.url;
    const overdue = alert === undefined ? page.props.pendingAlert : alert;
    const onDay = pendingDays.find((day) => day.date === date)?.count ?? 0;
    const later = pendingDays
        .filter((day) => day.date > date)
        .reduce((sum, day) => sum + day.count, 0);
    const previous = pendingDays.filter((day) => day.date < date).at(-1);
    const next = pendingDays.find((day) => day.date > date);

    const label =
        onDay > 0
            ? `${onDay} jóváhagyásra vár`
            : later > 0
              ? `${later} jóváhagyásra vár később`
              : 'Ezen a napon nincs függő';

    return (
        <div
            role="group"
            aria-label="Függő kérelmek"
            className="flex flex-wrap items-center gap-2"
        >
            {previous && (
                <Button
                    variant="onBar"
                    asChild
                    className="px-3 has-[>svg]:px-3"
                >
                    <Link href={withDate(url, previous.date)}>
                        <ChevronLeft aria-hidden="true" />
                        <span className="sr-only">Előző függő kérelem: </span>
                        {formatShortDay(previous.date)}
                    </Link>
                </Button>
            )}
            <BarChip href={listHref}>{label}</BarChip>
            {overdue && (
                <Link
                    href={overview.url({ query: { allapot: 'pending' } })}
                    className="inline-flex min-h-12 items-center rounded-full bg-urgent-ink px-4 text-sm font-semibold text-white hover:underline"
                >
                    {overdue.count} kérelem két nyitvatartási óránál régebben
                    vár
                </Link>
            )}
            {next && (
                <Button
                    variant="onBar"
                    asChild
                    className="px-3 has-[>svg]:px-3"
                >
                    <Link
                        href={withDate(url, next.date)}
                        aria-label={`Következő függő kérelem: ${formatShortDay(next.date)}${onDay > 0 ? `, további ${later} később` : ''}`}
                    >
                        {formatShortDay(next.date)}
                        {onDay > 0 && ` · +${later}`}
                        <ChevronRight aria-hidden="true" />
                    </Link>
                </Button>
            )}
        </div>
    );
}
