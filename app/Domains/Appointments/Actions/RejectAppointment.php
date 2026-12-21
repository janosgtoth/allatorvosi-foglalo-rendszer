<?php

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Actions\Concerns\RunsBookingTransaction;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Függő kérelem elutasítása (MUSZAKI-TERV 4.): pending → rejected, jegy nélkül, AppointmentChanged(Rejected).
 * A felszabaduló hely azonnal foglalható, mert a SlotFinder nem gyorsítótáraz.
 */
class RejectAppointment
{
    use RunsBookingTransaction;

    /**
     * @throws ValidationException már elbírált kérelem
     * @throws SlotUnavailable lejárt a zárra várás
     */
    public function handle(Appointment $appointment, User $actor): Appointment
    {
        return $this->bookingTransaction(function () use ($appointment, $actor): Appointment {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if ($locked->status !== AppointmentStatus::Pending) {
                throw ValidationException::withMessages(['appointment' => 'Ezt a kérelmet már elbírálták.']);
            }

            $locked->status = AppointmentStatus::Rejected;
            $locked->revision++;
            $locked->save();

            Log::info('appointment.rejected', [
                'appointment_id' => $locked->id,
                'staff_id' => $locked->staff_id,
                'service_id' => $locked->service_id,
                'actor_user_id' => $actor->id,
            ]);

            event(new AppointmentChanged($locked, AppointmentChange::Rejected));

            return $locked;
        });
    }
}
