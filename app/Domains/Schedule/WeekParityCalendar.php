<?php

namespace App\Domains\Schedule;

use Carbon\CarbonImmutable;

/**
 * Egy helyi dátum hetének paritása a ClinicSettings módja szerint. ISO: a hétszám páratlan-e.
 * Rögzített: a horgonyhétfő hete páratlan, onnan hetente váltakozik, a horgony előtt is.
 * Sok napnál a hívó egyszer tölti be a beállítást, és átadja (DayScheduleResolver).
 */
class WeekParityCalendar
{
    public function parityOf(CarbonImmutable $localDate, ?ClinicSettings $settings = null): WeekParity
    {
        $settings ??= ClinicSettings::current();

        if ($settings->week_parity_mode === WeekParityMode::Anchored && $settings->week_parity_anchor !== null) {
            // A naptári napokat UTC-éjfélként vetjük össze, így az óraátállítás nem rövidíti a hetet.
            $monday = CarbonImmutable::parse($localDate->toDateString(), 'UTC')->subDays($localDate->dayOfWeekIso - 1);
            $anchor = CarbonImmutable::parse($settings->week_parity_anchor->toDateString(), 'UTC');
            $weeksFromAnchor = intdiv((int) round($anchor->diffInDays($monday)), 7);

            return $weeksFromAnchor % 2 === 0 ? WeekParity::Odd : WeekParity::Even;
        }

        return (int) $localDate->format('W') % 2 === 1 ? WeekParity::Odd : WeekParity::Even;
    }
}
