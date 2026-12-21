<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Staff\Capability;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A jegy műveletei a várólistáról (MUSZAKI-TERV 4.). Minden váltás egyetlen feltételes UPDATE (várt állapot, és behívott vagy
 * ellátás alatti jegynél a behívó munkatárs, kivéve az admint); ha 0 sort érint, semmi nem változik, a hiba magyar.
 * Siker után a véglegesítéskor WaitingRoomSignal.
 */
final class TicketActions
{
    /** A hívássorszám saját advisory zára (nem azonos a ScheduleLock::CLINIC_KEY-jel): a sorszám és a called_at együtt nő. */
    public const CALL_SEQUENCE_LOCK = 202612150503;

    public function call(Ticket $ticket, User $user, ?string $destination): void
    {
        // A hívás gazdája munkatársi profil (tickets.assigned_staff_id, call_events.staff_id): a profil nélküli admin
        // ezért az első behíváskor nem foglalható (inaktív) profilt kap; a „Rendel is” jelölő később ezt kapcsolja be.
        if ($user->staff === null && $user->hasPermissionTo(Capability::AppointmentsManageAny)) {
            $user->setRelation('staff', $user->staff()->createOrFirst([], ['display_name' => $user->name, 'active' => false]));
        }

        $staffId = $user->staff->id ?? throw ValidationException::withMessages(['ticket' => 'Behíváshoz munkatársi profil szükséges.']);
        $destination = trim((string) $destination) ?: null;

        DB::transaction(function () use ($ticket, $user, $staffId, $destination): void {
            $this->transition($ticket, $user, [TicketStatus::Waiting], [
                'status' => TicketStatus::Called,
                'assigned_staff_id' => $staffId,
            ], 'Ez a jegy már nem vár.', todayOnly: true);
            $this->recordCall($ticket, CallKind::Call, $staffId, $destination);
        });
    }

    /** Ugyanaz a kód kerül előre a kijelzőn, ugyanazzal a célállomással (KOVETELMENYEK 5.). */
    public function repeat(Ticket $ticket, User $user): void
    {
        DB::transaction(function () use ($ticket, $user): void {
            $this->transition($ticket, $user, [TicketStatus::Called], [], 'Csak behívott jegy hívható újra.');
            $ticket->refresh();
            $this->recordCall(
                $ticket,
                CallKind::Repeat,
                $user->staff->id ?? (int) $ticket->assigned_staff_id,
                $ticket->callEvents()->orderByDesc('sequence')->value('destination'),
            );
        });
    }

    /** A hívás a kijelzőről azonnal eltűnik; az érkezési idő marad. */
    public function requeue(Ticket $ticket, User $user): void
    {
        DB::transaction(fn () => $this->transition($ticket, $user, [TicketStatus::Called], [
            'status' => TicketStatus::Waiting,
            'assigned_staff_id' => null,
        ], 'Csak behívott jegy tehető vissza a sorba.'));
    }

    public function start(Ticket $ticket, User $user): void
    {
        DB::transaction(fn () => $this->transition($ticket, $user, [TicketStatus::Called], [
            'status' => TicketStatus::Serving,
        ], 'Csak behívott jegynél kezdhető el az ellátás.'));
    }

    /** A kapcsolt vizit a vizitváltás közös szabálya szerint completed lesz, ugyanabban a tranzakcióban. */
    public function finish(Ticket $ticket, User $user): void
    {
        DB::transaction(function () use ($ticket, $user): void {
            // A vizit sora előbb zárolódik, mint a jegyé: ugyanaz a sorrend, mint a lemondásnál (nincs holtpont).
            $appointment = $ticket->appointment_id ? Appointment::lockForUpdate()->find($ticket->appointment_id) : null;

            $this->transition($ticket, $user, [TicketStatus::Serving], [
                'status' => TicketStatus::Done,
            ], 'Csak ellátás alatt lévő jegynél zárható le az ellátás.', signal: $appointment === null);

            if ($appointment === null) {
                return;
            }

            if ($appointment->status !== AppointmentStatus::Confirmed) {
                throw ValidationException::withMessages(['appointment' => 'A vizit már nem visszaigazolt, ezért nem zárható le.']);
            }

            $appointment->forceFill(['status' => AppointmentStatus::Completed, 'revision' => $appointment->revision + 1])->save();
            event(new AppointmentChanged($appointment, AppointmentChange::Completed));
        });
    }

    /** A kapcsolt foglalás confirmed marad, a sorsáról a személyzet dönt (ATVETEL 04). */
    public function void(Ticket $ticket, User $user, string $reason): void
    {
        DB::transaction(fn () => $this->transition($ticket, $user, [TicketStatus::Waiting, TicketStatus::Called], [
            'status' => TicketStatus::Void,
            'void_reason' => $reason,
        ], 'Csak várakozó vagy behívott jegy érvényteleníthető.'));
    }

    /**
     * Feltételes írás: a várakozó jegyet bárki kezelheti, a behívottat vagy ellátás alattit csak a behívó munkatárs és az admin.
     *
     * @param  list<TicketStatus>  $from
     * @param  array<string, mixed>  $values
     * @param  bool  $signal  false, ha a hívó AppointmentChanged-et küld: annak hallgatója jelez (egy változásra egy jelzés).
     */
    private function transition(Ticket $ticket, User $user, array $from, array $values, string $message, bool $todayOnly = false, bool $signal = true): void
    {
        $staffId = $user->staff?->id;
        $isAdmin = $user->hasPermissionTo(Capability::AppointmentsManageAny);
        $today = CarbonImmutable::now(config('clinic.timezone'))->toDateString();

        $updated = Ticket::whereKey($ticket->id)
            ->whereIn('status', $from)
            ->when($todayOnly, fn (Builder $query) => $query->where('service_date', $today))
            ->unless($isAdmin, fn (Builder $query) => $query->where(fn (Builder $owner) => $owner
                ->where('status', TicketStatus::Waiting)
                ->when($staffId !== null, fn (Builder $own) => $own->orWhere('assigned_staff_id', $staffId))))
            ->update([...$values, 'revision' => DB::raw('revision + 1')]);

        if ($updated === 0) {
            $current = Ticket::findOrFail($ticket->id);

            throw ValidationException::withMessages(['ticket' => match (true) {
                $todayOnly && $current->service_date->toDateString() !== $today => 'Csak a mai jegy hívható be.',
                in_array($current->status, [TicketStatus::Called, TicketStatus::Serving], true)
                    && ! $isAdmin && $current->assigned_staff_id !== $staffId => 'Ezt a jegyet közben más munkatárs hívta be.',
                $current->status === TicketStatus::Done => 'Ez a jegy már lezárult.',
                $current->status === TicketStatus::Void => 'Ez a jegy érvénytelenítve van.',
                default => $message,
            }]);
        }

        if ($signal) {
            WaitingRoomSignal::dispatch();
        }
    }

    /** A sorszám a saját zár alatt max + 1, a called_at a zár megszerzése utáni pillanat. */
    private function recordCall(Ticket $ticket, CallKind $kind, int $staffId, ?string $destination): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?)', [self::CALL_SEQUENCE_LOCK]);

        CallEvent::create([
            'ticket_id' => $ticket->id,
            'sequence' => (int) CallEvent::max('sequence') + 1,
            'kind' => $kind,
            'staff_id' => $staffId,
            'destination' => $destination,
            'called_at' => now(),
        ]);
    }
}
