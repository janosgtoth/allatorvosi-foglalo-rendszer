import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';
import {
    formatDay,
    formatDuration,
    formatTimeRange,
    upperFirst,
} from '@/lib/format';
import type { StaffMember } from '@/types/foglalo';
import { BookingHead } from './components/booking-head';
import type { LinkedSlot, SelectionLine } from './types';

export type EarliestProps = {
    picks: SelectionLine[];
    /** Munkatársanként az első lehetséges kezdés, kezdés, majd munkatárs szerint rendezve. */
    options: LinkedSlot[];
    staff: StaffMember[];
    /** Az összes időpont napi nézetben („Bárki”). */
    allSlotsHref: string;
    backHref: string;
};

/** „Legkorábbi időpont”: az alkalmas munkatársak első kezdései; holtversenynél a gazdi dönt. */
export default function Earliest({
    picks,
    options,
    staff,
    allSlotsHref,
    backHref,
}: EarliestProps) {
    const tie =
        options.length > 1 && options[0].startsAt === options[1].startsAt;
    const staffName = (id: number) =>
        staff.find((member) => member.id === id)?.displayName ?? '';

    return (
        <PublicLayout title="Legkorábbi időpont" back={{ href: backHref }}>
            <BookingHead
                step="slot"
                title="Legkorábbi időpontok"
                lead={
                    tie
                        ? 'Több munkatársnál is ugyanakkor kezdődik az első szabad időpont. Válassza ki, kihez szeretne menni.'
                        : 'Munkatársanként az első szabad kezdés, a legkorábbi elöl.'
                }
                picks={picks}
            />

            {options.length === 0 ? (
                <p className="mt-8 text-lg text-pretty">
                    A következő 30 napban nincs szabad online időpont erre a
                    vizitre. Kérjük, hívja a rendelőt.
                </p>
            ) : (
                <ul className="mt-7 flex flex-col gap-3">
                    {options.map((option) => (
                        <li key={`${option.staffId}-${option.startsAt}`}>
                            <Link
                                href={option.href}
                                className="group flex items-center gap-3 rounded-lg border-2 border-ink bg-white px-4 py-3.5 transition-colors hover:bg-paper active:bg-ground"
                            >
                                <span className="flex min-w-0 flex-1 flex-col gap-1">
                                    <span className="font-mono text-[1.375rem] leading-none font-extrabold">
                                        {formatTimeRange(
                                            option.startsAt,
                                            option.endsAt,
                                        )}
                                    </span>
                                    <span className="mt-1 text-lg leading-tight font-extrabold">
                                        {staffName(option.staffId)}
                                    </span>
                                    <span className="text-[15px]">
                                        {upperFirst(formatDay(option.startsAt))}{' '}
                                        · {formatDuration(option.durationMin)}
                                    </span>
                                </span>
                                <ChevronRight
                                    aria-hidden="true"
                                    className="size-6 shrink-0 transition-transform group-hover:translate-x-0.5"
                                    strokeWidth={2.5}
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            <Button asChild variant="outline" className="mt-6 w-full">
                <Link href={allSlotsHref}>Másik időpontot keresek</Link>
            </Button>
        </PublicLayout>
    );
}
