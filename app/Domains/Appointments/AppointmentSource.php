<?php

namespace App\Domains\Appointments;

/**
 * A foglalási csatorna: szerveroldali adat, a gazdi nem állíthatja (TS AppointmentSource).
 */
enum AppointmentSource: string
{
    case Online = 'online';
    case Staff = 'staff';
}
