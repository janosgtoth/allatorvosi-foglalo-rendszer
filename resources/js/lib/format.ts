/**
 * Magyar dátum-, idő- és időtartam-formázók (hu-HU, Europe/Budapest).
 * A szerver ISO 8601 időpontokat küld; a megjelenítés mindig budapesti helyi idő,
 * a böngésző időzónájától függetlenül.
 */
import type { IsoDateTime } from '@/types/foglalo';

export const LOCALE = 'hu-HU';
export const TIME_ZONE = 'Europe/Budapest';

/** Date, ISO időpont (IsoDateTime) vagy puszta naptári nap (IsoDate, pl. "2027-01-13"). */
type DateInput = Date | IsoDateTime;

const dayFormat = new Intl.DateTimeFormat(LOCALE, {
    month: 'long',
    day: 'numeric',
    weekday: 'long',
    timeZone: TIME_ZONE,
});

const dateFormat = new Intl.DateTimeFormat(LOCALE, {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    weekday: 'long',
    timeZone: TIME_ZONE,
});

const timeFormat = new Intl.DateTimeFormat(LOCALE, {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
    timeZone: TIME_ZONE,
});

function toDate(value: DateInput): Date {
    if (value instanceof Date) {
        return value;
    }

    // Puszta naptári napnál dél (UTC), hogy semmilyen időzónában ne csússzon át a szomszéd napra.
    return new Date(
        /^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T12:00:00Z` : value,
    );
}

/** „január 13., szerda” */
export function formatDay(value: DateInput): string {
    return dayFormat.format(toDate(value));
}

/** „2027. január 13., szerda” */
export function formatDate(value: DateInput): string {
    return dateFormat.format(toDate(value));
}

/** „16:00” – mindig kétjegyű óra, hogy a fix cellás időoszlop egyvonalú legyen. */
export function formatTime(value: DateInput): string {
    return timeFormat.format(toDate(value));
}

/** „16:00–16:30” (nagykötőjel, szóköz nélkül) */
export function formatTimeRange(start: DateInput, end: DateInput): string {
    return `${formatTime(start)}–${formatTime(end)}`;
}

/** „10 perc”, „1 óra”, „1 óra 30 perc” */
export function formatDuration(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    if (hours === 0) {
        return `${rest} perc`;
    }

    return rest === 0 ? `${hours} óra` : `${hours} óra ${rest} perc`;
}

/** Egész percek két időpont között (lefelé kerekítve, negatívnál 0). */
export function minutesBetween(from: DateInput, to: DateInput): number {
    const diff = toDate(to).getTime() - toDate(from).getTime();

    return Math.max(0, Math.floor(diff / 60_000));
}

/** „vár 6 perce”, „vár 1 óra 5 perce”, „vár kevesebb mint 1 perce” */
export function formatWaiting(since: DateInput, now: DateInput): string {
    const minutes = minutesBetween(since, now);

    if (minutes === 0) {
        return 'vár kevesebb mint 1 perce';
    }

    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    if (hours === 0) {
        return `vár ${rest} perce`;
    }

    return rest === 0 ? `vár ${hours} órája` : `vár ${hours} óra ${rest} perce`;
}

/** Az egyetlen háromlépcsős várakozási skála: 0–15, 15–30, 30+ perc. */
export type WaitTier = 'short' | 'medium' | 'long';

export function waitTier(minutes: number): WaitTier {
    if (minutes < 15) {
        return 'short';
    }

    return minutes < 30 ? 'medium' : 'long';
}

/**
 * Előjegyzett gazdi több mint 15 perce vár a tervezett kezdéshez képest (felhasználói döntés, 2026-12-16): korán érkezőnél a
 * tervezett kezdéstől, későn érkezőnél az érkezéstől számít, mert a saját késése nem a rendelő csúszása.
 */
export function isOverdue(
    plannedStart: IsoDateTime | null,
    waitingSince: IsoDateTime,
    now: DateInput,
): boolean {
    if (!plannedStart) {
        return false;
    }

    const from =
        toDate(plannedStart) > toDate(waitingSince)
            ? plannedStart
            : waitingSince;

    return minutesBetween(from, now) > 15;
}

const weekdayFormat = new Intl.DateTimeFormat(LOCALE, {
    weekday: 'long',
    timeZone: TIME_ZONE,
});

/** „szerda” → „szerdán” (Várjuk szerdán!). */
const ON_WEEKDAY: Record<string, string> = {
    hétfő: 'hétfőn',
    kedd: 'kedden',
    szerda: 'szerdán',
    csütörtök: 'csütörtökön',
    péntek: 'pénteken',
    szombat: 'szombaton',
    vasárnap: 'vasárnap',
};

/** „szerdán” (határozószó a nap nevéből). */
export function formatOnWeekday(value: DateInput): string {
    const weekday = weekdayFormat.format(toDate(value));

    return ON_WEEKDAY[weekday] ?? weekday;
}

const shortDayFormat = new Intl.DateTimeFormat(LOCALE, {
    month: 'short',
    day: 'numeric',
    timeZone: TIME_ZONE,
});

/** „jan. 15.” (szűk helyre, pl. a sáv léptetőgombjára). */
export function formatShortDay(value: DateInput): string {
    return shortDayFormat.format(toDate(value));
}

/** Mondat eleji nagybetű: „Január 13., szerda”. */
export function upperFirst(text: string): string {
    return text.charAt(0).toLocaleUpperCase(LOCALE) + text.slice(1);
}
