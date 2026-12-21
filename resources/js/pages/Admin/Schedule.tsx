import { router } from '@inertiajs/react';
import { Plus, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { AppDialog } from '@/components/foglalo/app-dialog';
import { Pill } from '@/components/foglalo/status-badge';
import { Button } from '@/components/ui/button';
import { DialogClose } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    formatDate,
    formatDay,
    formatTime,
    formatTimeRange,
    upperFirst,
} from '@/lib/format';
import {
    SCHEDULE_BLOCK_LABELS,
    WEEK_PARITY_LABELS,
    WEEKDAY_LABELS,
} from '@/lib/labels';
import { cn } from '@/lib/utils';
import { AdminPage } from '@/pages/Admin/components/admin-page';
import { ConflictList } from '@/pages/Admin/components/conflict-list';
import { RoomsSection } from '@/pages/Admin/components/rooms-section';
import { DataTable } from '@/components/foglalo/data-table';
import { ChoiceGroup, describedBy, Field } from '@/components/foglalo/field';
import { Section } from '@/components/foglalo/section';
import { panelId, tabId, Tabs } from '@/components/foglalo/tabs';
import { localDate, minuteOfDay, parseGridTime } from '@/pages/Admin/lib';
import {
    ALL_DAY_KINDS,
    CLINIC,
    stillOverlaps,
    weekdayOf,
} from '@/pages/Admin/schedule-block';
import type { BlockForm } from '@/pages/Admin/schedule-block';
import { publish as publishDrafts } from '@/routes/admin/schedule';
import {
    destroy as destroyBlock,
    store as storeBlock,
} from '@/routes/admin/schedule/blocks';
import { update as updateOpeningHours } from '@/routes/admin/schedule/opening-hours';
import {
    destroy as destroyShiftRule,
    store as storeShiftRule,
} from '@/routes/admin/schedule/shift-rules';
import { update as updateWeekParity } from '@/routes/admin/schedule/week-parity';
import type {
    InternalTarget,
    IsoDate,
    IsoWeekday,
    OpeningHours,
    Room,
    ScheduleBlock,
    ScheduleBlockKind,
    ScheduleConflict,
    ShiftRule,
    StaffMember,
    WeekParity,
    WeekParityMode,
} from '@/types/foglalo';

export type ScheduleProps = {
    /** A mai budapesti nap (az új bejegyzés alapértéke). */
    today: IsoDate;
    /** Az aktuális ISO-hét száma. */
    isoWeek: number;
    /** Hétváltás módja: ISO-hét, vagy kéthetes ciklus a horgonyhétfőtől (annak hete páratlan). */
    parityMode: WeekParityMode;
    parityAnchor: IsoDate | null;
    /** A mostani hét paritása a mód szerint (a szerver számolja). */
    currentParity: 'odd' | 'even';
    staff: StaffMember[];
    openingHours: OpeningHours[];
    shiftRules: ShiftRule[];
    blocks: ScheduleBlock[];
    /** Felvett, még nem mentett bejegyzés (pl. a szerver ütközéssel adta vissza); null: nincs. */
    draft: ScheduleBlock | null;
    /** A szerver ütközés-ellenőrzésének eredménye a tervezetre, vagy (tervezet nélkül) a törlésre, közzétételre. */
    conflicts: ScheduleConflict[];
    /** A belső speciális sávba foglalható kategóriák és típusok. */
    internalTargets: InternalTarget[];
    /** A behívás célállomásai; a műszak rendelője ebből választható. */
    rooms?: Room[];
    /** Előnézet: a műveletek helyben futnak, valódi végpont nélkül. */
    local?: boolean;
};

type Parity = 'odd' | 'even';

/** Munkatárshoz kötött bejegyzések. */
const STAFF_ONLY_KINDS: ScheduleBlockKind[] = [
    'leave',
    'shift_override',
    'online_window',
    'internal_window',
];
/** Csak a teljes rendelőre vonatkozó bejegyzések (nincs munkatárs-választás). */
const CLINIC_ONLY_KINDS: ScheduleBlockKind[] = ['closure', 'opening_override'];
/** Ismétlődhet: szünet és sáv. */
const RECURRING_KINDS: ScheduleBlockKind[] = [
    'break',
    'online_window',
    'internal_window',
];
/** Csak a sáv menthető tervezetként; a többi mentéskor érvényes (K6). */
const WINDOW_KINDS: ScheduleBlockKind[] = ['online_window', 'internal_window'];
const WEEKDAYS: IsoWeekday[] = [1, 2, 3, 4, 5, 6, 7];

type FormErrors = Partial<Record<keyof BlockForm, string>>;

/** A szerver mezőkulcsai a szerkesztő mezőire. */
function formErrorsOf(server: Record<string, string>): FormErrors {
    return {
        staffId: server.staff_id,
        firstDay: server.starts_on,
        lastDay: server.ends_on,
        start: server.start_time,
        end: server.end_time,
        target: server.target,
    };
}

const dayBefore = (value: string) =>
    new Date(new Date(value).getTime() - 60_000);

function formOf(block: ScheduleBlock): BlockForm {
    return {
        kind: block.kind,
        staffId: block.staffId === null ? CLINIC : String(block.staffId),
        firstDay: localDate(block.startsAt),
        lastDay: localDate(dayBefore(block.endsAt)),
        start: formatTime(block.startsAt),
        end: formatTime(block.endsAt),
        recurring: block.recurring,
        target: block.targetKey ?? '',
    };
}

const isIsoDate = (value: string) =>
    /^\d{4}-\d{2}-\d{2}$/.test(value) &&
    !Number.isNaN(new Date(`${value}T12:00:00Z`).getTime());

function validate(form: BlockForm): FormErrors {
    const errors: FormErrors = {};

    if (STAFF_ONLY_KINDS.includes(form.kind) && form.staffId === CLINIC) {
        errors.staffId = 'Ehhez válasszon munkatársat!';
    }

    if (!isIsoDate(form.firstDay)) {
        errors.firstDay = 'Adja meg így: 2027-01-13.';
    }

    if (ALL_DAY_KINDS.includes(form.kind)) {
        if (!isIsoDate(form.lastDay)) {
            errors.lastDay = 'Adja meg így: 2027-01-13.';
        } else if (form.lastDay < form.firstDay) {
            errors.lastDay = 'Az utolsó nap nem lehet korábbi az elsőnél.';
        }
    } else {
        const start = parseGridTime(form.start);
        const end = parseGridTime(form.end);

        if (start === null) {
            errors.start = 'Tízperces lépésben adja meg, pl. 18:30.';
        }

        if (end === null) {
            errors.end = 'Tízperces lépésben adja meg, pl. 18:30.';
        } else if (start !== null && end <= start) {
            errors.end = 'A vége legyen későbbi a kezdeténél.';
        }
    }

    if (form.kind === 'internal_window' && form.target === '') {
        errors.target = 'Válassza ki, mi foglalható ebbe a sávba!';
    }

    return errors;
}

const TIME_MESSAGE = 'Tízperces lépésben adja meg, pl. 18:30.';
const DATE_MESSAGE = 'Adja meg így: 2027-01-13.';

