<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Appointments\Appointment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Az érkezési ablak egyetlen olvasója: a kezdés előtt N perctől (alap 10) a tervezett végéig, mindkét vég zárt.
 * Az e-mailes linkre és a QR-érkezésre vonatkozik; a személyzet ezen kívül is érkeztethet (RecordArrival).
 */
final class ArrivalWindow
{
    public static function opensBeforeMinutes(): int
    {
        return (int) config('clinic.arrival_opens_before_minutes', 10);
    }

    public static function opensAt(Appointment $appointment): CarbonImmutable
    {
        return $appointment->starts_at->subMinutes(self::opensBeforeMinutes());
    }

    public static function isOpen(Appointment $appointment, CarbonInterface $at): bool
    {
        return $at->greaterThanOrEqualTo(self::opensAt($appointment)) && $at->lessThanOrEqualTo($appointment->ends_at);
    }
}
