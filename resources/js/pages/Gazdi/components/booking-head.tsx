import { Check } from 'lucide-react';
import type { ReactNode } from 'react';
import { DayTime, Receipt } from '@/components/foglalo/receipt';
import { cn } from '@/lib/utils';
import type { BookingStep, SelectionLine } from '../types';

const STEPS: { id: BookingStep; label: string }[] = [
    { id: 'visit', label: 'Vizit' },
    { id: 'slot', label: 'Időpont' },
    { id: 'details', label: 'Adatok' },
    { id: 'summary', label: 'Összesítés' },
];

/**
 * A foglalási lépések közös teteje: lépésjelző (hol tart a gazdi), a lap címe és az
 * eddigi választások blokkja.
 */
export function BookingHead({
    step,
    title,
    lead,
    picks = [],
}: {
    step: BookingStep;
    title: string;
    lead?: ReactNode;
    picks?: SelectionLine[];
}) {
    const current = STEPS.findIndex((item) => item.id === step);

    return (
        <div className="flex flex-col gap-5">
            <nav aria-label="Foglalás lépései">
                <ol className="grid grid-cols-4 gap-1.5">
                    {STEPS.map((item, index) => {
                        const done = index < current;
                        const active = index === current;

                        return (
                            <li
                                key={item.id}
                                aria-current={active ? 'step' : undefined}
                                className={cn(
                                    'flex items-center gap-1 border-t-4 pt-1.5 text-[13px] leading-tight',
                                    done || active
                                        ? 'border-ink text-ink'
                                        : 'border-line text-mute',
                                    active && 'font-extrabold',
                                )}
                            >
                                {done && (
                                    <Check
                                        aria-hidden="true"
                                        className="size-3.5 shrink-0"
                                        strokeWidth={3}
                                    />
                                )}
                                {item.label}
                                {done && (
                                    <span className="sr-only"> (kész)</span>
                                )}
                            </li>
                        );
                    })}
                </ol>
            </nav>

            <div className="flex flex-col gap-2">
                <h1 className="text-[1.75rem] leading-tight font-extrabold text-balance">
                    {title}
                </h1>
                {lead && <p className="text-pretty text-mute">{lead}</p>}
            </div>

            {picks.length > 0 && (
                <Receipt
                    rows={picks.map((pick) => ({
                        label: pick.label,
                        value:
                            'value' in pick ? (
                                pick.value
                            ) : (
                                <DayTime
                                    startsAt={pick.startsAt}
                                    endsAt={pick.endsAt}
                                />
                            ),
                    }))}
                />
            )}
        </div>
    );
}
