/**
 * Admin-képernyők közös segédfüggvényei (budapesti helyi idő, a @/lib/format formázóira építve).
 */
import { formatTime, minutesBetween, TIME_ZONE } from '@/lib/format';
import type { IsoDate, IsoDateTime } from '@/types/foglalo';

/** Budapesti percek éjfél óta, pl. "…T16:40:00+01:00" → 1000. */
export function minuteOfDay(value: IsoDateTime | Date): number {
    const [hours = 0, minutes = 0] = formatTime(value).split(':').map(Number);

    return hours * 60 + minutes;
}

const isoDateFormat = new Intl.DateTimeFormat('en-CA', {
    timeZone: TIME_ZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

/** Budapesti naptári nap, pl. "2027-01-13". */
export function localDate(value: IsoDateTime | Date): IsoDate {
    return isoDateFormat.format(
        typeof value === 'string' ? new Date(value) : value,
    );
}

/** „16:40” → 1000; 10 perces rácson kívüli vagy hibás értéknél null. */
export function parseGridTime(value: string): number | null {
    const match = /^([01]\d|2[0-3]):([0-5]0)$/.exec(value.trim());

    return match ? Number(match[1]) * 60 + Number(match[2]) : null;
}

/** 1000 → „16:40”. */
export function timeOfMinutes(minutes: number): string {
    const hours = Math.floor(minutes / 60);

    return `${String(hours).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

/** Relatív múlt idő: „most”, „6 perce”, „2 órája”, „3 napja”. */
export function formatAgo(since: IsoDateTime, now: IsoDateTime): string {
    const minutes = minutesBetween(since, now);

    if (minutes < 1) {
        return 'most';
    }

    if (minutes < 60) {
        return `${minutes} perce`;
    }

    return minutes < 24 * 60
        ? `${Math.floor(minutes / 60)} órája`
        : `${Math.floor(minutes / (24 * 60))} napja`;
}
