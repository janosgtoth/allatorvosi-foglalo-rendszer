<?php

namespace App\Domains\WaitingRoom;

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\Species;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use RuntimeException;

/**
 * Jegykiadás: négykarakteres, kriptográfiailag véletlen kód, a helyi rendelési napon egyedi (a void jegyeké is).
 * Ütközéskor mentési pontban újrapróbál, így a hívó tranzakciója használható marad.
 */
class TicketIssuer
{
    public const MAX_ATTEMPTS = 20;

    public function __construct(private Randomizer $randomizer = new Randomizer) {}

    /**
     * A visszaigazolt foglalás jegye érkezés előtt. A 03 foglalási műveletei a saját tranzakciójukban hívják.
     * Ismételhető: ha a foglalásnak van élő jegye, azt adja. Jelzést nem küld, a reserved jegy nincs a listán.
     */
    public function reserveForAppointment(Appointment $appointment): Ticket
    {
        $liveTicket = fn (): ?Ticket => $appointment->tickets()
            ->whereIn('status', [TicketStatus::Reserved, TicketStatus::Waiting, TicketStatus::Called, TicketStatus::Serving])
            ->first();

        return $liveTicket() ?? $this->insertWithFreshCode([
            'appointment_id' => $appointment->id,
            'service_date' => $appointment->starts_at->setTimezone(config('clinic.timezone'))->toDateString(),
            'source' => TicketSource::Appointment,
            'status' => TicketStatus::Reserved,
            'arrived_at' => null,
        ], $liveTicket);
    }

    /**
     * Időpont nélkül érkező jegye (sorszámkiadó, QR). Azonos kérésazonosítóra ugyanazt a jegyet adja, új jegy nélkül;
     * az új jegyet a wasRecentlyCreated jelzi. Más napi jegy kulcsa nem ismétlés: a kulcs felszabadul, és új jegy készül.
     * A szünetet és a „Zárva” állapotot a hívó ellenőrzi.
     */
    public function issueWalkIn(TicketSource $source, ?string $requestKey = null, ?string $complaint = null, ?Species $species = null): Ticket
    {
        $today = CarbonImmutable::now(config('clinic.timezone'))->toDateString();
        $sameRequest = fn (): ?Ticket => $requestKey === null ? null : $this->walkInFor($requestKey);

        if ($requestKey !== null) {
            // A request_key egyedi index: a régi jegy kulcsát elengedjük, különben az új jegy beszúrása ütközne.
            Ticket::query()->where('request_key', $requestKey)->where('service_date', '<>', $today)->update(['request_key' => null]);
        }

        $ticket = $sameRequest() ?? $this->insertWithFreshCode([
            'service_date' => $today,
            'source' => $source,
            'status' => TicketStatus::Waiting,
            'arrived_at' => now(),
            'request_key' => $requestKey,
            'complaint' => $complaint,
            'species' => $species,
        ], $sameRequest);

        if ($ticket->wasRecentlyCreated) {
            WaitingRoomSignal::dispatch();
        }

        return $ticket;
    }

    /** A kérésazonosítóhoz tartozó mai jegy; más napi jegy sosem ismétlés. */
    public function walkInFor(string $requestKey): ?Ticket
    {
        return Ticket::query()
            ->where('request_key', $requestKey)
            ->where('service_date', CarbonImmutable::now(config('clinic.timezone'))->toDateString())
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  Closure(): ?Ticket  $existing  az egyidejű, azonos kérés jegye (ha az ütközést ez okozta)
     */
    private function insertWithFreshCode(array $attributes, Closure $existing): Ticket
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            try {
                // A beágyazott tranzakció mentési pont: az ütköző INSERT nem rontja el a hívó tranzakcióját.
                return DB::transaction(fn (): Ticket => Ticket::query()->create([
                    ...$attributes,
                    'code' => $this->randomizer->getBytesFromString(Ticket::CODE_ALPHABET, 4),
                ]));
            } catch (UniqueConstraintViolationException $exception) {
                if (($ticket = $existing()) !== null) {
                    return $ticket;
                }
            }
        }

        throw new RuntimeException('Nem sikerült szabad behívókódot találni '.self::MAX_ATTEMPTS.' próbálkozásból.', previous: $exception);
    }
}
