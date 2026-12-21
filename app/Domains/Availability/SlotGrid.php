<?php

namespace App\Domains\Availability;

use App\Domains\Schedule\Interval;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A kezdési rács tiszta számítása: sávok − foglalt idő, a helyi éjféltől számolt lépésekkel.
 */
class SlotGrid
{
    /**
     * Egy listán belül az érintkező vagy átfedő sávok egyesülnek; a különböző szabályú sávokat a hívó külön hívásban adja át.
     * A vizitnek teljes hosszában egyetlen szabad szakaszba kell férnie.
     *
     * @param  list<Interval>  $windows
     * @param  list<Interval>  $busy
     * @return list<CarbonImmutable> növekvő, ismétlődés nélkül, helyi időzónában
     */
    public static function starts(array $windows, array $busy, int $durationMin, int $stepMinutes): array
    {
        // A nem pozitív lépés (hibás BOOKING_GRID_MINUTES) végtelen ciklust okozna.
        if ($stepMinutes <= 0) {
            throw new InvalidArgumentException("A kezdési rács lépése pozitív egész perc legyen (BOOKING_GRID_MINUTES), kapott: {$stepMinutes}.");
        }

        $timezone = config('clinic.timezone');
        $starts = [];

        foreach (self::subtract(self::merge($windows), self::merge($busy)) as [$from, $to]) {
            $local = $from->setTimezone($timezone);
            $midnight = $local->startOfDay();
            $minuteOfDay = (int) ceil(($local->hour * 60 + $local->minute + $local->second / 60) / $stepMinutes) * $stepMinutes;

            // A rács helyi falióraidő: a kezdést a helyi éjfélből képezzük, nem az előzőhöz adott percekből.
            for (; ; $minuteOfDay += $stepMinutes) {
                $start = $midnight->setTime(0, $minuteOfDay);

                if ($start->addMinutes($durationMin)->greaterThan($to)) {
                    break;
                }

                $starts[] = $start;
            }
        }

        return $starts;
    }

    /**
     * @param  list<Interval>  $intervals
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> kezdés szerint rendezve, diszjunkt
     */
    private static function merge(array $intervals): array
    {
        usort($intervals, fn (Interval $a, Interval $b): int => $a->start->getTimestamp() <=> $b->start->getTimestamp());
        $merged = [];

        foreach ($intervals as $interval) {
            $last = array_key_last($merged);

            if ($last !== null && $interval->start->lessThanOrEqualTo($merged[$last][1])) {
                $merged[$last][1] = $interval->end->max($merged[$last][1]);
            } else {
                $merged[] = [$interval->start, $interval->end];
            }
        }

        return $merged;
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $windows
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $busy
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private static function subtract(array $windows, array $busy): array
    {
        $free = [];

        foreach ($windows as [$from, $to]) {
            $cursor = $from;

            foreach ($busy as [$busyFrom, $busyTo]) {
                if ($busyTo->lessThanOrEqualTo($cursor) || $busyFrom->greaterThanOrEqualTo($to)) {
                    continue;
                }

                if ($busyFrom->greaterThan($cursor)) {
                    $free[] = [$cursor, $busyFrom];
                }

                $cursor = $cursor->max($busyTo);
            }

            if ($cursor->lessThan($to)) {
                $free[] = [$cursor, $to];
            }
        }

        return $free;
    }
}
