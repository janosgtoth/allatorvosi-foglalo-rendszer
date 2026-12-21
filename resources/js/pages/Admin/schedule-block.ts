/**
 * A Beosztás bejegyzés-szerkesztőjének űrlapja és a szerver ütközéslistájának kliensoldali szűrése.
 */
import { localDate, minuteOfDay, parseGridTime } from '@/pages/Admin/lib';
import type {
    IsoDate,
    ScheduleBlockKind,
    ScheduleConflict,
} from '@/types/foglalo';

/** Egész napos bejegyzések: első és utolsó nap, időpont nélkül. */
export const ALL_DAY_KINDS: ScheduleBlockKind[] = ['leave', 'closure'];
/** A műszakot vagy a nyitvatartást szűkítő bejegyzés a saját idején kívüli vizitet zárja ki. */
const NARROWING_KINDS: ScheduleBlockKind[] = [
    'shift_override',
    'opening_override',
];
export const CLINIC = 'clinic';

export type BlockForm = {
    kind: ScheduleBlockKind;
    /** Munkatárs azonosítója szövegként vagy CLINIC. */
    staffId: string;
    firstDay: string;
    lastDay: string;
    start: string;
    end: string;
    recurring: boolean;
    /** A belső sáv célkulcsa (InternalTarget.key). */
    target: string;
};

export const weekdayOf = (day: IsoDate) =>
    new Date(`${day}T12:00:00Z`).getUTCDay();

/** A szerver ütközéslistájából az marad, amit a szerkesztett bejegyzés még takar. */
export function stillOverlaps(
    form: BlockForm,
    conflict: ScheduleConflict,
): boolean {
    const day = localDate(conflict.startsAt);

    if (form.staffId !== CLINIC && Number(form.staffId) !== conflict.staffId) {
        return false;
    }

    if (ALL_DAY_KINDS.includes(form.kind)) {
        return form.firstDay <= day && day <= form.lastDay;
    }

    const start = parseGridTime(form.start);
    const end = parseGridTime(form.end);
    const sameDay = form.recurring
        ? form.firstDay <= day && weekdayOf(day) === weekdayOf(form.firstDay)
        : day === form.firstDay;

    // A szűkítő bejegyzés a saját idején kívül eső vizittel ütközik; hibás időnél az ütközés marad.
    if (NARROWING_KINDS.includes(form.kind)) {
        return (
            sameDay &&
            (start === null ||
                end === null ||
                minuteOfDay(conflict.startsAt) < start ||
                end < minuteOfDay(conflict.endsAt))
        );
    }

    return (
        sameDay &&
        start !== null &&
        end !== null &&
        minuteOfDay(conflict.startsAt) < end &&
        start < minuteOfDay(conflict.endsAt)
    );
}