/** Műszakszabály a szerver mezőneveivel (a hibák kulcsa is ez). */
type ShiftForm = {
    /** A módosított szabály: törlés és új felvétel egy lépésben (K7). */
    replaces: number | null;
    staff_id: string;
    weekday: string;
    parity: WeekParity;
    start_time: string;
    end_time: string;
    valid_from: string;
    valid_until: string;
    /** A műszak rendelője; NO_ROOM: nincs (az orvos alapértelmezettje). */
    room_id: string;
};

/** A Select üres értéke: a Radix nem enged üres szöveget. */
const NO_ROOM = 'nincs';

type OpeningDay = { closed: boolean; start_time: string; end_time: string };

/** A heti minta szerkesztője: nyitvatartás, műszakszabály vagy hétváltás. A hibák a szerver kulcsaival. */
type PatternEditor =
    | { type: 'opening'; hours: Record<IsoWeekday, OpeningDay> }
    | { type: 'shift'; form: ShiftForm }
    | {
          type: 'parity';
          form: {
              week_parity_mode: WeekParityMode;
              week_parity_anchor: string;
          };
      };

type PatternErrors = Record<string, string>;

function validateShift(
    form: ShiftForm,
    rules: ShiftRule[],
    today: IsoDate,
): PatternErrors {
    const errors: PatternErrors = {};
    const start = parseGridTime(form.start_time);
    const end = parseGridTime(form.end_time);

    if (form.staff_id === '') {
        errors.staff_id = 'Válasszon munkatársat!';
    }

    if (start === null) {
        errors.start_time = TIME_MESSAGE;
    }

    if (end === null) {
        errors.end_time = TIME_MESSAGE;
    } else if (start !== null && end <= start) {
        errors.end_time = 'A vége legyen későbbi a kezdeténél.';
    }

    for (const key of ['valid_from', 'valid_until'] as const) {
        if (form[key] !== '' && !isIsoDate(form[key])) {
            errors[key] = DATE_MESSAGE;
        }
    }

    if (
        !errors.valid_from &&
        !errors.valid_until &&
        form.valid_from !== '' &&
        form.valid_until !== '' &&
        form.valid_until < form.valid_from
    ) {
        errors.valid_until =
            'Az érvényesség vége nem lehet korábbi a kezdeténél.';
    }

    if (Object.keys(errors).length > 0 || start === null || end === null) {
        return errors;
    }

    // Ugyanaz a szabály, mint a szerveren: a „minden hét” mindkét paritást fedi, a lejárt szabály nem számít.
    const other = rules.find(
        (rule) =>
            rule.id !== form.replaces &&
            rule.staffId === Number(form.staff_id) &&
            rule.weekday === Number(form.weekday) &&
            (form.parity === 'every' ||
                rule.parity === 'every' ||
                rule.parity === form.parity) &&
            (parseGridTime(rule.startTime) ?? 0) < end &&
            start < (parseGridTime(rule.endTime) ?? 0) &&
            (rule.validUntil === null ||
                rule.validUntil >= (form.valid_from || today)) &&
            (form.valid_until === '' ||
                rule.validFrom === null ||
                rule.validFrom <= form.valid_until),
    );

    if (other) {
        errors.start_time = `Ez a műszak átfedne egy meglévővel (${other.startTime}–${other.endTime}, ${WEEK_PARITY_LABELS[other.parity]}). Válasszon másik időt!`;
    }

    return errors;
}

function validateOpening(hours: Record<IsoWeekday, OpeningDay>): PatternErrors {
    const errors: PatternErrors = {};

    for (const weekday of WEEKDAYS) {
        const day = hours[weekday];

        if (day.closed) {
            continue;
        }

        const start = parseGridTime(day.start_time);
        const end = parseGridTime(day.end_time);

        if (start === null) {
            errors[`hours.${weekday}.start_time`] = TIME_MESSAGE;
        }

        if (end === null) {
            errors[`hours.${weekday}.end_time`] = TIME_MESSAGE;
        } else if (start !== null && end <= start) {
            errors[`hours.${weekday}.end_time`] =
                'A zárás legyen későbbi a nyitásnál.';
        }
    }

    return errors;
}

function validateParity(anchor: string): PatternErrors {
    if (anchor === '') {
        return {
            week_parity_anchor:
                'A rögzített hétváltáshoz meg kell adni a kezdő hétfőt.',
        };
    }

    if (!isIsoDate(anchor)) {
        return { week_parity_anchor: 'Adja meg így: 2027-01-04.' };
    }

    return weekdayOf(anchor) === 1
        ? {}
        : { week_parity_anchor: 'A hétváltás kezdőnapja csak hétfő lehet.' };
}

/** Csak az előnézethez: a szerver WeekParityCalendar-jének megfelelője a mai napra. */
function localParityOf(
    today: IsoDate,
    isoWeek: number,
    mode: WeekParityMode,
    anchor: IsoDate | null,
): Parity {
    if (mode !== 'anchored' || anchor === null) {
        return isoWeek % 2 === 0 ? 'even' : 'odd';
    }

    const day = Date.parse(`${today}T00:00:00Z`);
    const monday = day - ((weekdayOf(today) + 6) % 7) * 86_400_000;
    const weeks = Math.round(
        (monday - Date.parse(`${anchor}T00:00:00Z`)) / (7 * 86_400_000),
    );

    return weeks % 2 === 0 ? 'odd' : 'even';
}

function BlockTime({ block }: { block: ScheduleBlock }) {
    const allDay =
        ALL_DAY_KINDS.includes(block.kind) ||
        (minuteOfDay(block.startsAt) === 0 && minuteOfDay(block.endsAt) === 0);

    if (allDay) {
        const last = dayBefore(block.endsAt);

        return (
            <>
                {formatDay(block.startsAt)}
                {localDate(last) !== localDate(block.startsAt) && (
                    <> – {formatDay(last)}</>
                )}
            </>
        );
    }

    return (
        <>
            {formatDay(block.startsAt)} ·{' '}
            <span className="font-mono font-medium lg:whitespace-nowrap">
                {formatTimeRange(block.startsAt, block.endsAt)}
            </span>
        </>
    );
}

