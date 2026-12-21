import { ServerOff, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Űrlap feletti figyelmeztetés: hibás adatpár vagy elveszett kapcsolat. Szerepe `alert`,
 * így a képernyőolvasó azonnal felolvassa.
 */
export function FormAlert({
    tone = 'error',
    title,
    children,
}: {
    /** error: a beküldött adat nem jó · offline: a kérés nem ért célba. */
    tone?: 'error' | 'offline';
    title: string;
    children?: ReactNode;
}) {
    const Icon = tone === 'offline' ? ServerOff : TriangleAlert;

    return (
        <div
            role="alert"
            className={cn(
                'flex gap-3 rounded-lg border-2 p-4',
                tone === 'offline'
                    ? 'border-ink bg-ink text-white'
                    : 'border-urgent-ink bg-white',
            )}
        >
            <Icon
                aria-hidden="true"
                className={cn(
                    'mt-0.5 size-6 shrink-0',
                    tone === 'error' && 'text-urgent-ink',
                )}
                strokeWidth={2.25}
            />
            <div className="flex min-w-0 flex-col gap-1">
                <p className="font-extrabold text-pretty">{title}</p>
                {children}
            </div>
        </div>
    );
}

/**
 * Felirat és nagy, fix cellás idő egy sorban, pl. „Újra próbálkozhat ekkor: 16:22”.
 * Így nem kell a „-tól/-től” ragot az időhöz igazítani.
 */
export function TimeLine({ label, time }: { label: string; time: string }) {
    return (
        <p className="mt-3 flex flex-wrap items-baseline gap-x-2.5 text-xl font-semibold">
            {label}
            <span className="font-mono text-2xl font-extrabold">{time}</span>
        </p>
    );
}
