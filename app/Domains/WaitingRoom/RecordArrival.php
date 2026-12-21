<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Az érkezés mindhárom úton: a foglalás jegye reserved → waiting, feltételes írással. A vizit nem változik.
 * Az AppointmentChanged(Arrived) a tranzakcióban megy el; a WaitingRoomSignal-t a SignalAppointmentChange hallgató indítja a véglegesítés után.
 */
final class RecordArrival
{
    /** Ezekben az állapotokban a gazdi már megérkezett: az ismételt jelzés ugyanazt adja vissza. */
    public const ARRIVED = [TicketStatus::Waiting, TicketStatus::Called, TicketStatus::Serving, TicketStatus::Done];

    /**
     * @return array{ticket: Ticket, justArrived: bool}
     *
     * @throws ValidationException 'arrival' kulccsal: túl korai, lezárult, nem érkeztethető
     */
    public function handle(Appointment $appointment, ArrivalChannel $channel): array
    {
        return DB::transaction(function () use ($appointment, $channel): array {
            $now = now();
            $appointment->refresh();
            $ticket = self::liveTicket($appointment);

            if ($ticket !== null && in_array($ticket->status, self::ARRIVED, true)) {
                return ['ticket' => $ticket, 'justArrived' => false];
            }

            if ($appointment->status !== AppointmentStatus::Confirmed || $ticket?->status !== TicketStatus::Reserved) {
                throw self::fail('Ez a foglalás nem érkeztethető.');
            }

            $this->assertTimely($appointment, $channel);

            $updated = Ticket::whereKey($ticket->id)
                ->where('status', TicketStatus::Reserved)
                ->update([
                    'status' => TicketStatus::Waiting,
                    'arrived_at' => $now->format('Y-m-d H:i:sP'),
                    'revision' => DB::raw('revision + 1'),
                ]);

            $ticket->refresh();

            if ($updated === 0) {
                // Párhuzamos jelzés nyert: ha az érkezett, ugyanazt adjuk vissza, különben (pl. közben lemondták) hiba.
                return in_array($ticket->status, self::ARRIVED, true)
                    ? ['ticket' => $ticket, 'justArrived' => false]
                    : throw self::fail('Ez a foglalás nem érkeztethető.');
            }

            event(new AppointmentChanged($appointment, AppointmentChange::Arrived));
            Log::info('arrival.recorded', ['appointment_id' => $appointment->id, 'channel' => $channel->value]);

            return ['ticket' => $ticket, 'justArrived' => true];
        });
    }

    /** A vizit élő (nem érvénytelenített) jegye, ha van. */
    public static function liveTicket(Appointment $appointment): ?Ticket
    {
        return $appointment->tickets()->where('status', '!=', TicketStatus::Void)->latest('id')->first();
    }

    private function assertTimely(Appointment $appointment, ArrivalChannel $channel): void
    {
        $now = now();

        if ($channel === ArrivalChannel::Staff) {
            $timezone = config('clinic.timezone');

            if ($now->setTimezone($timezone)->toDateString() !== $appointment->starts_at->setTimezone($timezone)->toDateString()) {
                throw self::fail('Érkeztetni csak a vizit napján lehet.');
            }

            return;
        }

        if ($now->lessThan(ArrivalWindow::opensAt($appointment))) {
            throw self::fail('Még korai jelezni az érkezést. Ettől jelezheti: '
                .ArrivalWindow::opensAt($appointment)->setTimezone(config('clinic.timezone'))->format('H:i').'.');
        }

        if (! ArrivalWindow::isOpen($appointment, $now)) {
            throw self::fail('Az érkezés jelzésének ideje lejárt.');
        }
    }

    private static function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['arrival' => $message]);
    }
}
