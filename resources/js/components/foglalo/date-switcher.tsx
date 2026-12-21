import { Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { useRef } from 'react';
import { Button } from '@/components/ui/button';
import type { IsoDate } from '@/types/foglalo';

/** Naptári nap eltolása (dél UTC-ben számolva, így nyári időváltáskor sem csúszik). */
export function shiftDate(date: IsoDate, days: number): IsoDate {
    const value = new Date(`${date}T12:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
}

/** Ugyanaz az URL más `datum` lekérdezéssel; a többi paraméter (pl. `munkatars`) megmarad. */
export function withDate(url: string, date: IsoDate): string {
    const [path, query = ''] = url.split('?');
    const params = new URLSearchParams(query);
    params.set('datum', date);

    return `${path}?${params}`;
}

/**
 * Dátumváltó a mélytürkiz sávon: előző/következő nap, „Ma”, dátumválasztó. Húzás nélkül,
 * minden gomb 48 px. A cél ugyanaz az útvonal `?datum=ÉÉÉÉ-HH-NN` lekérdezéssel.
 */
export function DateSwitcher({
    date,
    today,
}: {
    date: IsoDate;
    today: IsoDate;
}) {
    const url = usePage().url;
    const picker = useRef<HTMLInputElement>(null);
    const href = (value: IsoDate) => withDate(url, value);

    return (
        <>
            <Button variant="onBar" size="icon" asChild>
                <Link href={href(shiftDate(date, -1))}>
                    <ChevronLeft aria-hidden="true" />
                    <span className="sr-only">Előző nap</span>
                </Link>
            </Button>
            <Button variant="onBar" asChild>
                <Link
                    href={href(today)}
                    aria-current={date === today ? 'date' : undefined}
                >
                    Ma
                </Link>
            </Button>
            <Button variant="onBar" size="icon" asChild>
                <Link href={href(shiftDate(date, 1))}>
                    <ChevronRight aria-hidden="true" />
                    <span className="sr-only">Következő nap</span>
                </Link>
            </Button>
            <Button
                variant="onBar"
                onClick={() => picker.current?.showPicker()}
                aria-label="Dátum választása"
                className="px-4 max-xl:px-3"
            >
                <CalendarDays aria-hidden="true" />
                <span className="max-xl:sr-only">Dátum</span>
            </Button>
            {/* A natív választó a gombról nyílik; a mező maga nem fókuszálható. */}
            <input
                ref={picker}
                type="date"
                value={date}
                onChange={(event) =>
                    event.target.value && router.get(href(event.target.value))
                }
                tabIndex={-1}
                aria-hidden="true"
                className="sr-only"
            />
        </>
    );
}
