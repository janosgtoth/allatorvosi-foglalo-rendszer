<?php

namespace App\Domains\Appointments\Events;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Egy vizit állapotváltása. Szinkron, nem ShouldQueue, nem ShouldDispatchAfterCommit: a hallgatók a váltás tranzakciójában futnak.
 */
final class AppointmentChanged
{
    use Dispatchable;

    public function __construct(
        public Appointment $appointment,
        public AppointmentChange $change,
        public ?CarbonImmutable $previousStartsAt = null, // csak Rescheduled esetén
    ) {}
}
