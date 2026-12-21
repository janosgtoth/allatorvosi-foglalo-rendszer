<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Nap végi lezárás (K2, ütemezve 00:10-kor): az előző napok nyitva maradt jegyei. A várakozó és a behívott jegy void lesz,
 * az ellátás alatti done, a kapcsolt visszaigazolt vizit completed (mint a TicketActions::finish). A reserved jegy marad.
 * Ugyanazok a feltételes írások, mint a TicketActions-ben, gazda nélkül. Ismételhető: a második futás 0.
 */
final class CloseServiceDay
{
    public const VOID_REASON = 'Nap végén nyitva maradt';

    /**
     * @return array{voided: list<int>, finished: list<int>}
     */
    public function run(CarbonImmutable $now): array
    {
        $closed = ['voided' => [], 'finished' => []];

        Ticket::query()
            ->where('service_date', '<', $now->setTimezone(config('clinic.timezone'))->toDateString())
            ->whereIn('status', [TicketStatus::Waiting, TicketStatus::Called, TicketStatus::Serving])
            ->orderBy('id')
            ->get(['id', 'status', 'appointment_id'])
            ->each(function (Ticket $ticket) use (&$closed): void {
                if ($ticket->status === TicketStatus::Serving) {
                    if ($this->finish($ticket)) {
                        $closed['finished'][] = $ticket->id;
                    }
                } elseif ($this->void($ticket)) {
                    $closed['voided'][] = $ticket->id;
                }
            });

        return $closed;
    }

    private function void(Ticket $ticket): bool
    {
        return Ticket::whereKey($ticket->id)
            ->whereIn('status', [TicketStatus::Waiting, TicketStatus::Called])
            ->update(['status' => TicketStatus::Void, 'void_reason' => self::VOID_REASON, 'revision' => DB::raw('revision + 1')]) === 1;
    }

    private function finish(Ticket $ticket): bool
    {
        return DB::transaction(function () use ($ticket): bool {
            // A vizit sora előbb zárolódik, mint a jegyé: ugyanaz a sorrend, mint a TicketActions::finish-ben.
            $appointment = $ticket->appointment_id ? Appointment::lockForUpdate()->find($ticket->appointment_id) : null;

            $updated = Ticket::whereKey($ticket->id)
                ->where('status', TicketStatus::Serving)
                ->update(['status' => TicketStatus::Done, 'revision' => DB::raw('revision + 1')]);

            // A nem visszaigazolt vizitet (pl. közben lemondták) nem írja felül; a jegy ettől még lezárul.
            if ($updated === 1 && $appointment?->status === AppointmentStatus::Confirmed) {
                $appointment->forceFill(['status' => AppointmentStatus::Completed, 'revision' => $appointment->revision + 1])->save();
                event(new AppointmentChanged($appointment, AppointmentChange::Completed));
            }

            return $updated === 1;
        });
    }
}
