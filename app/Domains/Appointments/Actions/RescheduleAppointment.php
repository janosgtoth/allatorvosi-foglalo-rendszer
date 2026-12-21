<?php

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Actions\Concerns\RunsBookingTransaction;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Channel;
use App\Domains\Schedule\ScheduleLock;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Átfoglalás (MUSZAKI-TERV 4., 03 spec K5, E1): új idő, és ha más a munkatárs, új munkatárs; a szolgáltatás és az állapot
 * marad. A credential_version nő, így a régi érkezési link hatástalan; a visszaigazolt vizit régi jegye void lesz, és új
 * kódot kap. A várólista jelzését az AppointmentChanged hallgatója (SignalAppointmentChange) küldi a véglegesítés után.
 */
class RescheduleAppointment
{
    use RunsBookingTransaction;

    public function __construct(
        private BookableCatalog $catalog,
        private SlotFinder $slotFinder,
        private TicketIssuer $ticketIssuer,
    ) {}

    /**
     * @throws ValidationException 'appointment' kulccsal (érkezett gazdi, lezárt vizit), vagy a 02 assertBookable hibája
     * @throws SlotUnavailable
     */
    public function handle(Appointment $appointment, CarbonImmutable $startsAt, Staff $staff, User $actor): Appointment
    {
        return $this->bookingTransaction(fn (): Appointment => $this->reschedule($appointment, $startsAt, $staff, $actor));
    }

    private function reschedule(Appointment $appointment, CarbonImmutable $startsAt, Staff $staff, User $actor): Appointment
    {
        // A 02 közös zárolási sorrendje; a ScheduleLock a régi és az új munkatársat növekvő azonosító szerint zárolja.
        ScheduleLock::clinicShared();
        ScheduleLock::staff($appointment->staff_id, $staff->id);

        [$appointment, $ticket] = CancelAppointment::lockWithLiveTicket($appointment);

        if (! in_array($appointment->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
            throw ValidationException::withMessages(['appointment' => 'Ez a vizit már nem foglalható át.']);
        }

        if ($staff->id !== $appointment->staff_id) {
            $this->catalog->assertBookable($appointment->service, $staff, Channel::Staff);
        }

        // Az $ignore a még változatlan vizit: a saját régi ideje nem foglalt, a pillanatkép-hossz számít.
        $this->slotFinder->assertAvailable($appointment->service, $staff, $startsAt, Channel::Staff, ignore: $appointment);

        $previousStartsAt = $appointment->starts_at;
        $appointment->forceFill([
            'staff_id' => $staff->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes($appointment->duration_min),
            'revision' => $appointment->revision + 1,
            'credential_version' => $appointment->credential_version + 1,
        ])->save();

        if ($ticket !== null) {
            CancelAppointment::voidTicket($ticket, 'Átfoglalás');
        }

        if ($appointment->status === AppointmentStatus::Confirmed) {
            $this->ticketIssuer->reserveForAppointment($appointment);
        }

        Log::info('appointment.rescheduled', [
            'appointment_id' => $appointment->id,
            'staff_id' => $staff->id,
            'service_id' => $appointment->service_id,
            'actor_user_id' => $actor->id,
        ]);

        event(new AppointmentChanged($appointment, AppointmentChange::Rescheduled, previousStartsAt: $previousStartsAt));

        return $appointment;
    }
}
