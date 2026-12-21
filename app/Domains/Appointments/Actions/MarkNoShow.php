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
 * „Nem jelent meg” (MUSZAKI-TERV 4.): confirmed → no_show, a tervezett végtől (K11). Az előjegyzett jegy void lesz.
 * Levél nem megy (K13): a RecordBookingMail a NoShow-ra nem ír sort.
 */
class MarkNoShow
{
    use RunsBookingTransaction;

    /**
     * @throws ValidationException 'appointment' kulccsal: megérkezett gazdi, nem visszaigazolt vizit, túl korai
     * @throws SlotUnavailable lejárt a zárra várás
     */
    public function handle(Appointment $appointment, User $actor): Appointment
    {
        return $this->bookingTransaction(function () use ($appointment, $actor): Appointment {
            [$appointment, $ticket] = CancelAppointment::lockWithLiveTicket($appointment);

            if ($appointment->status !== AppointmentStatus::Confirmed) {
                throw ValidationException::withMessages(['appointment' => 'A »Nem jelent meg« csak visszaigazolt vizitnél rögzíthető.']);
            }

            if (now()->lessThan($appointment->ends_at)) {
                throw ValidationException::withMessages(['appointment' => 'A »Nem jelent meg« a vizit tervezett végétől rögzíthető.']);
            }

            $appointment->forceFill([
                'status' => AppointmentStatus::NoShow,
                'revision' => $appointment->revision + 1,
            ])->save();

            if ($ticket !== null) {
                CancelAppointment::voidTicket($ticket, 'Nem jelent meg');
            }

            Log::info('appointment.no_show', ['appointment_id' => $appointment->id, 'actor_user_id' => $actor->id]);

            event(new AppointmentChanged($appointment, AppointmentChange::NoShow));

            return $appointment;
        });
    }
}
