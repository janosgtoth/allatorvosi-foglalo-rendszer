<?php

namespace App\Domains\Schedule;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A rendelő nyitva van-e, és mikor vált (K4): csak a nyitvatartás, az eltérő nyitvatartással és a zárással együtt;
 * a műszak nem számít. A sorszámkiadó „Zárva” állapota (ATVETEL 05) erre épül.
 */
class ClinicHours
{
    public function __construct(private DayScheduleResolver $resolver) {}

    public function isOpenAt(CarbonInterface $at): bool
    {
        return collect($this->openIntervals($at, 0))->contains(
            fn (Interval $interval): bool => $interval->start->lessThanOrEqualTo($at) && $at->lessThan($interval->end),
        );
    }

    /** A következő nyitás az $at után, legfeljebb $maxDays napra előre; nyitvatartás nélkül null. */
    public function nextOpeningAfter(CarbonInterface $at, int $maxDays = 14): ?CarbonImmutable
    {
        return collect($this->openIntervals($at, $maxDays))
            ->first(fn (Interval $interval): bool => $interval->start->greaterThan($at))
            ?->start;
    }

    /** A következő nyitás vagy zárás az $at után, amikor a tablet állapotot vált. */
    public function nextChangeAfter(CarbonInterface $at, int $maxDays = 14): ?CarbonImmutable
    {
        return collect($this->openIntervals($at, $maxDays))
            ->flatMap(fn (Interval $interval): array => [$interval->start, $interval->end])
            ->first(fn (CarbonImmutable $change): bool => $change->greaterThan($at));
    }

    /**
     * A nyitott időszakok az $at helyi napjától $maxDays napig; az éjfélen átnyúló szomszédokat egyesíti, hogy ne legyen ál-váltás.
     *
     * @return list<Interval>
     */
    private function openIntervals(CarbonInterface $at, int $maxDays): array
    {
        $today = CarbonImmutable::instance($at)->setTimezone(config('clinic.timezone'));
        $merged = [];

        foreach ($this->resolver->clinicOpening($today, $today->addDays($maxDays)) as $intervals) {
            foreach ($intervals as $interval) {
                $last = array_key_last($merged);

                if ($last !== null && $merged[$last]->end->equalTo($interval->start)) {
                    $merged[$last] = new Interval($merged[$last]->start, $interval->end);
                } else {
                    $merged[] = $interval;
                }
            }
        }

        return $merged;
    }
}
