<?php

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Actions\Concerns\RunsBookingTransaction;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentSource;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\BookingRequest;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\ApprovalMode;
use App\Domains\Catalog\BookableCatalog;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ScheduleLock;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\TicketIssuer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Új vizit írása (MUSZAKI-TERV 3.7–3.9). Az adatlap és a beküldési kulcs a zár előtt dől el; a tranzakcióban zárolás,
 * friss katalógus, verzióellenőrzés és ugyanaz a SlotFinder dönt, mint kereséskor. Ha mégis ütközés csúszna át, a
 * no_staff_overlap kényszer fogja meg, és SlotUnavailable lesz belőle. Külső tranzakcióban mentési pontként fut.
 */
class BookAppointment
{
    use RunsBookingTransaction;

    public function __construct(
        private BookableCatalog $catalog,
        private SlotFinder $slotFinder,
        private TicketIssuer $ticketIssuer,
    ) {}

    /**
     * @throws ValidationException hibás adatlap vagy nem foglalható szolgáltatás, illetve munkatárs
     * @throws SlotUnavailable
     */
    public function handle(BookingRequest $request): Appointment
    {
        $details = Validator::make($request->details, BookingDetails::rules($request->details, online: $request->channel === Channel::Public))->validate();
        $fingerprint = self::fingerprint($request, $details);

        if (($earlier = $this->earlierBooking($request->requestKey, $fingerprint)) !== null) {
            return $earlier;
        }

        try {
            return $this->bookingTransaction(fn (): Appointment => $this->book($request, $details, $fingerprint));
        } catch (SlotUnavailable|UniqueConstraintViolationException $failure) {
            // Párhuzamos ismétlés: a másik kérés közben ugyanezzel a kulccsal foglalt, ezért ez a kezdés már foglalt
            // (vagy a request_key egyedi indexe fogta meg). Ilyenkor az a vizit a válasz.
            return $this->earlierBooking($request->requestKey, $fingerprint) ?? throw $failure;
        }
    }

    /**
     * @param  array<string, mixed>  $details  az ellenőrzött adatlap
     */
    private function book(BookingRequest $request, array $details, string $fingerprint): Appointment
    {
        // A 02 közös zárolási sorrendje (ScheduleLock): előbb a megosztott rendelői zár, aztán a munkatárs sora.
        ScheduleLock::clinicShared();
        ScheduleLock::staff($request->staff->id);

        $service = Service::query()->findOrFail($request->service->id);
        $staff = Staff::query()->findOrFail($request->staff->id);
        $this->catalog->assertBookable($service, $staff, $request->channel);

        if (($request->expectedDurationMin !== null && $request->expectedDurationMin !== $service->duration_min)
            || ($request->expectedApprovalMode !== null && $request->expectedApprovalMode !== $service->approval_mode)) {
            throw SlotUnavailable::serviceChanged();
        }

        $this->slotFinder->assertAvailable($service, $staff, $request->startsAt, $request->channel, durationMin: $request->durationMin);
        $durationMin = $request->durationMin ?? $service->duration_min;

        $isPublic = $request->channel === Channel::Public;
        $pending = $isPublic && $service->approval_mode === ApprovalMode::Manual;

        $appointment = Appointment::create([
            'staff_id' => $staff->id,
            'service_id' => $service->id,
            'service_name' => $service->name,
            'duration_min' => $durationMin,
            'starts_at' => $request->startsAt,
            'ends_at' => $request->startsAt->addMinutes($durationMin),
            'status' => $pending ? AppointmentStatus::Pending : AppointmentStatus::Confirmed,
            'source' => $isPublic ? AppointmentSource::Online : AppointmentSource::Staff,
            'created_by' => $request->actor?->id,
            'request_key' => $request->requestKey,
            'request_fingerprint' => $fingerprint,
        ]);
        $appointment->details()->create($details);

        if (! $pending) {
            $this->ticketIssuer->reserveForAppointment($appointment);
        }

        Log::info('appointment.booked', [
            'appointment_id' => $appointment->id,
            'staff_id' => $staff->id,
            'service_id' => $service->id,
            'actor_user_id' => $request->actor?->id,
        ]);

        event(new AppointmentChanged($appointment, $pending ? AppointmentChange::Requested : AppointmentChange::Confirmed));

        return $appointment;
    }

    /**
     * A kulccsal már létrejött vizit: azonos törzsnél ez a válasz, eltérőnél SlotUnavailable.
     *
     * @phpstan-impure az adatbázist olvassa, két hívás között más kérés is írhatott
     */
    private function earlierBooking(string $requestKey, string $fingerprint): ?Appointment
    {
        $appointment = Appointment::query()->firstWhere('request_key', $requestKey);

        if ($appointment !== null && $appointment->request_fingerprint !== $fingerprint) {
            throw SlotUnavailable::keyReused();
        }

        return $appointment;
    }

    /**
     * A törzs SHA-256-ja: szolgáltatás, munkatárs, kezdés (UTC), csatorna és az adatlap kanonikus JSON-ja.
     *
     * @param  array<string, mixed>  $details
     */
    private static function fingerprint(BookingRequest $request, array $details): string
    {
        ksort($details);

        return hash('sha256', json_encode([
            $request->service->id,
            $request->staff->id,
            $request->startsAt->utc()->format('Y-m-d\TH:i:s\Z'),
            $request->channel->value,
            $details,
            // Csak az egyéni hossz kerül bele, így a korábbi kulcsok ujjlenyomata nem változik.
            ...($request->durationMin !== null ? [$request->durationMin] : []),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
