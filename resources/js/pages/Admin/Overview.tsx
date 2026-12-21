import { Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { DayGrid, Minutes } from '@/components/foglalo/day-grid';
import { PendingNav } from '@/components/foglalo/pending-nav';
import { Pill } from '@/components/foglalo/status-badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDay, TIME_ZONE, upperFirst } from '@/lib/format';
import { APPOINTMENT_STATUS_LABELS, WEEKDAY_LABELS } from '@/lib/labels';
import { cn } from '@/lib/utils';
import { AdminPage } from '@/pages/Admin/components/admin-page';
import { Field } from '@/components/foglalo/field';
import { panelId, tabId, Tabs } from '@/components/foglalo/tabs';
import { localDate } from '@/pages/Admin/lib';
import { overview } from '@/routes/admin';
import { day as staffDay } from '@/routes/staff';
import type {
    AppointmentStatus,
    IsoDate,
    IsoDateTime,
    IsoWeekday,
    PendingAlert,
    PendingDay,
    StaffDay,
    StaffMember,
    WeekCapacityCell,
} from '@/types/foglalo';

export type OverviewView = 'day' | 'week';
export type OverviewStatusFilter = AppointmentStatus | 'all';

export type OverviewProps = {
    view: OverviewView;
    /** A kiválasztott nap. */
    date: IsoDate;
    now: IsoDateTime;
    staff: StaffMember[];
    /** A kiválasztott nap munkatársanként; az admin minden részletet lát. */
    days: StaffDay[];
    /** A kiválasztott nap hete: ISO-hét, a hét napjai hétfőtől vasárnapig, kapacitás percben. */
    week: { isoWeek: number; dates: IsoDate[]; cells: WeekCapacityCell[] };
    /** Napok függő kérelmekkel (minden munkatárs), dátum szerint növekvő. */
    pendingDays: PendingDay[];
    /** A megosztott `pendingAlert` (K7); élőben a szerver adja, az előnézet demóadatot. */
    pendingAlert?: PendingAlert | null;
    /** A szomszédos nap (hét) és a mai nap címe; a szerver adja. */
    navigation: { previous: string; next: string; today: string };
    initialStatus?: OverviewStatusFilter;
    /** Előnézet: a nézet és a szűrők csak helyben váltanak, a vizitek nem hivatkoznak a napi nézetre. */
    local?: boolean;
};

const monthFormat = new Intl.DateTimeFormat('hu-HU', {
    month: 'long',
    timeZone: TIME_ZONE,
});

/** „január 11–17.” vagy hónapváltásnál „december 28. – január 3.” */
function formatWeekRange(dates: IsoDate[]): string {
    const first = dates[0];
    const last = dates[dates.length - 1];
    const firstMonth = monthFormat.format(new Date(`${first}T12:00:00Z`));
    const lastMonth = monthFormat.format(new Date(`${last}T12:00:00Z`));
    const firstDay = Number(first.slice(8));
    const lastDay = Number(last.slice(8));

    return firstMonth === lastMonth
        ? `${firstMonth} ${firstDay}–${lastDay}.`
        : `${firstMonth} ${firstDay}. – ${lastMonth} ${lastDay}.`;
}

export default function Overview({
    view: initialView,
    date,
    now,
    staff,
    days,
    week,
    pendingDays,
    pendingAlert,
    navigation,
    initialStatus = 'all',
    local = false,
}: OverviewProps) {
    const url = usePage().url;
    const query = new URLSearchParams(url.split('?')[1] ?? '');
    const [view, setLocalView] = useState<OverviewView>(initialView);
    const [staffFilter, setLocalStaffFilter] = useState(
        query.get('munkatars') ?? 'all',
    );
    const [status, setLocalStatus] =
        useState<OverviewStatusFilter>(initialStatus);

    /** Élőben a választás az URL-be kerül: a szerver szűr és lapoz, a frissítés is megtartja. */
    function visit(key: string, value: string) {
        if (local) {
            return;
        }

        if (value === 'all') {
            query.delete(key);
        } else {
            query.set(key, value);
        }

        router.get(
            overview.url({ query: Object.fromEntries(query) }),
            {},
            { preserveState: true, preserveScroll: true },
        );
    }

    const setView = (value: OverviewView) => {
        setLocalView(value);
        visit('nezet', value === 'week' ? 'het' : 'nap');
    };
    const setStaffFilter = (value: string) => {
        setLocalStaffFilter(value);
        visit('munkatars', value);
    };
    const setStatus = (value: OverviewStatusFilter) => {
        setLocalStatus(value);
        visit('allapot', value);
    };
    const pendingOnly = status === 'pending';
    const visibleStaff =
        staffFilter === 'all'
            ? staff
            : staff.filter((member) => String(member.id) === staffFilter);
    const visibleDays = days.filter((day) =>
        visibleStaff.some((member) => member.id === day.staff.id),
    );
    const unit = view === 'day' ? 'nap' : 'hét';

    return (
        <AdminPage
            screen="overview"
            title={
                view === 'day'
                    ? `Össznézet · ${formatDay(date)}`
                    : `Össznézet · ${formatWeekRange(week.dates)} (${week.isoWeek}. hét)`
            }
            documentTitle="Össznézet"
            dateSwitcher={
                <>
                    <Button asChild variant="onBar" size="icon">
                        <Link
                            href={navigation.previous}
                            aria-label={`Előző ${unit}`}
                        >
                            <ChevronLeft aria-hidden="true" />
                        </Link>
                    </Button>
                    <Button asChild variant="onBar">
                        <Link href={navigation.today}>Ma</Link>
                    </Button>
                    <Button asChild variant="onBar" size="icon">
                        <Link
                            href={navigation.next}
                            aria-label={`Következő ${unit}`}
                        >
                            <ChevronRight aria-hidden="true" />
                        </Link>
                    </Button>
                </>
            }
            chip={
                <PendingNav
                    date={date}
                    pendingDays={pendingDays}
                    alert={pendingAlert}
                />
            }
            className="flex flex-col gap-6"
        >
            <div className="flex flex-wrap items-end gap-x-5 gap-y-4">
                <Tabs
                    id="nezet"
                    label="Nézet"
                    value={view}
                    onChange={setView}
                    items={[
                        { value: 'day', label: 'Napi nézet' },
                        { value: 'week', label: 'Heti nézet' },
                    ]}
                />
                <Field id="szuro-munkatars" label="Munkatárs">
                    <Select value={staffFilter} onValueChange={setStaffFilter}>
                        <SelectTrigger
                            id="szuro-munkatars"
                            className="w-52 bg-white text-[15px]"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Minden munkatárs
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
                {view === 'day' && (
                    <Field id="szuro-allapot" label="Állapot">
                        <Select
                            value={status}
                            onValueChange={(value) =>
                                setStatus(value as OverviewStatusFilter)
                            }
                        >
                            <SelectTrigger
                                id="szuro-allapot"
                                className="w-52 bg-white text-[15px]"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Minden állapot
                                </SelectItem>
                                {Object.entries(APPOINTMENT_STATUS_LABELS).map(
                                    ([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ),
                                )}
                            </SelectContent>
                        </Select>
                    </Field>
                )}
                <Button
                    variant={pendingOnly ? 'ink' : 'outline'}
                    aria-pressed={pendingOnly}
                    onClick={() => setStatus(pendingOnly ? 'all' : 'pending')}
                >
                    Csak függő kérelmek
                </Button>
            </div>

            <div
                role="tabpanel"
                id={panelId('nezet', view)}
                aria-labelledby={tabId('nezet', view)}
            >
                {view === 'day' ? (
                    <DayGrid
                        days={visibleDays}
                        now={localDate(now) === date ? now : null}
                        status={status}
                        openHref={
                            local
                                ? undefined
                                : (appointment) =>
                                      staffDay.url({
                                          query: {
                                              munkatars: appointment.staffId,
                                              datum: date,
                                          },
                                      })
                        }
                    />
                ) : (
                    <WeekTable
                        week={week}
                        staff={visibleStaff}
                        date={date}
                        pendingOnly={pendingOnly}
                    />
                )}
            </div>
        </AdminPage>
    );
}

// ---------------------------------------------------------------- Heti nézet

type Capacity = { booked: number; free: number; pending: number };

function sumCells(cells: WeekCapacityCell[]): Capacity {
    return cells.reduce(
        (sum, cell) => ({
            booked: sum.booked + cell.bookedMin,
            free: sum.free + cell.freeMin,
            pending: sum.pending + cell.pendingCount,
        }),
        { booked: 0, free: 0, pending: 0 },
    );
}

function WeekTable({
    week,
    staff,
    date,
    pendingOnly,
}: {
    week: OverviewProps['week'];
    staff: StaffMember[];
    date: IsoDate;
    pendingOnly: boolean;
}) {
    const cellsOf = (staffIds: number[], day?: IsoDate) =>
        week.cells.filter(
            (cell) =>
                staffIds.includes(cell.staffId) &&
                (day === undefined || cell.date === day),
        );
    const staffIds = staff.map((member) => member.id);
    const selected = (day: IsoDate) => day === date && 'bg-paper';

    return (
        <div className="flex flex-col gap-4">
            <p className="max-w-[80ch] text-[15px] text-mute">
                Percben. Foglalt: a vizitek ideje, a lemondott, elutasított és
                lejárt nélkül. Szabad: a munkaidőből (műszak, szünet nélkül) a
                foglalt után maradó idő.
            </p>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[56rem] border-collapse text-left">
                    <caption className="sr-only">
                        Heti kapacitás munkatársanként és naponként, percben
                    </caption>
                    <thead>
                        <tr className="border-b-2 border-ink">
                            <th
                                scope="col"
                                className="w-44 py-3 pr-3 align-bottom text-sm font-semibold text-mute"
                            >
                                Munkatárs
                            </th>
                            {week.dates.map((day, index) => (
                                <th
                                    key={day}
                                    scope="col"
                                    className={cn(
                                        'px-3 py-3 align-bottom',
                                        selected(day),
                                    )}
                                >
                                    <span className="block text-sm font-semibold text-mute">
                                        {upperFirst(
                                            WEEKDAY_LABELS[
                                                (index + 1) as IsoWeekday
                                            ],
                                        )}
                                    </span>
                                    <span className="font-mono text-lg font-extrabold">
                                        {Number(day.slice(8))}.
                                    </span>
                                </th>
                            ))}
                            <th
                                scope="col"
                                className="py-3 pl-3 align-bottom text-sm font-semibold text-mute"
                            >
                                Hét összesen
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {staff.map((member) => (
                            <tr
                                key={member.id}
                                className="border-b border-line"
                            >
                                <th
                                    scope="row"
                                    className="py-4 pr-3 text-left align-top text-[15px] font-semibold"
                                >
                                    {member.displayName}
                                </th>
                                {week.dates.map((day) => (
                                    <td
                                        key={day}
                                        className={cn(
                                            'px-3 py-4 align-top',
                                            selected(day),
                                        )}
                                    >
                                        <CapacityCell
                                            capacity={sumCells(
                                                cellsOf([member.id], day),
                                            )}
                                            pendingOnly={pendingOnly}
                                        />
                                    </td>
                                ))}
                                <td className="py-4 pl-3 align-top">
                                    <CapacityCell
                                        capacity={sumCells(
                                            cellsOf([member.id]),
                                        )}
                                        pendingOnly={pendingOnly}
                                    />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr className="border-t-2 border-ink">
                            <th
                                scope="row"
                                className="py-4 pr-3 text-left align-top text-[15px] font-semibold"
                            >
                                Rendelő összesen
                            </th>
                            {week.dates.map((day) => (
                                <td
                                    key={day}
                                    className={cn(
                                        'px-3 py-4 align-top',
                                        selected(day),
                                    )}
                                >
                                    <CapacityCell
                                        capacity={sumCells(
                                            cellsOf(staffIds, day),
                                        )}
                                        pendingOnly={pendingOnly}
                                    />
                                </td>
                            ))}
                            <td className="py-4 pl-3 align-top">
                                <CapacityCell
                                    capacity={sumCells(cellsOf(staffIds))}
                                    pendingOnly={pendingOnly}
                                />
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    );
}

/** Kapacitásszámláló: foglalt és szabad perc, arányjelző sáv, függő kérelmek száma. */
function CapacityCell({
    capacity,
    pendingOnly,
}: {
    capacity: Capacity;
    pendingOnly: boolean;
}) {
    const total = capacity.booked + capacity.free;

    if (total === 0) {
        return (
            <span className="text-mute">
                <span aria-hidden="true">–</span>
                <span className="sr-only">Nem rendel</span>
            </span>
        );
    }

    return (
        <div
            className={cn(
                'flex flex-col gap-1',
                pendingOnly && capacity.pending === 0 && 'opacity-35',
            )}
        >
            <p className="text-sm leading-snug text-mute">
                <Minutes
                    value={capacity.booked}
                    className="text-[17px] font-extrabold"
                />{' '}
                foglalt
            </p>
            <p className="text-sm leading-snug text-mute">
                <Minutes value={capacity.free} className="text-[15px]" /> szabad
            </p>
            <div
                aria-hidden="true"
                className="mt-1 flex h-1.5 max-w-24 overflow-hidden rounded-full bg-ground"
            >
                <span
                    className="bg-ink"
                    style={{ width: `${(capacity.booked / total) * 100}%` }}
                />
            </div>
            {capacity.pending > 0 && (
                <Pill tone="pending" className="mt-1 self-start">
                    {capacity.pending} függő
                </Pill>
            )}
        </div>
    );
}
