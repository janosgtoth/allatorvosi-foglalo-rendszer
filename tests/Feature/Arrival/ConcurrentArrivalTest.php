<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;

// ATVETEL 04 · 4.: két valódi folyamat, két PostgreSQL-kapcsolat, közös rajtjel (runConcurrently), csak a foglalo_test-en.
// A RefreshDatabase tranzakcióját a gyerekek nem látnák, ezért DatabaseTruncation; a végén üres adatbázis.
uses(DatabaseTruncation::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 15:55', 'Europe/Budapest'));
    Event::fake([QueueChanged::class]);

    $this->appointment = Appointment::factory()->at('2027-01-13 16:00')->create(['duration_min' => 30]);
    BookingDetails::factory()->for($this->appointment)->create(['pet_name' => 'Bodri', 'email' => 'parhuzamos@example.test']);
    $this->ticket = Ticket::factory()->reserved()->for($this->appointment)->create(['code' => 'K7M4', 'service_date' => '2027-01-13']);
    $this->appointment->refresh();
    $this->ticket->refresh();
});

afterEach(function () {
    $this->truncateDatabaseTables();
});

/**
 * Egy érkezési POST a gyerekfolyamatban, az átirányítás követésével.
 * Az eredmény: a válasz állapota és a folyamatban elküldött Arrived események száma.
 *
 * @return Closure(): array{status: int, kind: string, arrivedEvents: int}
 */
function caArrive(Closure $post): Closure
{
    return function () use ($post): array {
        $arrivedEvents = 0;
        Event::listen(AppointmentChanged::class, function (AppointmentChanged $event) use (&$arrivedEvents) {
            $arrivedEvents += $event->change === AppointmentChange::Arrived ? 1 : 0;
        });

        $response = $post();

        return [
            'status' => $response->status(),
            'kind' => AssertableInertia::fromTestResponse($response)->toArray()['props']['state']['kind'],
            'arrivedEvents' => $arrivedEvents,
        ];
    };
}

function caEmail(Appointment $appointment): Closure
{
    return caArrive(fn () => test()->followingRedirects()->post(ArrivalLink::url($appointment)));
}

function caQr(): Closure
{
    return caArrive(fn () => test()->followingRedirects()->post(route('qr.arrival.store'), ['code' => 'K7M4', 'petName' => 'Bodri']));
}

it('két egyidejű érkezés ugyanarra a vizitre egy érkezést ad', function (string $first, string $second) {
    $tasks = ['email' => fn () => caEmail($this->appointment), 'qr' => fn () => caQr()];
    $revisionBefore = $this->ticket->revision;

    $results = runConcurrently($tasks[$first](), $tasks[$second]());

    $ticket = $this->ticket->fresh();
    expect(array_column($results, 'status'))->toBe([200, 200])
        ->and(array_column($results, 'kind'))->toBe(['arrived', 'arrived'])
        ->and(array_sum(array_column($results, 'arrivedEvents')))->toBe(1)
        ->and(Ticket::where('appointment_id', $this->appointment->id)->count())->toBe(1)
        ->and($ticket->status)->toBe(TicketStatus::Waiting)
        ->and($ticket->arrived_at)->not->toBeNull()
        ->and($ticket->revision)->toBe($revisionBefore + 1)
        ->and($this->appointment->fresh()->revision)->toBe($this->appointment->revision);
})->with([
    'két e-mailes link' => ['email', 'email'],
    'e-mailes link és QR' => ['email', 'qr'],
]);
