<?php

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Actions\Concerns\RunsBookingTransaction;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Schedule\ScheduleLock;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Függő kérelem elfogadása (MUSZAKI-TERV 4.): pending → confirmed, jegy és AppointmentChanged(Confirmed).
 * A kezdésig fogadható el (K7), a 60 perces online határ itt nem számít. Nincs újabb SlotFinder-ellenőrzés: a függő
 * kérelem végig foglalja a helyét (no_staff_overlap), a beosztás változását pedig a 02 ScheduleChange ütközésvizsgálata kezeli.
 */
class ApproveAppointment
{
    use RunsBookingTransaction;

    public function __construct(private TicketIssuer $ticketIssuer) {}

    /**
     * @throws ValidationException már elbírált vagy lejárt kérelem
     * @throws SlotUnavailable lejárt a zárra várás
     */
    public function handle(Appointment $appointment, User $actor): Appointment
    {
        return $this->bookingTransaction(function () use ($appointment, $actor): Appointment {
            ScheduleLock::clinicShared();
            ScheduleLock::staff($appointment->staff_id);
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if ($locked->status !== AppointmentStatus::Pending) {
                throw ValidationException::withMessages(['appointment' => 'Ezt a kérelmet már elbírálták.']);
            }

            if ($locked->starts_at <= now()) {
                throw ValidationException::withMessages(['appointment' => 'A kérelem lejárt, már nem fogadható el.']);
            }

            $locked->status = AppointmentStatus::Confirmed;
            $locked->revision++;
            $locked->save();
            $this->ticketIssuer->reserveForAppointment($locked);

            Log::info('appointment.approved', [
                'appointment_id' => $locked->id,
                'staff_id' => $locked->staff_id,
                'service_id' => $locked->service_id,
                'actor_user_id' => $actor->id,
            ]);

            event(new AppointmentChanged($locked, AppointmentChange::Confirmed));

            return $locked;
        });
    }
}
