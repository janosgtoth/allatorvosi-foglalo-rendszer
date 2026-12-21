<?php

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Actions\Concerns\RunsBookingTransaction;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Lemondás (MUSZAKI-TERV 4.): pending vagy confirmed → cancelled. A credential_version nő, így a régi érkezési link
 * hatástalan; az előjegyzett jegy void lesz. Időt nem foglal, ezért elég a vizit és a jegy sorának zárolása.
 * A várólista jelzését az AppointmentChanged hallgatója (SignalAppointmentChange) küldi a véglegesítés után.
 * Actor nélkül a gazdi mond le az e-mailes linkkel (demó-visszajelzés 05): csak a kezdésig, és csak ha a link
 * credential_versionje a zár alatt is az aktuális (közben nem foglalták át).
 */
class CancelAppointment
{
    use RunsBookingTransaction;

    /**
     * @param  User|null  $actor  null: a gazdi az e-mailes linkkel, a $appointment a link által érvényesített példány
     *
     * @throws ValidationException 'appointment' kulccsal: megérkezett gazdi, lezárt vizit, gazdinál elkezdett vagy átfoglalt vizit
     * @throws SlotUnavailable lejárt a zárra várás
     */
    public function handle(Appointment $appointment, ?User $actor): Appointment
    {
        return $this->bookingTransaction(function () use ($appointment, $actor): Appointment {
            $linkVersion = $appointment->credential_version;
            [$appointment, $ticket] = self::lockWithLiveTicket($appointment);

            if (! in_array($appointment->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
                throw ValidationException::withMessages(['appointment' => 'Ez a vizit már nem mondható le.']);
            }

            if ($actor === null && ($appointment->credential_version !== $linkVersion || ! now()->lessThan($appointment->starts_at))) {
                throw ValidationException::withMessages(['appointment' => 'Ez a vizit már nem mondható le.']);
            }

            $appointment->forceFill([
                'status' => AppointmentStatus::Cancelled,
                'revision' => $appointment->revision + 1,
                'credential_version' => $appointment->credential_version + 1,
            ])->save();

            if ($ticket !== null) {
                self::voidTicket($ticket, 'Lemondás');
            }

            Log::info('appointment.cancelled', [
                'appointment_id' => $appointment->id,
                'actor_user_id' => $actor?->id,
                'source' => $actor === null ? 'owner_email_link' : 'staff',
            ]);

            event(new AppointmentChanged($appointment, AppointmentChange::Cancelled));

            return $appointment;
        });
    }

    /**
     * Zárolja a vizitet és az élő jegyét; a párhuzamos érkezés (RecordArrival) így előttünk vagy utánunk fut.
     * Megérkezett gazdinál (a jegy már nem reserved) megáll.
     *
     * @return array{0: Appointment, 1: Ticket|null}
     *
     * @throws ValidationException
     */
    public static function lockWithLiveTicket(Appointment $appointment): array
    {
        $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
        $ticket = $appointment->tickets()
            ->whereIn('status', [TicketStatus::Reserved, TicketStatus::Waiting, TicketStatus::Called, TicketStatus::Serving])
            ->lockForUpdate()
            ->first();

        if ($ticket !== null && $ticket->status !== TicketStatus::Reserved) {
            throw ValidationException::withMessages(['appointment' => 'A gazdi már megérkezett. Előbb rendezze a jegyét a várólistán.']);
        }

        return [$appointment, $ticket];
    }

    public static function voidTicket(Ticket $ticket, string $reason): void
    {
        Ticket::whereKey($ticket->id)->update(['status' => TicketStatus::Void, 'void_reason' => $reason, 'revision' => DB::raw('revision + 1')]);
    }
}
