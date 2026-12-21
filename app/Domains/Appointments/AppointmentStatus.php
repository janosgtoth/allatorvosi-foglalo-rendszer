<?php

namespace App\Domains\Appointments;

/**
 * A foglalás állapota (MUSZAKI-TERV 4.). Értékek: a TS AppointmentStatus párja; a feliratok csak a TS APPOINTMENT_STATUS_LABELS-ben vannak.
 */
enum AppointmentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    case Completed = 'completed';
}
