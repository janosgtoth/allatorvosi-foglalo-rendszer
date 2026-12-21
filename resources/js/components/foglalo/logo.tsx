import { usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type LogoProps = {
    /** full: a teljes név fehér lapon (matrica) · compact: a rövid név sávokra és mezőkre. */
    variant?: 'full' | 'compact';
    /** Csak compact: teal = mélytürkiz sávon (fehér betű), light = türkiz vagy világos alapon (tinta betű). */
    on?: 'teal' | 'light';
    /** full: a szélességet add meg (pl. `w-64`); compact: a betűméretet (pl. `text-[22px]`). */
    className?: string;
    /** Csak teal: 1280 px alatt a feliratot elrejti, csak a kereszt látszik (a név a képernyőolvasónak megmarad). */
    compactBelowXl?: boolean;
};

/**
 * A rendelő jele: kereszt és a rendelő neve szövegként. A név a config/clinic.php-ből jön
 * (CLINIC_NAME, CLINIC_SHORT_NAME), képfájl nincs. Saját logóhoz ezt az egy komponenst kell átírni.
 */
export function Logo({
    variant = 'compact',
    on = 'light',
    className,
    compactBelowXl = false,
}: LogoProps) {
    const { name, shortName } = usePage().props.clinic;

    if (variant === 'full') {
        return (
            <span
                className={cn(
                    'inline-flex items-center gap-3 rounded-lg bg-white p-3 text-xl leading-tight font-extrabold text-ink',
                    className,
                )}
            >
                <LogoCross className="size-[1.6em] fill-turquoise" />
                {name}
            </span>
        );
    }

    return (
        <span
            className={cn(
                'inline-flex items-center gap-[0.35em] leading-none font-extrabold whitespace-nowrap',
                on === 'teal' ? 'text-white' : 'text-ink',
                className,
            )}
        >
            <LogoCross
                className={cn(
                    'size-[1.3em]',
                    on === 'teal' ? 'fill-turquoise' : 'fill-teal',
                )}
            />
            <span
                aria-hidden="true"
                className={cn(compactBelowXl && 'max-xl:hidden')}
            >
                {shortName}
            </span>
            <span className="sr-only">{name}</span>
        </span>
    );
}

/** A kereszt-jel: tintakörvonalas, enyhén megdöntött kereszt. */
export function LogoCross({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 24 24"
            aria-hidden="true"
            className={cn('shrink-0', className)}
        >
            <path
                d="M9 1.75h6.25v7h7v6.5h-7v7H9v-7H1.75v-6.5H9z"
                stroke="var(--color-ink)"
                strokeWidth="2"
                strokeLinejoin="round"
                transform="rotate(-4 12 12)"
            />
        </svg>
    );
}
