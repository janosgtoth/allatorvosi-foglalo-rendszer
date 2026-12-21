<?php

namespace App\Domains\Schedule;

use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;

/**
 * A munkatárs beosztás szerinti rendelője, a behívás célállomásának alapértéke (felhasználói döntés, 2026-12-16): a mai
 * heti műszakszabály rendelője (a heti váltást a páros/páratlan hetes szabály adja). Ha a beosztás nem ad rendelőt, az
 * orvos alapértelmezett rendelője.
 * shortcut: a dátum szerinti egyedi műszak (ShiftOverride) rendelőt nem visz; ha kell, a schedule_blocks kap room_id-t.
 */
final readonly class ScheduledRoom
{
    public function __construct(private WeekParityCalendar $parityCalendar) {}

    public function for(Staff $staff, CarbonImmutable $localNow): ?Room
    {
        return $this->currentRule($staff, $localNow)->room ?? $staff->defaultRoom;
    }

    /**
     * A mai rendelős műszakszabályok közül a most tartó, különben a ma következő, különben a ma utolsó.
     */
    public function currentRule(Staff $staff, CarbonImmutable $localNow): ?ShiftRule
    {
        $day = $localNow->startOfDay();
        $parity = $this->parityCalendar->parityOf($day);
        $time = $localNow->format('H:i:s');
        $rules = ShiftRule::with('room')
            ->where('staff_id', $staff->id)
            ->whereNotNull('room_id')
            ->orderBy('start_time')
            ->get()
            ->filter(fn (ShiftRule $rule): bool => $rule->appliesOn($day, $parity));

        return $rules->first(fn (ShiftRule $rule): bool => $time < $rule->end_time) ?? $rules->last();
    }
}
