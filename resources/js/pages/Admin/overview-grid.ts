/**
 * Az Össznézet és a napi nézet naptár módjának közös rácsszámítása: a határok és a rácson való foglalás tiszta függvényei.
 */
import { minuteOfDay, timeOfMinutes } from '@/pages/Admin/lib';
import type {
    Appointment,
    DayRow,
    IsoDateTime,
    StaffDay,
} from '@/types/foglalo';

/** Az éjfélkor végződő műszak vagy vizit vége 24:00, nem 0:00 (különben a rács üres, a kártyák összecsúsznak). */
export const endMinute = (endsAt: IsoDateTime) =>
    minuteOfDay(endsAt) || 24 * 60;

/**
 * A rács egész órára kerekített kezdete és vége percben. A műszak mellett a sorok is beleszámítanak,
 * mert a szerver műszak nélküli napra is adhat vizitet. Null: nincs se műszak, se sor.
 */
export function dayGridBounds(
    days: StaffDay[],
): { start: number; end: number } | null {
    const spans = days.flatMap((day) => [
        ...(day.shift ? [day.shift] : []),
        ...day.rows.map((row) =>
            row.kind === 'appointment' ? row.appointment : row,
        ),
    ]);

    if (spans.length === 0) {
        return null;
    }

    return {
        start:
            Math.floor(
                Math.min(...spans.map((span) => minuteOfDay(span.startsAt))) /
                    60,
            ) * 60,
        end:
            Math.ceil(
                Math.max(...spans.map((span) => endMinute(span.endsAt))) / 60,
            ) * 60,
    };
}

// ---------------------------------------------------------------- Foglalás a rácson (napi nézet naptár módja, 08)

/** A rácson kijelölhető legkisebb lépés és hossz, percben (a szerver egyéni hosszú foglalásával egyezően). */
export const PICK_STEP = 5;

/** Ezek nem foglalják az időt: a helyük szabad időként látszik (StaffDayRows::RELEASED). */
const RELEASED: Appointment['status'][] = ['cancelled', 'rejected', 'expired'];

export type BookableRow = Extract<DayRow, { kind: 'free' | 'internal_window' }>;

/** Képpont → perc éjfél óta: az oszlop tetejétől mért távolság a rács határai között, azokra vágva. */
export function minuteAt(
    offsetY: number,
    height: number,
    gridStart: number,
    gridEnd: number,
): number {
    const minute = gridStart + (offsetY / height) * (gridEnd - gridStart);

    return Math.min(gridEnd, Math.max(gridStart, minute));
}

/**
 * Húzás normalizálása: a két vég sorrendje mindegy (felfelé is húzható), a kezdés 5 percre lefelé, a vég a
 * legközelebbi 5 percre kerekít, és a kijelölés legalább 5 perc.
 */
export function normalizePick(
    anchor: number,
    current: number,
): { start: number; end: number } {
    const start = Math.floor(Math.min(anchor, current) / PICK_STEP) * PICK_STEP;
    const end = Math.round(Math.max(anchor, current) / PICK_STEP) * PICK_STEP;

    return { start, end: Math.max(start + PICK_STEP, end) };
}

/**
 * A kijelölés [start, end) helye a munkatárs sorai között: a befogadó szabad sor vagy belső sáv, vagy az ok, amiért nem
 * foglalható. `nowMinute`: a mai napon a jelen perce (elmúlt időre nem foglalható), más napon null.
 */
export function checkPick(
    rows: DayRow[],
    start: number,
    end: number,
    nowMinute: number | null,
): { zone: BookableRow } | { error: string } {
    const overlaps = (from: IsoDateTime, to: IsoDateTime) =>
        minuteOfDay(from) < end && start < endMinute(to);

    if (nowMinute !== null && start < nowMinute) {
        return { error: 'Elmúlt időpontra nem lehet foglalni.' };
    }

    if (
        rows.some(
            (row) =>
                row.kind === 'appointment' &&
                !RELEASED.includes(row.appointment.status) &&
                overlaps(row.appointment.startsAt, row.appointment.endsAt),
        )
    ) {
        return { error: 'Ebben az időben már van vizit.' };
    }

    if (
        rows.some(
            (row) => row.kind === 'break' && overlaps(row.startsAt, row.endsAt),
        )
    ) {
        return { error: 'Ez az idő szünetbe esik.' };
    }

    const zone = rows.find(
        (row): row is BookableRow =>
            (row.kind === 'free' || row.kind === 'internal_window') &&
            minuteOfDay(row.startsAt) <= start &&
            end <= endMinute(row.endsAt),
    );

    if (zone) {
        return { zone };
    }

    return rows.some(
        (row) =>
            row.kind === 'internal_window' &&
            overlaps(row.startsAt, row.endsAt),
    )
        ? { error: 'A belső sávba csak a sávon belüli időpont foglalható.' }
        : { error: 'Ez az idő a műszakon kívül esik.' };
}

/** A `sameDay` napjának adott perce ugyanazzal az időzóna-eltolással, pl. („…T16:00:00+01:00”, 1005) → „…T16:45:00+01:00”. */
export function atMinute(sameDay: IsoDateTime, minute: number): IsoDateTime {
    return `${sameDay.slice(0, 11)}${timeOfMinutes(minute)}:00${sameDay.slice(19)}`;
}
