import { timeOfMinutes } from '@/pages/Admin/lib';
import { PICK_STEP } from '@/pages/Admin/overview-grid';

/** A kézi foglalás szabad kerete percben (éjfél óta). */
export type TimeBounds = { min: number; max: number };

/**
 * A szabad sáv (lista sora vagy a naptár kijelölését befogadó sáv) határai; a mai napon a kezdés legkorábban a jelen
 * perce utáni első 5 perc: a szerver elmúlt kezdést nem fogad el (BookingRules::acceptsStaffStart), és a 9:15:00-kor
 * betöltött oldalról 9:15-re küldött foglalás a beküldéskor már a múltban volna.
 */
export function timeBounds(
    rangeStart: number,
    rangeEnd: number,
    nowMinute: number | null,
): TimeBounds {
    // A szerver a helyi óra 5 perces rácsára eső kezdést fogad el (SlotGrid::starts): a nem kerek végű vizit utáni
    // szabad sor (pl. 09:48) a következő rácspontról indul.
    const earliest = Math.max(
        rangeStart,
        nowMinute === null ? rangeStart : nowMinute + 1,
    );

    return {
        min: Math.ceil(earliest / PICK_STEP) * PICK_STEP,
        max: Math.floor(rangeEnd / PICK_STEP) * PICK_STEP,
    };
}

/** Az 5 perces időpontok percben `from`-tól `to`-ig, mindkét véget beleértve; üres, ha `to` < `from`. */
export function minuteSteps(from: number, to: number): number[] {
    return Array.from(
        { length: Math.max(0, Math.floor((to - from) / PICK_STEP) + 1) },
        (_, index) => from + index * PICK_STEP,
    );
}

/** A kezdés és a vég magyar hibaüzenete, vagy null, ha a vizit a szabad keretbe fér. */
export function timeError(
    start: number,
    end: number,
    bounds: TimeBounds,
): string | null {
    if (end <= start) {
        return 'A vége a kezdés után legyen.';
    }

    if (start < bounds.min || end > bounds.max) {
        return `A vizit csak ${timeOfMinutes(bounds.min)} és ${timeOfMinutes(bounds.max)} között lehet.`;
    }

    return null;
}
