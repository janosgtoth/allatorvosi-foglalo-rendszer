<?php

namespace App\Domains\Availability;

use App\Domains\Catalog\ApprovalMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A foglalási szabályok (config clinic.booking): rács, horizont, előzetes határ.
 * A helyi nap és óra a config('clinic.timezone') szerint számít, az előzetes határ abszolút idő.
 */
class BookingRules
{
    public function gridMinutes(): int
    {
        return (int) config('clinic.booking.grid_minutes');
    }

    /** K1: a rácsnál rövidebb, a rács osztójaként megadott hossz a saját hosszával lép (5 → 5), minden más a ráccsal. */
    public function stepFor(int $durationMin): int
    {
        $grid = $this->gridMinutes();

        return $durationMin > 0 && $durationMin < $grid && $grid % $durationMin === 0 ? $durationMin : $grid;
    }

    /**
     * K2: a gazdi foglalási ablaka helyi naptári napokban, mindkét vég benne van.
     *
     * @return array{first: CarbonImmutable, last: CarbonImmutable} helyi éjfelek
     */
    public function publicHorizon(CarbonInterface $now): array
    {
        $today = $this->localDay($now);

        return ['first' => $today, 'last' => $today->addDays((int) config('clinic.booking.horizon_days'))];
    }

    /**
     * A gazdi csatornájának időszabályai: jövőbeli, horizonon belüli kezdés, és a jóváhagyási mód előzetes határa.
     *
     * @param  callable(CarbonImmutable): bool  $isClinicOpenDay  helyi éjfélre: nyitva van-e aznap a rendelő
     */
    public function acceptsPublicStart(CarbonImmutable $start, ApprovalMode $mode, CarbonInterface $now, callable $isClinicOpenDay): bool
    {
        if ($start->getTimestamp() <= $now->getTimestamp()) {
            return false;
        }

        $localStart = $start->setTimezone(config('clinic.timezone'));

        if ($localStart->startOfDay()->greaterThan($this->publicHorizon($now)['last'])) {
            return false;
        }

        if ($mode === ApprovalMode::Auto) {
            return $start->getTimestamp() >= $now->getTimestamp() + 60 * (int) config('clinic.booking.auto_lead_minutes');
        }

        return $this->beforeManualDeadline($localStart, $now, $isClinicOpenDay);
    }

    /** K3: a személyzet bármely jövőbeli kezdést foglalhat, horizont nélkül. */
    public function acceptsStaffStart(CarbonImmutable $start, CarbonInterface $now): bool
    {
        return $start->getTimestamp() >= $now->getTimestamp();
    }

    /**
     * K4: a határidő az utolsó előjegyzési munkanap a kezdés napja előtt, a kezdés helyi órájában, azt a percet is beleértve.
     *
     * @param  callable(CarbonImmutable): bool  $isClinicOpenDay
     */
    private function beforeManualDeadline(CarbonImmutable $localStart, CarbonInterface $now, callable $isClinicOpenDay): bool
    {
        $today = $this->localDay($now);
        $weekdays = (array) config('clinic.booking.manual_deadline_weekdays');

        for ($day = $localStart->startOfDay()->subDay(); $day->greaterThanOrEqualTo($today); $day = $day->subDay()) {
            if (in_array($day->dayOfWeekIso, $weekdays, true) && $isClinicOpenDay($day)) {
                $deadline = $day->setTime($localStart->hour, $localStart->minute);

                return $now->getTimestamp() < $deadline->addMinute()->getTimestamp();
            }
        }

        return false;
    }

    private function localDay(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(config('clinic.timezone'))->startOfDay();
    }
}
