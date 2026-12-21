<?php

namespace App\Domains\WaitingRoom\Listeners;

use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\WaitingRoom\WaitingRoomSignal;

/**
 * A 03 és a 04 vizitváltásai (érkezés, lemondás, átfoglalás stb.) is frissítik a várólistát és a kijelzőt.
 */
final class SignalAppointmentChange
{
    public function handle(AppointmentChanged $event): void
    {
        WaitingRoomSignal::dispatch();
    }
}