/** Mentés, törlés és közzététel a szerveren (`admin.schedule.*`); az előnézet (`local`) helyben utánozza. */
export default function Schedule({
    today,
    isoWeek,
    parityMode,
    parityAnchor,
    currentParity,
    staff,
    openingHours: initialHours,
    shiftRules: initialRules,
    blocks: initialBlocks,
    draft,
    conflicts,
    internalTargets,
    rooms: initialRooms = [],
    local = false,
}: ScheduleProps) {
    const [localRooms, setLocalRooms] = useState(initialRooms);
    const rooms = local ? localRooms : initialRooms;
    const [localBlocks, setBlocks] = useState(initialBlocks);
    // A szerveres művelet után a frissülő propsok hozzák a listát.
    const blocks = local ? localBlocks : initialBlocks;
    const [form, setForm] = useState<BlockForm | null>(
        draft ? formOf(draft) : null,
    );
    const [errors, setErrors] = useState<FormErrors>({});
    const [serverError, setServerError] = useState<string | null>(null);
    const [deleting, setDeleting] = useState<ScheduleBlock | null>(null);
    const [localHours, setLocalHours] = useState(initialHours);
    const [localRules, setLocalRules] = useState(initialRules);
    const [localWeekMode, setLocalWeekMode] = useState({
        mode: parityMode,
        anchor: parityAnchor,
    });
    const openingHours = local ? localHours : initialHours;
    const shiftRules = local ? localRules : initialRules;
    const weekMode = local
        ? localWeekMode
        : { mode: parityMode, anchor: parityAnchor };
    const nowParity = local
        ? localParityOf(today, isoWeek, weekMode.mode, weekMode.anchor)
        : currentParity;
    const [parity, setParity] = useState<Parity>(nowParity);
    const [pattern, setPattern] = useState<PatternEditor | null>(null);
    const [patternErrors, setPatternErrors] = useState<PatternErrors>({});
    const [deletingRule, setDeletingRule] = useState<ShiftRule | null>(null);
    // Kérés közben a mentőgombok tiltva: a dupla kattintás ne vegyen fel két bejegyzést.
    const [saving, setSaving] = useState(false);
    const requestState = {
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
    };
    const openConflicts = form
        ? conflicts.filter((conflict) => stillOverlaps(form, conflict))
        : [];
    // A heti minta elutasított mentése a nyitva maradt szerkesztőnél jelenik meg.
    const patternConflicts = pattern ? conflicts : [];
    // Tervezet nélkül a lista a törlés vagy a közzététel elutasításából jön.
    const actionConflicts = draft || form || pattern ? [] : conflicts;
    const unpublished = blocks.filter((block) => !block.published).length;
    const staffName = (id: number | null) =>
        id === null
            ? 'Teljes rendelő'
            : (staff.find((member) => member.id === id)?.displayName ?? '–');
    const serverOptions = {
        ...requestState,
        preserveState: true,
        preserveScroll: true,
        onError: (server: Record<string, string>) => {
            setErrors(formErrorsOf(server));
            setServerError(
                server.schedule ?? server.kind ?? server.recurring ?? null,
            );
        },
    };

    const patternOptions = {
        ...requestState,
        preserveState: true,
        preserveScroll: true,
        onError: (server: Record<string, string>) => {
            setPatternErrors(server);
            setServerError(
                server.schedule ??
                    server.replaces ??
                    server.parity ??
                    server.week_parity_mode ??
                    null,
            );
        },
        onSuccess: () => closePattern(),
    };

    function openPattern(editor: PatternEditor) {
        setForm(null);
        setErrors({});
        setPatternErrors({});
        setServerError(null);
        setPattern(editor);
    }

    function closePattern() {
        setPattern(null);
        setPatternErrors({});
        setServerError(null);
    }

    function openOpeningHours(focusDay: IsoWeekday) {
        openPattern({
            type: 'opening',
            hours: Object.fromEntries(
                WEEKDAYS.map((weekday) => {
                    const hours = openingHours.find(
                        (item) => item.weekday === weekday,
                    );

                    return [
                        weekday,
                        {
                            closed: !hours?.startTime,
                            start_time: hours?.startTime ?? '',
                            end_time: hours?.endTime ?? '',
                        },
                    ];
                }),
            ) as Record<IsoWeekday, OpeningDay>,
        });
        requestAnimationFrame(() =>
            document.getElementById(`nyitvatartas-${focusDay}`)?.focus(),
        );
    }

    function openShift(
        rule: ShiftRule | null,
        staffId: number,
        weekday: IsoWeekday,
    ) {
        openPattern({
            type: 'shift',
            form: {
                replaces: rule?.id ?? null,
                staff_id: String(rule?.staffId ?? staffId),
                weekday: String(rule?.weekday ?? weekday),
                parity: rule?.parity ?? 'every',
                start_time: rule?.startTime ?? '',
                end_time: rule?.endTime ?? '',
                valid_from: rule?.validFrom ?? '',
                valid_until: rule?.validUntil ?? '',
                room_id: rule?.roomId ? String(rule.roomId) : NO_ROOM,
            },
        });
    }

    function savePattern() {
        if (!pattern) {
            return;
        }

        const found =
            pattern.type === 'opening'
                ? validateOpening(pattern.hours)
                : pattern.type === 'shift'
                  ? validateShift(pattern.form, shiftRules, today)
                  : pattern.form.week_parity_mode === 'anchored'
                    ? validateParity(pattern.form.week_parity_anchor)
                    : {};
        setPatternErrors(found);
        setServerError(null);

        if (Object.keys(found).length > 0) {
            return;
        }

        if (pattern.type === 'opening') {
            const hours = WEEKDAYS.map((weekday) => {
                const day = pattern.hours[weekday];

                return [
                    weekday,
                    day.closed
                        ? null
                        : {
                              start_time: day.start_time,
                              end_time: day.end_time,
                          },
                ] as const;
            });

            if (!local) {
                router.put(
                    updateOpeningHours.url(),
                    { hours: Object.fromEntries(hours) },
                    patternOptions,
                );

                return;
            }

            setLocalHours(
                hours.flatMap(([weekday, span]) =>
                    span
                        ? [
                              {
                                  weekday,
                                  startTime: span.start_time,
                                  endTime: span.end_time,
                              },
                          ]
                        : [],
                ),
            );
            toast.success('Nyitvatartás mentve, azonnal érvényes.');
        } else if (pattern.type === 'shift') {
            const rule = pattern.form;
            const payload = {
                ...rule,
                staff_id: Number(rule.staff_id),
                weekday: Number(rule.weekday),
                valid_from: rule.valid_from || null,
                valid_until: rule.valid_until || null,
                room_id: rule.room_id === NO_ROOM ? null : Number(rule.room_id),
            };

            if (!local) {
                router.post(storeShiftRule.url(), payload, patternOptions);

                return;
            }

            setLocalRules([
                ...shiftRules.filter((item) => item.id !== rule.replaces),
                {
                    id: Date.now(),
                    staffId: payload.staff_id,
                    weekday: payload.weekday as IsoWeekday,
                    parity: rule.parity,
                    startTime: rule.start_time,
                    endTime: rule.end_time,
                    validFrom: payload.valid_from,
                    validUntil: payload.valid_until,
                    roomId: payload.room_id,
                },
            ]);
            toast.success('Műszak mentve, azonnal érvényes.');
        } else {
            const anchored = pattern.form.week_parity_mode === 'anchored';
            const anchor = anchored ? pattern.form.week_parity_anchor : null;

            if (!local) {
                router.put(
                    updateWeekParity.url(),
                    {
                        week_parity_mode: pattern.form.week_parity_mode,
                        week_parity_anchor: anchor,
                    },
                    patternOptions,
                );

                return;
            }

            setLocalWeekMode({
                mode: pattern.form.week_parity_mode,
                anchor,
            });
            toast.success('Hétváltás mentve, azonnal érvényes.');
        }

        closePattern();
    }

    function removeRule(rule: ShiftRule) {
        setDeletingRule(null);
        setServerError(null);

        if (!local) {
            router.delete(destroyShiftRule.url(rule.id), patternOptions);

            return;
        }

        setLocalRules(shiftRules.filter((item) => item.id !== rule.id));
        closePattern();
        toast.success('Műszak törölve.');
    }

    function update(patch: Partial<BlockForm>) {
        setForm((current) => (current ? { ...current, ...patch } : current));
        setServerError(null);
    }

    function save() {
        if (!form) {
            return;
        }

        const found = validate(form);
        setErrors(found);
        setServerError(null);

        if (Object.keys(found).length > 0) {
            return;
        }

        const allDay = ALL_DAY_KINDS.includes(form.kind);
        const recurring = RECURRING_KINDS.includes(form.kind) && form.recurring;
        const staffId = form.staffId === CLINIC ? null : Number(form.staffId);
        const target = form.kind === 'internal_window' ? form.target : null;

        if (!local) {
            router.post(
                storeBlock.url(),
                {
                    kind: form.kind,
                    staff_id: staffId,
                    starts_on: form.firstDay,
                    ends_on: allDay ? form.lastDay : null,
                    start_time: allDay ? null : form.start,
                    end_time: allDay ? null : form.end,
                    recurring,
                    target,
                },
                { ...serverOptions, onSuccess: () => setForm(null) },
            );

            return;
        }

        // shortcut: téli (+01:00) eltolással ír; a valódi időpontot a szerver számolja Europe/Budapest szerint.
        const at = (day: string, time: string) => `${day}T${time}:00+01:00`;
        const nextDay = new Date(`${form.lastDay}T12:00:00Z`);
        nextDay.setUTCDate(nextDay.getUTCDate() + 1);
        const isWindow = WINDOW_KINDS.includes(form.kind);

        setBlocks([
            ...blocks,
            {
                id: Date.now(),
                kind: form.kind,
                staffId,
                startsAt: at(form.firstDay, allDay ? '00:00' : form.start),
                endsAt: allDay
                    ? at(nextDay.toISOString().slice(0, 10), '00:00')
                    : at(form.firstDay, form.end),
                recurring,
                published: !isWindow,
                serviceLabel:
                    internalTargets.find((item) => item.key === target)
                        ?.label ?? null,
                targetKey: target,
                note: null,
            },
        ]);
        setForm(null);
        toast.success(
            isWindow
                ? 'Mentve tervezetként. A közzétételig a gazdi nem látja.'
                : 'Mentve, azonnal érvényes.',
        );
    }

    function publish() {
        setServerError(null);

        if (!local) {
            router.post(publishDrafts.url(), {}, serverOptions);

            return;
        }

        setBlocks(blocks.map((block) => ({ ...block, published: true })));
        toast.success(
            `Közzétéve: ${unpublished} bejegyzés. Az online sávok mostantól foglalhatók.`,
        );
    }

    function remove(block: ScheduleBlock) {
        setDeleting(null);
        setServerError(null);

        if (!local) {
            router.delete(destroyBlock.url(block.id), serverOptions);

            return;
        }

        setBlocks(blocks.filter((item) => item.id !== block.id));
        toast.success(`Törölve: ${SCHEDULE_BLOCK_LABELS[block.kind]}.`);
    }

    const status: { tone: 'error' | 'pending' | 'muted'; text: string } =
        openConflicts.length > 0
            ? {
                  tone: 'error',
                  text: 'Rendezetlen ütközés: a mentés és a közzététel addig nem lehetséges.',
              }
            : serverError
              ? { tone: 'error', text: serverError }
              : form
                ? {
                      tone: 'pending',
                      text: 'Mentetlen bejegyzés. A közzététel előtt mentse.',
                  }
                : unpublished > 0
                  ? {
                        tone: 'pending',
                        text: `${unpublished} mentett tervezet vár közzétételre.`,
                    }
                  : { tone: 'muted', text: 'Minden bejegyzés közzétéve.' };

    return (
        <AdminPage
            screen="schedule"
            title="Beosztás"
            className="flex flex-col gap-8"
        >
            <div className="sticky top-0 z-30 -mx-2 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-lg border-2 border-ink bg-paper px-4 py-3">
                <p
                    id="mentes-allapot"
                    role="status"
                    className={cn(
                        'flex items-center gap-2 text-[15px] font-semibold',
                        status.tone === 'error' && 'text-urgent-ink',
                        status.tone === 'pending' && 'text-amber-ink',
                    )}
                >
                    {status.tone === 'error' && (
                        <TriangleAlert
                            aria-hidden="true"
                            className="size-5 shrink-0"
                        />
                    )}
                    {status.text}
                </p>
                <div className="flex flex-wrap gap-3">
                    <Button
                        onClick={save}
                        disabled={!form || openConflicts.length > 0 || saving}
                        aria-describedby="mentes-allapot"
                    >
                        Mentés
                    </Button>
                    <Button
                        variant="ink"
                        onClick={publish}
                        disabled={
                            form !== null ||
                            openConflicts.length > 0 ||
                            unpublished === 0 ||
                            saving
                        }
                        aria-describedby="mentes-allapot"
                    >
                        Közzététel
                    </Button>
                </div>
            </div>

            {form && (
                <Section
                    id="bejegyzes"
                    title="Új bejegyzés"
                    description="A szabadság, a zárás és a szünet elsőbbséget élvez a műszakkal és a sávokkal szemben. Az online sáv a közzététel után foglalható a gazdinak."
                >
                    {openConflicts.length > 0 && (
                        <ConflictList
                            conflicts={openConflicts}
                            staffName={staffName}
                            description="A bejegyzés meglévő vizitet takarna. A foglalás és a beosztás változatlan marad. Rendezés: módosítsa a bejegyzést, vagy előbb bírálja el, foglalja át vagy mondja le a vizitet a munkatárs napi nézetében."
                            editAction={{
                                label: 'Bejegyzés módosítása',
                                onClick: () =>
                                    document
                                        .getElementById('bejegyzes-kezdes')
                                        ?.focus(),
                            }}
                        />
                    )}
                    <BlockEditor
                        form={form}
                        errors={errors}
                        staff={staff}
                        internalTargets={internalTargets}
                        onChange={update}
                        onCancel={() => {
                            setForm(null);
                            setErrors({});
                            setServerError(null);
                        }}
                    />
                </Section>
            )}

            <Section
                id="heti-minta"
                title="Heti minta"
                description={`${
                    weekMode.mode === 'anchored' && weekMode.anchor
                        ? `Kéthetes ciklus: a ${formatDate(weekMode.anchor)} kezdődő hét páratlan, onnan hetente váltakozik. Ez a hét ${nowParity === 'odd' ? 'páratlan' : 'páros'}.`
                        : `A páros vagy páratlan ISO-hét dönt. Most a ${isoWeek}. hét van (${nowParity === 'odd' ? 'páratlan' : 'páros'}). Az 53. és az 1. hét egymás után is páratlan lehet.`
                } A dátum szerinti kivétel mindig felülírja a mintát. Egy cellát választva szerkesztheti.`}
                actions={
                    <>
                        <Tabs
                            id="paritas"
                            label="Megjelenített hét"
                            value={parity}
                            onChange={setParity}
                            items={[
                                { value: 'odd', label: 'Páratlan hét' },
                                { value: 'even', label: 'Páros hét' },
                            ]}
                        />
                        <Button
                            variant="outline"
                            onClick={() =>
                                openPattern({
                                    type: 'parity',
                                    form: {
                                        week_parity_mode: weekMode.mode,
                                        week_parity_anchor:
                                            weekMode.anchor ?? '',
                                    },
                                })
                            }
                        >
                            Hétváltás módja
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() =>
                                openShift(null, staff[0]?.id ?? 0, 1)
                            }
                        >
                            <Plus aria-hidden="true" />
                            Új műszak
                        </Button>
                    </>
                }
            >
                {pattern && (
                    <div className="mb-6 flex flex-col gap-4">
                        {patternConflicts.length > 0 && (
                            <ConflictList
                                conflicts={patternConflicts}
                                staffName={staffName}
                                description="A változás meglévő vizitet tenne érvénytelenné, ezért semmi nem változott. Rendezés: módosítsa a mintát, vagy előbb bírálja el, foglalja át vagy mondja le a vizitet a munkatárs napi nézetében."
                            />
                        )}
                        <PatternEditorPanel
                            editor={pattern}
                            errors={patternErrors}
                            staff={staff}
                            rooms={rooms}
                            onChange={(editor) => {
                                setPattern(editor);
                                setServerError(null);
                            }}
                            onSave={savePattern}
                            saving={saving}
                            onCancel={closePattern}
                            onDelete={(id) =>
                                setDeletingRule(
                                    shiftRules.find((rule) => rule.id === id) ??
                                        null,
                                )
                            }
                        />
                    </div>
                )}
                <div
                    role="tabpanel"
                    id={panelId('paritas', parity)}
                    aria-labelledby={tabId('paritas', parity)}
                >
                    <WeekPattern
                        parity={parity}
                        staff={staff}
                        openingHours={openingHours}
                        shiftRules={shiftRules}
                        rooms={rooms}
                        onOpeningHours={openOpeningHours}
                        onShift={openShift}
                    />
                </div>
            </Section>

            <RoomsSection
                rooms={rooms}
                local={local}
                onLocalChange={setLocalRooms}
            />

            <Section
                id="bejegyzesek"
                title="Kivételek, szünetek és sávok"
                description="Dátum szerinti kivétel, egyszeri vagy ismétlődő szünet, szabadság, zárás, közzétett online sáv és belső speciális sáv."
                actions={
                    !form && (
                        <Button
                            variant="outline"
                            onClick={() => {
                                closePattern();
                                setForm({
                                    kind: 'break',
                                    staffId: String(staff[0]?.id ?? CLINIC),
                                    firstDay: today,
                                    lastDay: today,
                                    start: '',
                                    end: '',
                                    recurring: false,
                                    target: '',
                                });
                            }}
                        >
                            <Plus aria-hidden="true" />
                            Új bejegyzés
                        </Button>
                    )
                }
            >
                {actionConflicts.length > 0 && (
                    <ConflictList
                        conflicts={actionConflicts}
                        staffName={staffName}
                        description="A művelet meglévő vizitet tenne érvénytelenné, ezért semmi nem változott. Rendezés: előbb bírálja el, foglalja át vagy mondja le a vizitet a munkatárs napi nézetében."
                    />
                )}
                <DataTable
                    caption="Kivételek, szünetek és sávok"
                    rows={blocks}
                    rowKey={(block) => block.id}
                    initialSort={{ key: 'time', direction: 'asc' }}
                    empty="Nincs még bejegyzés."
                    columns={[
                        {
                            key: 'kind',
                            header: 'Típus',
                            sortValue: (block) =>
                                SCHEDULE_BLOCK_LABELS[block.kind],
                            cell: (block) => (
                                <>
                                    <span className="font-semibold">
                                        {SCHEDULE_BLOCK_LABELS[block.kind]}
                                    </span>
                                    {block.serviceLabel && (
                                        <span className="block text-sm text-mute">
                                            Csak: {block.serviceLabel}
                                        </span>
                                    )}
                                </>
                            ),
                        },
                        {
                            key: 'staff',
                            header: 'Kire vonatkozik',
                            sortValue: (block) => staffName(block.staffId),
                            cell: (block) => staffName(block.staffId),
                        },
                        {
                            key: 'time',
                            header: 'Időpont',
                            sortValue: (block) => block.startsAt,
                            cell: (block) => <BlockTime block={block} />,
                        },
                        {
                            key: 'recurring',
                            header: 'Ismétlődés',
                            cell: (block) =>
                                block.recurring ? 'Hetente' : 'Egyszeri',
                        },
                        {
                            key: 'published',
                            header: 'Állapot',
                            sortValue: (block) => (block.published ? 1 : 0),
                            // Csak a sáv lehet tervezet; a többi bejegyzés mentéskor érvényes (K6).
                            cell: (block) =>
                                !WINDOW_KINDS.includes(block.kind) ? (
                                    <Pill tone="confirmed">Érvényes</Pill>
                                ) : block.published ? (
                                    <Pill tone="confirmed">Közzétéve</Pill>
                                ) : (
                                    <Pill tone="pending">Tervezet</Pill>
                                ),
                        },
                        {
                            key: 'note',
                            header: 'Megjegyzés',
                            className: 'text-mute',
                            cell: (block) => block.note ?? '–',
                        },
                        {
                            key: 'actions',
                            header: 'Művelet',
                            cell: (block) => (
                                <Button
                                    variant="ghost"
                                    onClick={() => setDeleting(block)}
                                    aria-label={`Törlés: ${SCHEDULE_BLOCK_LABELS[block.kind]}, ${staffName(block.staffId)}, ${formatDay(block.startsAt)}`}
                                >
                                    Törlés
                                </Button>
                            ),
                        },
                    ]}
                />
            </Section>

            <AppDialog
                open={deleting !== null}
                onClose={() => setDeleting(null)}
                title={`Törlés: ${deleting ? SCHEDULE_BLOCK_LABELS[deleting.kind] : ''}`}
                description="Módosítani törléssel és új bejegyzéssel lehet. Ha a törlés meglévő vizitet tenne érvénytelenné, a bejegyzés megmarad, és megjelenik az ütközés."
                footer={
                    <>
                        <DialogClose asChild>
                            <Button variant="outline">Mégse</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={() => deleting && remove(deleting)}
                        >
                            Bejegyzés törlése
                        </Button>
                    </>
                }
            >
                {deleting && (
                    <p className="text-[15px]">
                        {staffName(deleting.staffId)} ·{' '}
                        <BlockTime block={deleting} />
                    </p>
                )}
            </AppDialog>

            <AppDialog
                open={deletingRule !== null}
                onClose={() => setDeletingRule(null)}
                title="Műszak törlése"
                description="Ha a törlés meglévő vizitet tenne érvénytelenné, a műszak megmarad, és megjelenik az ütközés."
                footer={
                    <>
                        <DialogClose asChild>
                            <Button variant="outline">Mégse</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={() =>
                                deletingRule && removeRule(deletingRule)
                            }
                        >
                            Műszak törlése
                        </Button>
                    </>
                }
            >
                {deletingRule && (
                    <p className="text-[15px]">
                        {staffName(deletingRule.staffId)} ·{' '}
                        {WEEKDAY_LABELS[deletingRule.weekday]}{' '}
                        <span className="font-mono font-medium">
                            {deletingRule.startTime}–{deletingRule.endTime}
                        </span>
                        , {WEEK_PARITY_LABELS[deletingRule.parity]}
                    </p>
                )}
            </AppDialog>
        </AdminPage>
    );
}

