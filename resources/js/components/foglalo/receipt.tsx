import type { ReactNode } from 'react';
import { formatDay, formatTimeRange, upperFirst } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { IsoDateTime } from '@/types/foglalo';

export type ReceiptRow = { label: string; value: ReactNode };

/** Nap az első sorban, a fix cellás időtartam a másodikban (nem törik a kötőjelnél). */
export function DayTime({
    startsAt,
    endsAt,
}: {
    startsAt: IsoDateTime;
    endsAt: IsoDateTime;
}) {
    return (
        <>
            {upperFirst(formatDay(startsAt))}
            <br />
            <span className="font-mono font-extrabold whitespace-nowrap">
                {formatTimeRange(startsAt, endsAt)}
            </span>
        </>
    );
}

/**
 * Hőpapír „blokk”: címke–érték sorok hajszálvonallal elválasztva. A gazdi ebből látja,
 * mit választott eddig (lépések teteje), mit küld be (összesítés) és mit kapott (eredmény).
 */
export function Receipt({
    rows,
    footer,
    className,
}: {
    rows: ReceiptRow[];
    /** A blokk alján, pl. „Időpont módosítása” hivatkozás. */
    footer?: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'rounded-lg border border-line bg-paper px-4',
                className,
            )}
        >
            <dl className="divide-y divide-line">
                {rows.map((row) => (
                    <div
                        key={row.label}
                        className="grid grid-cols-[5.75rem_1fr] gap-x-3 py-2.5"
                    >
                        <dt className="text-sm leading-6 text-mute">
                            {row.label}
                        </dt>
                        <dd className="min-w-0 leading-6 font-semibold break-words">
                            {row.value}
                        </dd>
                    </div>
                ))}
            </dl>
            {footer && (
                <div className="-mx-1 flex flex-wrap gap-x-2 border-t border-line py-1">
                    {footer}
                </div>
            )}
        </div>
    );
}
