<?php

namespace App\Domains\Schedule;

use Carbon\CarbonImmutable;

/**
 * Egy munkatárs feloldott beosztása egy helyi napra (DayScheduleResolver). Minden lista kezdés szerint rendezett.
 */
readonly class StaffDaySchedule
{
    /**
     * @param  CarbonImmutable  $date  helyi éjfél
     * @param  list<Interval>  $opening  a rendelő nyitvatartása aznap (eltéréssel; zárás napján üres)
     * @param  list<Interval>  $shift  a munkatárs műszakja (az egyedi műszak felülírja a heti mintát; szabadság napján üres)
     * @param  list<Interval>  $working  nyitvatartás ∩ műszak − szünet, szabadság, zárás
     * @param  list<array{kind: ScheduleBlockKind, interval: Interval}>  $unavailable  zárás, szabadság, majd szünet sorrendben
     * @param  list<array{interval: Interval, targetCategoryId: ?int, targetServiceId: ?int, label: string}>  $internalWindows  közzétett belső sáv ∩ munkaidő, nem egyesítve
     * @param  list<Interval>  $publicWindows  közzétett online sáv ∩ munkaidő − belső sávok; inaktív vagy online nem látható munkatársnál üres
     */
    public function __construct(
        public int $staffId,
        public CarbonImmutable $date,
        public array $opening,
        public array $shift,
        public array $working,
        public array $unavailable,
        public array $internalWindows,
        public array $publicWindows,
    ) {}
}