/** Dátum- vagy időmező a szerkesztőkben: 48 px-es, monospace, magyar hiba a mező mellett. */
function textField(
    id: string,
    label: string,
    value: string,
    error: string | undefined,
    hint: ReactNode,
    width: string,
    onInput: (value: string) => void,
) {
    return (
        <Field id={id} label={label} hint={hint} error={error}>
            <Input
                id={id}
                value={value}
                onChange={(event) => onInput(event.target.value)}
                inputMode="numeric"
                autoComplete="off"
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy(id, hint, error)}
                className={cn('bg-white font-mono', width)}
            />
        </Field>
    );
}

/** A dátummező súgója: a beírt nap kiírva, üresen az `empty` szöveg. */
function dayHint(value: string, empty = 'Formátum: 2027-01-13') {
    if (value === '') {
        return empty;
    }

    return isIsoDate(value)
        ? upperFirst(formatDate(value))
        : 'Formátum: 2027-01-13';
}

function BlockEditor({
    form,
    errors,
    staff,
    internalTargets,
    onChange,
    onCancel,
}: {
    form: BlockForm;
    errors: FormErrors;
    staff: StaffMember[];
    internalTargets: InternalTarget[];
    onChange: (patch: Partial<BlockForm>) => void;
    onCancel: () => void;
}) {
    const allDay = ALL_DAY_KINDS.includes(form.kind);
    const kindHint =
        form.kind === 'closure'
            ? 'Az egész rendelő zárva, senki nem dolgozik: nincs online időpont, a sorszámkiadó „Zárva”.'
            : undefined;
    const blockField = (
        id: string,
        key: 'firstDay' | 'lastDay' | 'start' | 'end',
        label: string,
        hint: ReactNode,
        width: string,
    ) =>
        textField(id, label, form[key], errors[key], hint, width, (value) =>
            onChange({ [key]: value }),
        );

    return (
        <div className="flex flex-col gap-5 rounded-lg bg-paper p-5">
            <div className="flex flex-wrap items-start gap-x-5 gap-y-4">
                <Field
                    id="bejegyzes-tipus"
                    label="Típus"
                    hint={kindHint}
                    className="w-52"
                >
                    <Select
                        value={form.kind}
                        onValueChange={(value) => {
                            const kind = value as ScheduleBlockKind;

                            onChange({
                                kind,
                                ...(CLINIC_ONLY_KINDS.includes(kind) && {
                                    staffId: CLINIC,
                                }),
                                ...(!RECURRING_KINDS.includes(kind) && {
                                    recurring: false,
                                }),
                            });
                        }}
                    >
                        <SelectTrigger
                            id="bejegyzes-tipus"
                            aria-describedby={describedBy(
                                'bejegyzes-tipus',
                                kindHint,
                            )}
                            className="w-52 bg-white text-[15px]"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {Object.entries(SCHEDULE_BLOCK_LABELS).map(
                                ([value, label]) => (
                                    <SelectItem key={value} value={value}>
                                        {value === 'closure'
                                            ? 'Zárás (ünnepnap)'
                                            : label}
                                    </SelectItem>
                                ),
                            )}
                        </SelectContent>
                    </Select>
                </Field>
                {!CLINIC_ONLY_KINDS.includes(form.kind) && (
                    <Field
                        id="bejegyzes-kire"
                        label="Kire vonatkozik"
                        error={errors.staffId}
                    >
                        <Select
                            value={form.staffId}
                            onValueChange={(staffId) => onChange({ staffId })}
                        >
                            <SelectTrigger
                                id="bejegyzes-kire"
                                aria-invalid={errors.staffId ? true : undefined}
                                aria-describedby={describedBy(
                                    'bejegyzes-kire',
                                    null,
                                    errors.staffId,
                                )}
                                className="w-52 bg-white text-[15px]"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={CLINIC}>
                                    Teljes rendelő
                                </SelectItem>
                                {staff.map((member) => (
                                    <SelectItem
                                        key={member.id}
                                        value={String(member.id)}
                                    >
                                        {member.displayName}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                )}
                {blockField(
                    'bejegyzes-nap',
                    'firstDay',
                    allDay ? 'Első nap' : 'Dátum',
                    dayHint(form.firstDay),
                    'w-40',
                )}
                {allDay ? (
                    blockField(
                        'bejegyzes-utolso',
                        'lastDay',
                        'Utolsó nap',
                        dayHint(form.lastDay),
                        'w-40',
                    )
                ) : (
                    <>
                        {blockField(
                            'bejegyzes-kezdes',
                            'start',
                            'Kezdés',
                            'pl. 16:40',
                            'w-24',
                        )}
                        {blockField(
                            'bejegyzes-vege',
                            'end',
                            'Vége',
                            'pl. 17:00',
                            'w-24',
                        )}
                    </>
                )}
            </div>

            <div className="flex flex-wrap items-start gap-x-8 gap-y-4">
                {RECURRING_KINDS.includes(form.kind) && (
                    <ChoiceGroup
                        name="ismetlodes"
                        legend="Ismétlődés"
                        inline
                        value={form.recurring ? 'weekly' : 'once'}
                        onChange={(value) =>
                            onChange({ recurring: value === 'weekly' })
                        }
                        choices={[
                            { value: 'once', label: 'Egyszeri' },
                            {
                                value: 'weekly',
                                label: isIsoDate(form.firstDay)
                                    ? `Hetente (${WEEKDAY_LABELS[(weekdayOf(form.firstDay) || 7) as IsoWeekday]})`
                                    : 'Hetente',
                            },
                        ]}
                    />
                )}
                {form.kind === 'internal_window' && (
                    <Field
                        id="bejegyzes-csak"
                        label="Ide foglalható"
                        hint="A kategória a leszármazott szolgáltatásokra is vonatkozik."
                        error={errors.target}
                    >
                        <Select
                            value={form.target}
                            onValueChange={(target) => onChange({ target })}
                        >
                            <SelectTrigger
                                id="bejegyzes-csak"
                                aria-invalid={errors.target ? true : undefined}
                                aria-describedby={describedBy(
                                    'bejegyzes-csak',
                                    true,
                                    errors.target,
                                )}
                                className="w-64 bg-white text-[15px]"
                            >
                                <SelectValue placeholder="Válasszon…" />
                            </SelectTrigger>
                            <SelectContent>
                                {internalTargets.map((item) => (
                                    <SelectItem key={item.key} value={item.key}>
                                        {item.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                )}
                <Button variant="ghost" onClick={onCancel} className="mt-auto">
                    Bejegyzés elvetése
                </Button>
            </div>
        </div>
    );
}

/** A heti minta szerkesztője (a BlockEditor mintájára): 48 px-es vezérlők, magyar hibák a mezők mellett. */
function PatternEditorPanel({
    editor,
    errors,
    staff,
    rooms,
    onChange,
    onSave,
    saving,
    onCancel,
    onDelete,
}: {
    editor: PatternEditor;
    errors: PatternErrors;
    staff: StaffMember[];
    rooms: Room[];
    onChange: (editor: PatternEditor) => void;
    onSave: () => void;
    /** Kérés közben a Mentés tiltva. */
    saving: boolean;
    onCancel: () => void;
    onDelete: (ruleId: number) => void;
}) {
    const title =
        editor.type === 'opening'
            ? 'Nyitvatartás'
            : editor.type === 'parity'
              ? 'Hétváltás módja'
              : editor.form.replaces
                ? 'Műszak módosítása'
                : 'Új műszak';

    let body: ReactNode;

    if (editor.type === 'opening') {
        const setDay = (weekday: IsoWeekday, patch: Partial<OpeningDay>) =>
            onChange({
                ...editor,
                hours: {
                    ...editor.hours,
                    [weekday]: { ...editor.hours[weekday], ...patch },
                },
            });

        body = (
            <div className="flex flex-col divide-y divide-line">
                {WEEKDAYS.map((weekday) => {
                    const day = editor.hours[weekday];
                    const name = upperFirst(WEEKDAY_LABELS[weekday]);
                    const key = `hours.${weekday}`;

                    return (
                        <fieldset
                            key={weekday}
                            className="flex flex-wrap items-start gap-x-5 gap-y-3 py-3"
                        >
                            <legend className="sr-only">{name}</legend>
                            <span
                                aria-hidden="true"
                                className="w-28 pt-3 text-[15px] font-semibold"
                            >
                                {name}
                            </span>
                            <label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border border-mute bg-white px-3 has-[:checked]:border-ink">
                                <input
                                    id={
                                        day.closed
                                            ? `nyitvatartas-${weekday}`
                                            : undefined
                                    }
                                    type="checkbox"
                                    checked={day.closed}
                                    onChange={(event) =>
                                        setDay(weekday, {
                                            closed: event.target.checked,
                                        })
                                    }
                                    className="size-5 accent-teal"
                                />
                                <span className="text-[15px] font-semibold">
                                    Zárva
                                </span>
                            </label>
                            {!day.closed && (
                                <>
                                    {textField(
                                        `nyitvatartas-${weekday}`,
                                        'Nyitás',
                                        day.start_time,
                                        errors[`${key}.start_time`],
                                        null,
                                        'w-24',
                                        (start_time) =>
                                            setDay(weekday, { start_time }),
                                    )}
                                    {textField(
                                        `nyitvatartas-${weekday}-vege`,
                                        'Zárás',
                                        day.end_time,
                                        errors[`${key}.end_time`],
                                        null,
                                        'w-24',
                                        (end_time) =>
                                            setDay(weekday, { end_time }),
                                    )}
                                </>
                            )}
                        </fieldset>
                    );
                })}
            </div>
        );
    } else if (editor.type === 'parity') {
        const form = editor.form;

        body = (
            <div className="flex flex-col gap-5">
                <ChoiceGroup
                    name="hetvaltas"
                    legend="A hét párosságát"
                    value={form.week_parity_mode}
                    onChange={(week_parity_mode) =>
                        onChange({
                            ...editor,
                            form: { ...form, week_parity_mode },
                        })
                    }
                    choices={[
                        {
                            value: 'iso',
                            label: 'ISO-hét szerint',
                            hint: 'A hétszám dönt. Az 53. és az 1. hét egymás után is páratlan lehet.',
                        },
                        {
                            value: 'anchored',
                            label: 'Kéthetes ciklus egy hétfőtől',
                            hint: 'A megadott hétfő hete páratlan, utána hetente váltakozik.',
                        },
                    ]}
                />
                {form.week_parity_mode === 'anchored' &&
                    textField(
                        'hetvaltas-kezdete',
                        'Kezdő hétfő',
                        form.week_parity_anchor,
                        errors.week_parity_anchor,
                        dayHint(
                            form.week_parity_anchor,
                            'Formátum: 2027-01-04',
                        ),
                        'w-40',
                        (week_parity_anchor) =>
                            onChange({
                                ...editor,
                                form: { ...form, week_parity_anchor },
                            }),
                    )}
            </div>
        );
    } else {
        const form = editor.form;
        const set = (patch: Partial<ShiftForm>) =>
            onChange({ ...editor, form: { ...form, ...patch } });

        body = (
            <div className="flex flex-col gap-5">
                <div className="flex flex-wrap items-start gap-x-5 gap-y-4">
                    <Field
                        id="muszak-munkatars"
                        label="Munkatárs"
                        error={errors.staff_id}
                    >
                        <Select
                            value={form.staff_id}
                            onValueChange={(staff_id) => set({ staff_id })}
                        >
                            <SelectTrigger
                                id="muszak-munkatars"
                                aria-invalid={
                                    errors.staff_id ? true : undefined
                                }
                                aria-describedby={describedBy(
                                    'muszak-munkatars',
                                    null,
                                    errors.staff_id,
                                )}
                                className="w-52 bg-white text-[15px]"
                            >
                                <SelectValue placeholder="Válasszon…" />
                            </SelectTrigger>
                            <SelectContent>
                                {staff.map((member) => (
                                    <SelectItem
                                        key={member.id}
                                        value={String(member.id)}
                                    >
                                        {member.displayName}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field id="muszak-nap" label="Nap" error={errors.weekday}>
                        <Select
                            value={form.weekday}
                            onValueChange={(weekday) => set({ weekday })}
                        >
                            <SelectTrigger
                                id="muszak-nap"
                                aria-invalid={errors.weekday ? true : undefined}
                                aria-describedby={describedBy(
                                    'muszak-nap',
                                    null,
                                    errors.weekday,
                                )}
                                className="w-40 bg-white text-[15px]"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {WEEKDAYS.map((weekday) => (
                                    <SelectItem
                                        key={weekday}
                                        value={String(weekday)}
                                    >
                                        {upperFirst(WEEKDAY_LABELS[weekday])}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    {textField(
                        'muszak-kezdes',
                        'Kezdés',
                        form.start_time,
                        errors.start_time,
                        'pl. 10:00',
                        'w-24',
                        (start_time) => set({ start_time }),
                    )}
                    {textField(
                        'muszak-vege',
                        'Vége',
                        form.end_time,
                        errors.end_time,
                        'pl. 20:00',
                        'w-24',
                        (end_time) => set({ end_time }),
                    )}
                </div>
                <div className="flex flex-wrap items-start gap-x-8 gap-y-4">
                    <ChoiceGroup
                        name="muszak-het"
                        legend="Melyik héten"
                        inline
                        value={form.parity}
                        onChange={(parity) => set({ parity })}
                        choices={(['every', 'odd', 'even'] as const).map(
                            (value) => ({
                                value,
                                label: upperFirst(WEEK_PARITY_LABELS[value]),
                            }),
                        )}
                    />
                    {rooms.length > 0 && (
                        <Field
                            id="muszak-rendelo"
                            label="Rendelő (nem kötelező)"
                            hint="Heti váltáshoz: páros és páratlan hétre külön műszak, más rendelővel."
                            error={errors.room_id}
                        >
                            <Select
                                value={form.room_id}
                                onValueChange={(room_id) => set({ room_id })}
                            >
                                <SelectTrigger
                                    id="muszak-rendelo"
                                    aria-invalid={
                                        errors.room_id ? true : undefined
                                    }
                                    aria-describedby={describedBy(
                                        'muszak-rendelo',
                                        true,
                                        errors.room_id,
                                    )}
                                    className="w-52 bg-white text-[15px]"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NO_ROOM}>
                                        Az orvos alapértelmezettje
                                    </SelectItem>
                                    {rooms.map((room) => (
                                        <SelectItem
                                            key={room.id}
                                            value={String(room.id)}
                                        >
                                            {room.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                    )}
                    {textField(
                        'muszak-ettol',
                        'Érvényes ettől',
                        form.valid_from,
                        errors.valid_from,
                        dayHint(form.valid_from, 'Üresen: azonnal'),
                        'w-40',
                        (valid_from) => set({ valid_from }),
                    )}
                    {textField(
                        'muszak-eddig',
                        'Érvényes eddig',
                        form.valid_until,
                        errors.valid_until,
                        dayHint(form.valid_until, 'Üresen: visszavonásig'),
                        'w-40',
                        (valid_until) => set({ valid_until }),
                    )}
                </div>
            </div>
        );
    }

    return (
        <section
            aria-labelledby="minta-szerkeszto"
            className="flex flex-col gap-5 rounded-lg bg-paper p-5"
        >
            <h3 id="minta-szerkeszto" className="text-lg font-extrabold">
                {title}
            </h3>
            {body}
            <div className="flex flex-wrap gap-3">
                <Button onClick={onSave} disabled={saving}>
                    Mentés
                </Button>
                <Button variant="ghost" onClick={onCancel}>
                    Mégse
                </Button>
                {editor.type === 'shift' && editor.form.replaces && (
                    <Button
                        variant="destructive"
                        onClick={() =>
                            editor.form.replaces &&
                            onDelete(editor.form.replaces)
                        }
                        className="ml-auto"
                    >
                        Műszak törlése
                    </Button>
                )}
            </div>
        </section>
    );
}

const cellButton =
    'flex min-h-12 w-full flex-col items-start justify-center rounded-md px-2 py-1.5 text-left hover:bg-ground focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ink';

function WeekPattern({
    parity,
    staff,
    openingHours,
    shiftRules,
    rooms,
    onOpeningHours,
    onShift,
}: {
    parity: Parity;
    staff: StaffMember[];
    openingHours: OpeningHours[];
    shiftRules: ShiftRule[];
    rooms: Room[];
    onOpeningHours: (weekday: IsoWeekday) => void;
    onShift: (
        rule: ShiftRule | null,
        staffId: number,
        weekday: IsoWeekday,
    ) => void;
}) {
    const empty = (
        <span className="text-mute">
            <span aria-hidden="true">–</span>
            <span className="sr-only">nincs</span>
        </span>
    );

    return (
        <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left">
                <caption className="sr-only">
                    Heti minta, {parity === 'odd' ? 'páratlan' : 'páros'} hét. A
                    cellák gombjai megnyitják a szerkesztőt.
                </caption>
                <thead>
                    <tr className="border-b-2 border-ink">
                        <th
                            scope="col"
                            className="w-40 py-3 pr-3 text-sm font-semibold text-mute"
                        >
                            <span className="sr-only">Munkatárs</span>
                        </th>
                        {WEEKDAYS.map((weekday) => (
                            <th
                                key={weekday}
                                scope="col"
                                className="px-2 py-3 text-sm font-semibold text-mute"
                            >
                                {upperFirst(WEEKDAY_LABELS[weekday])}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    <tr className="border-b border-line bg-paper">
                        <th
                            scope="row"
                            className="py-3 pr-3 pl-3 text-[15px] font-semibold"
                        >
                            Nyitvatartás
                        </th>
                        {WEEKDAYS.map((weekday) => {
                            const hours = openingHours.find(
                                (item) => item.weekday === weekday,
                            );

                            return (
                                <td key={weekday} className="px-1 py-1">
                                    <button
                                        type="button"
                                        className={cellButton}
                                        onClick={() => onOpeningHours(weekday)}
                                        aria-label={`Nyitvatartás szerkesztése, ${WEEKDAY_LABELS[weekday]}: ${hours?.startTime ? `${hours.startTime}–${hours.endTime}` : 'zárva'}`}
                                    >
                                        {hours?.startTime && hours.endTime ? (
                                            <span className="font-mono text-sm font-medium lg:whitespace-nowrap">
                                                {hours.startTime}–
                                                {hours.endTime}
                                            </span>
                                        ) : (
                                            <span className="text-sm text-mute">
                                                Zárva
                                            </span>
                                        )}
                                    </button>
                                </td>
                            );
                        })}
                    </tr>
                    {staff.map((member) => (
                        <tr key={member.id} className="border-b border-line">
                            <th
                                scope="row"
                                className="py-3 pr-3 pl-3 align-top text-[15px] font-semibold"
                            >
                                {member.displayName}
                            </th>
                            {WEEKDAYS.map((weekday) => {
                                const rules = shiftRules
                                    .filter(
                                        (rule) =>
                                            rule.staffId === member.id &&
                                            rule.weekday === weekday &&
                                            (rule.parity === 'every' ||
                                                rule.parity === parity),
                                    )
                                    .sort((a, b) =>
                                        a.startTime.localeCompare(b.startTime),
                                    );
                                const day = WEEKDAY_LABELS[weekday];

                                return (
                                    <td
                                        key={weekday}
                                        className="px-1 py-1 align-top"
                                    >
                                        {rules.length === 0 ? (
                                            <button
                                                type="button"
                                                className={cellButton}
                                                onClick={() =>
                                                    onShift(
                                                        null,
                                                        member.id,
                                                        weekday,
                                                    )
                                                }
                                                aria-label={`Új műszak: ${member.displayName}, ${day}`}
                                            >
                                                {empty}
                                            </button>
                                        ) : (
                                            rules.map((rule) => {
                                                const room = rooms.find(
                                                    (item) =>
                                                        item.id === rule.roomId,
                                                )?.name;

                                                return (
                                                    <button
                                                        key={rule.id}
                                                        type="button"
                                                        className={cellButton}
                                                        onClick={() =>
                                                            onShift(
                                                                rule,
                                                                member.id,
                                                                weekday,
                                                            )
                                                        }
                                                        aria-label={`Műszak módosítása: ${member.displayName}, ${day} ${rule.startTime}–${rule.endTime}, ${WEEK_PARITY_LABELS[rule.parity]}${rule.validFrom || rule.validUntil ? `, érvényes ${rule.validFrom ?? ''}–${rule.validUntil ?? ''}` : ''}${room ? `, ${room}` : ''}`}
                                                    >
                                                        <span className="font-mono text-sm font-medium lg:whitespace-nowrap">
                                                            {rule.startTime}–
                                                            {rule.endTime}
                                                        </span>
                                                        {rule.parity !==
                                                            'every' && (
                                                            <span className="text-sm text-mute">
                                                                csak{' '}
                                                                {
                                                                    WEEK_PARITY_LABELS[
                                                                        rule
                                                                            .parity
                                                                    ]
                                                                }
                                                            </span>
                                                        )}
                                                        {(rule.validFrom ||
                                                            rule.validUntil) && (
                                                            <span className="font-mono text-xs text-mute">
                                                                {rule.validFrom ??
                                                                    '…'}
                                                                –
                                                                {rule.validUntil ??
                                                                    '…'}
                                                            </span>
                                                        )}
                                                        {room && (
                                                            <span className="text-sm font-semibold">
                                                                {room}
                                                            </span>
                                                        )}
                                                    </button>
                                                );
                                            })
                                        )}
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
