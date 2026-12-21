<?php

namespace App\Domains\Notifications;

use App\Domains\Appointments\AppointmentChange;

/**
 * A foglalási levél fajtája a kimenőben.
 */
enum MailKind: string
{
    case RequestReceived = 'request_received';
    case Confirmation = 'confirmation';
    case Rejection = 'rejection';
    case Expiry = 'expiry';
    case Cancellation = 'cancellation';
    case Reschedule = 'reschedule';

    /** A vizitváltáshoz tartozó levél; az érkezés, a „Nem jelent meg” és az ellátás vége nem ad levelet. */
    public static function forChange(AppointmentChange $change): ?self
    {
        return match ($change) {
            AppointmentChange::Requested => self::RequestReceived,
            AppointmentChange::Confirmed => self::Confirmation,
            AppointmentChange::Rejected => self::Rejection,
            AppointmentChange::Expired => self::Expiry,
            AppointmentChange::Cancelled => self::Cancellation,
            AppointmentChange::Rescheduled => self::Reschedule,
            AppointmentChange::Arrived, AppointmentChange::NoShow, AppointmentChange::Completed => null,
        };
    }
}
