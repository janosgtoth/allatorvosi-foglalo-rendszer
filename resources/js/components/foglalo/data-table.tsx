import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Column<T> = {
    key: string;
    header: string;
    cell: (row: T) => ReactNode;
    /** Rendezési érték; nélküle a fejléc nem rendezhető. */
    sortValue?: (row: T) => string | number;
    /** A th és a td közös osztályai (szélesség, igazítás). */
    className?: string;
};

export type TableSort = { key: string; direction: 'asc' | 'desc' };

const collator = new Intl.Collator('hu-HU', { numeric: true });

/**
 * Egyszerű, rendezhető fejlécű táblázat hajszálvonalas sorokkal. A rendezés a kliensen fut
 * (admin-listák, néhány tucat sor). Keskeny kijelzőn vízszintesen görgethető.
 */
export function DataTable<T>({
    caption,
    columns,
    rows,
    rowKey,
    initialSort,
    empty,
}: {
    /** Képernyőolvasónak szóló cím. */
    caption: string;
    columns: Column<T>[];
    rows: T[];
    rowKey: (row: T) => string | number;
    initialSort?: TableSort;
    /** Üres lista üzenete (egy teljes szélességű sorban). */
    empty?: ReactNode;
}) {
    const [sort, setSort] = useState<TableSort | null>(initialSort ?? null);
    const sortValue = columns.find(
        (column) => column.key === sort?.key,
    )?.sortValue;
    const sorted =
        sort && sortValue
            ? [...rows].sort((a, b) => {
                  const x = sortValue(a);
                  const y = sortValue(b);
                  const order =
                      typeof x === 'number' && typeof y === 'number'
                          ? x - y
                          : collator.compare(String(x), String(y));

                  return sort.direction === 'asc' ? order : -order;
              })
            : rows;

    function toggle(key: string) {
        setSort((current) =>
            current?.key === key && current.direction === 'asc'
                ? { key, direction: 'desc' }
                : { key, direction: 'asc' },
        );
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left text-[15px]">
                <caption className="sr-only">{caption}</caption>
                <thead>
                    <tr className="border-b-2 border-ink">
                        {columns.map((column) => {
                            const active = sort?.key === column.key;
                            const Icon = !active
                                ? ArrowUpDown
                                : sort.direction === 'asc'
                                  ? ArrowUp
                                  : ArrowDown;

                            return (
                                <th
                                    key={column.key}
                                    scope="col"
                                    aria-sort={
                                        column.sortValue
                                            ? active
                                                ? sort.direction === 'asc'
                                                    ? 'ascending'
                                                    : 'descending'
                                                : 'none'
                                            : undefined
                                    }
                                    className={cn(
                                        // 1024 px alatt a fejléc törhet, hogy a táblázat 768 px-en is kiférjen.
                                        'px-3 align-bottom text-sm font-semibold text-mute first:pl-0 last:pr-0 lg:whitespace-nowrap',
                                        column.className,
                                    )}
                                >
                                    {column.sortValue ? (
                                        <button
                                            type="button"
                                            onClick={() => toggle(column.key)}
                                            className={cn(
                                                '-mx-1.5 inline-flex min-h-12 items-center gap-1.5 rounded-md px-1.5 hover:bg-ground hover:text-ink',
                                                active && 'text-ink',
                                            )}
                                        >
                                            {column.header}
                                            <Icon
                                                aria-hidden="true"
                                                className={cn(
                                                    'size-4',
                                                    !active && 'opacity-60',
                                                )}
                                            />
                                        </button>
                                    ) : (
                                        <span className="inline-flex min-h-12 items-center">
                                            {column.header}
                                        </span>
                                    )}
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                <tbody>
                    {sorted.length === 0 && empty ? (
                        <tr className="border-b border-line">
                            <td
                                colSpan={columns.length}
                                className="py-8 text-mute"
                            >
                                {empty}
                            </td>
                        </tr>
                    ) : (
                        sorted.map((row) => (
                            <tr
                                key={rowKey(row)}
                                className="border-b border-line"
                            >
                                {columns.map((column) => (
                                    <td
                                        key={column.key}
                                        className={cn(
                                            'px-3 py-3 align-top first:pl-0 last:pr-0',
                                            column.className,
                                        )}
                                    >
                                        {column.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}
