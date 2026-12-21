<?php

namespace App\Domains\Schedule;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A munkatársi napi nézet (Naptar/Day) beosztásból származó sorai: műszak, szünet, belső sáv és szabad idő.
 * A vizitsorokat a hívó fésüli össze ezekkel, kezdés szerint.
 */
class StaffDayRows
{
    /** Ezek az állapotok nem foglalják az időt: a sáv szabad marad, és a helyük szabad időként látszik. */
    private const RELEASED = [AppointmentStatus::Cancelled, AppointmentStatus::Rejected, AppointmentStatus::Expired];

    /**
     * @param  Collection<int, Appointment>  $appointments  a munkatárs aznapi vizitjei
     * @return array{shift: ?array{startsAt: string, endsAt: string}, rows: list<array<string, mixed>>}
     */
    public function build(StaffDaySchedule $day, Collection $appointments): array
    {
        // Szabadság, zárás vagy műszak nélküli nap: nincs munkaidő, a vizitek (pl. rendezetlen ütközés) a hívótól jönnek.
        if ($day->working === []) {
            return ['shift' => null, 'rows' => []];
        }

        $occupied = $appointments
            ->reject(fn (Appointment $appointment): bool => in_array($appointment->status, self::RELEASED, true))
            ->map(fn (Appointment $appointment): Interval => new Interval($appointment->starts_at, $appointment->ends_at))
            ->all();

        // A szünet a műszakra vágva: a teljes rendelős szünetből csak a munkatársat érintő rész látszik.
        $breaks = [];
        foreach ($day->unavailable as ['kind' => $kind, 'interval' => $break]) {
            foreach ($day->shift as $shift) {
                if ($kind === ScheduleBlockKind::Break && $shift->overlaps($break->start, $break->end)) {
                    $breaks[] = new Interval($break->start->max($shift->start), $break->end->min($shift->end));
                }
            }
        }

        $rows = array_map(fn (Interval $break): array => self::row('break', $break), $breaks);

        foreach ($day->internalWindows as $window) {
            $rows[] = self::row('internal_window', $window['interval']) + [
                'label' => $window['label'],
                'free' => ! collect($occupied)->contains(fn (Interval $visit): bool => $window['interval']->overlaps($visit->start, $visit->end)),
            ];
        }

        foreach (self::subtract($day->working, [...array_column($day->internalWindows, 'interval'), ...$occupied]) as $free) {
            $rows[] = self::row('free', $free);
        }

        $spans = collect([...$day->working, ...$breaks]);

        return [
            'shift' => [
                'startsAt' => self::local($spans->min(fn (Interval $span): CarbonImmutable => $span->start)),
                'endsAt' => self::local($spans->max(fn (Interval $span): CarbonImmutable => $span->end)),
            ],
            'rows' => self::sortByStart($rows),
        ];
    }

    /**
     * @return array{kind: string, startsAt: string, endsAt: string}
     */
    private static function row(string $kind, Interval $interval): array
    {
        return ['kind' => $kind, 'startsAt' => self::local($interval->start), 'endsAt' => self::local($interval->end)];
    }

    private static function local(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(config('clinic.timezone'))->toIso8601String();
    }

    /**
     * Stabil rendezés a kezdés időpontja szerint (vizitsort is elfogad); egyező kezdésnél a korábban álló marad elöl.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function sortByStart(array $rows): array
    {
        return array_values(collect($rows)
            ->sortBy(fn (array $row): int => CarbonImmutable::parse($row['startsAt'] ?? $row['appointment']['startsAt'])->getTimestamp())
            ->all());
    }

    /**
     * @param  list<Interval>  $intervals
     * @param  list<Interval>  $cuts
     * @return list<Interval>
     */
    private static function subtract(array $intervals, array $cuts): array
    {
        foreach ($cuts as $cut) {
            $remaining = [];

            foreach ($intervals as $interval) {
                if ($interval->start < $cut->start) {
                    $remaining[] = new Interval($interval->start, $interval->end->min($cut->start));
                }

                if ($interval->end > $cut->end) {
                    $remaining[] = new Interval($interval->start->max($cut->end), $interval->end);
                }
            }

            $intervals = $remaining;
        }

        return $intervals;
    }
}
