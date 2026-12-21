<?php

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Döntés nélküli kérelem lejárata a kezdéskor (KOVETELMENYEK 4., K7): pending → expired, AppointmentChanged(Expired).
 * Időt nem foglal, ezért elég a vizit sorának zárolása (ScheduleLock nem kell). A levelet a RecordBookingMail veszi fel.
 */
class ExpireAppointment
{
    /**
     * @throws ValidationException már elbírált vagy még el nem kezdődött kérelem
     */
    public function handle(Appointment $appointment): Appointment
    {
        return DB::transaction(function () use ($appointment): Appointment {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if ($locked->status !== AppointmentStatus::Pending) {
                throw ValidationException::withMessages(['appointment' => 'Ezt a kérelmet már elbírálták.']);
            }

            if ($locked->starts_at > now()) {
                throw ValidationException::withMessages(['appointment' => 'A kérelem a kezdésig még elbírálható.']);
            }

            $locked->status = AppointmentStatus::Expired;
            $locked->revision++;
            $locked->save();

            event(new AppointmentChanged($locked, AppointmentChange::Expired));

            return $locked;
        });
    }
}
