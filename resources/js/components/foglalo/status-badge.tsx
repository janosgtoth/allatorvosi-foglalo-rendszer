import type { ReactNode } from 'react';
import { APPOINTMENT_STATUS_LABELS, TICKET_STATUS_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import type { AppointmentStatus, TicketStatus } from '@/types/foglalo';

/**
 * pending: borostyán · confirmed: mélytürkiz · muted: halvány · neutral: tintakeret ·
 * ink: tintakitöltés · teal: mélytürkiz kitöltés · error: hiba (sürgős-piros szöveg).
 * Minden körvonalas tónus AA a fehér, hőpapír és alap felületen.
 */
export type PillTone =
    | 'pending'
    | 'confirmed'
    | 'muted'
    | 'neutral'
    | 'ink'
    | 'teal'
    | 'error';

const toneClasses: Record<PillTone, string> = {
    pending: 'border-current text-amber-ink',
    confirmed: 'border-current text-teal-ink',
    muted: 'border-current text-mute',
    neutral: 'border-current text-ink',
    ink: 'border-ink bg-ink text-white',
    teal: 'border-teal bg-teal text-white',
    error: 'border-current text-urgent-ink',
};

export type PillProps = {
    tone?: PillTone;
    children: ReactNode;
    className?: string;
};

/** Körvonalas címke szöveggel; állapoton kívüli jelölésre is (pl. „Belső sáv”, „Sikertelen”). */
export function Pill({ tone = 'neutral', children, className }: PillProps) {
    return (
        <span
            className={cn(
                'inline-flex min-h-7 items-center rounded-full border-[1.5px] px-2.5 py-1 text-[13px] leading-none font-semibold whitespace-nowrap',
                toneClasses[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}

/** A foglalás és a jegy összes állapota (a reserved jegy nem önálló állapot). */
export type BadgeStatus = AppointmentStatus | Exclude<TicketStatus, 'reserved'>;

export const STATUS_LABELS: Record<BadgeStatus, string> = {
    ...APPOINTMENT_STATUS_LABELS,
    ...TICKET_STATUS_LABELS,
};

const statusTones: Record<BadgeStatus, PillTone> = {
    pending: 'pending',
    confirmed: 'confirmed',
    rejected: 'muted',
    expired: 'muted',
    cancelled: 'muted',
    no_show: 'muted',
    completed: 'neutral',
    waiting: 'ink',
    called: 'teal',
    serving: 'confirmed',
    done: 'neutral',
    void: 'muted',
};

/**
 * A vizit háttere a naptárban és a napi listában, a vizit szakasza szerint: függő borostyán, várható halvány türkiz,
 * a rendelőben lévő (vár, behívva, ellátás alatt) erős türkiz, a lezárt és az inaktív halvány. A jelentést a címke viszi.
 */
export const statusFill: Record<BadgeStatus, string> = {
    pending: 'bg-amber-tint',
    confirmed: 'bg-teal-tint',
    waiting: 'bg-turquoise-tint',
    called: 'bg-turquoise-tint',
    serving: 'bg-turquoise-tint',
    completed: 'bg-paper',
    done: 'bg-paper',
    rejected: 'bg-paper text-mute',
    expired: 'bg-paper text-mute',
    cancelled: 'bg-paper text-mute',
    no_show: 'bg-paper text-mute',
    void: 'bg-paper text-mute',
};

export type StatusBadgeProps = {
    status: BadgeStatus;
    className?: string;
};

/** Magyar állapotcímke; a jelentést a szöveg hordozza, a szín csak megerősít. */
export function StatusBadge({ status, className }: StatusBadgeProps) {
    return (
        <Pill tone={statusTones[status]} className={className}>
            {STATUS_LABELS[status]}
        </Pill>
    );
}
