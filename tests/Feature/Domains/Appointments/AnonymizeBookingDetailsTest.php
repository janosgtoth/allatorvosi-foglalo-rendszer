<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/**
 * Vizit kitalált foglalási adatokkal és (ha kell) a jegyével. A $closedAt a lezárás helyi ideje (updated_at).
 */
function anonymizableVisit(AppointmentStatus $status, string $startsAt = '2027-01-13 16:00', ?TicketStatus $ticket = null, ?string $closedAt = null, ?Staff $staff = null): Appointment
{
    test()->travelTo(CarbonImmutable::parse($closedAt ?? '2027-01-01 10:00', 'Europe/Budapest'));

    $appointment = Appointment::factory()->for($staff ?? Staff::factory())->at($startsAt)->create(['status' => $status]);
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Minta Márta',
        'pet_name' => 'Bodri',
        'email' => 'minta.marta@example.test',
        'optional_note' => 'Sántít a bal hátsó lábán.',
    ]);

    if ($ticket !== null) {
        Ticket::factory()->reserved()->create([
            'appointment_id' => $appointment->id,
            'service_date' => CarbonImmutable::parse($startsAt)->toDateString(),
            'status' => $ticket,
            'arrived_at' => $ticket === TicketStatus::Reserved ? null : now(),
            'assigned_staff_id' => in_array($ticket, [TicketStatus::Called, TicketStatus::Serving, TicketStatus::Done]) ? $appointment->staff_id : null,
            'void_reason' => $ticket === TicketStatus::Void ? 'Nap végén nyitva maradt' : null,
        ]);
    }

    return $appointment;
}

function runAnonymizeAt(string $local): void
{
    test()->travelTo(CarbonImmutable::parse($local, 'Europe/Budapest'));
    test()->artisan('foglalo:anonymize')->assertSuccessful();
}

function isAnonymized(Appointment $appointment): bool
{
    return $appointment->details()->value('anonymized_at') !== null;
}

it('a nap behívott, ellátás alatti és várakozó vizitje napközben megmarad, a vizit napjának éjszakáján anonimizálódik', function () {
    $visits = collect([TicketStatus::Called, TicketStatus::Serving, TicketStatus::Waiting])
        ->map(fn (TicketStatus $ticket) => anonymizableVisit(AppointmentStatus::Confirmed, ticket: $ticket));

    runAnonymizeAt('2027-01-13 19:00');
    expect($visits->filter(isAnonymized(...)))->toBeEmpty();

    runAnonymizeAt('2027-01-14 02:00');
    expect($visits->reject(isAnonymized(...)))->toBeEmpty();
});

it('a lezajlott vagy lezáratlanul maradt vizit a vizit napjának éjszakáján anonimizálódik', function (AppointmentStatus $status, TicketStatus $ticket) {
    $visit = anonymizableVisit($status, ticket: $ticket);

    runAnonymizeAt('2027-01-13 23:00');
    expect(isAnonymized($visit))->toBeFalse();

    runAnonymizeAt('2027-01-14 02:00');
    expect(isAnonymized($visit))->toBeTrue();
})->with([
    'ellátott' => [AppointmentStatus::Completed, TicketStatus::Done],
    'nem jelent meg' => [AppointmentStatus::NoShow, TicketStatus::Void],
    'lezáratlan múltbeli' => [AppointmentStatus::Confirmed, TicketStatus::Reserved],
    'nap végén lezárt' => [AppointmentStatus::Confirmed, TicketStatus::Void],
]);

it('a lemondott, elutasított és lejárt foglalás a lezárását követő éjszakán anonimizálódik, nem a vizit napja után', function (AppointmentStatus $status) {
    $visit = anonymizableVisit($status, startsAt: '2027-01-20 16:00', closedAt: '2027-01-10 14:00');

    runAnonymizeAt('2027-01-10 23:00');
    expect(isAnonymized($visit))->toBeFalse();

    runAnonymizeAt('2027-01-11 02:00');
    expect(isAnonymized($visit))->toBeTrue();
})->with([
    'lemondott' => AppointmentStatus::Cancelled,
    'elutasított' => AppointmentStatus::Rejected,
    'lejárt' => AppointmentStatus::Expired,
]);

it('a függő kérelmet és a jövőbeli visszaigazolt vizitet nem anonimizálja', function () {
    $pending = anonymizableVisit(AppointmentStatus::Pending);
    $future = anonymizableVisit(AppointmentStatus::Confirmed, startsAt: '2027-01-20 16:00', ticket: TicketStatus::Reserved);

    runAnonymizeAt('2027-01-14 02:00');
    expect(isAnonymized($pending))->toBeFalse()
        ->and(isAnonymized($future))->toBeFalse();

    runAnonymizeAt('2027-02-01 02:00');
    expect(isAnonymized($pending))->toBeFalse();
});

it('csak a nevet, a kisállatnevet és az e-mailt törli, a vizitet nem írja, ismételve 0 sort érint, és nevet nem naplóz', function () {
    $visit = anonymizableVisit(AppointmentStatus::Completed, ticket: TicketStatus::Done);
    $before = $visit->fresh();
    Log::spy();

    runAnonymizeAt('2027-01-14 02:00');

    $details = BookingDetails::firstWhere('appointment_id', $visit->id);
    expect($details)
        ->owner_name->toBeNull()
        ->pet_name->toBeNull()
        ->email->toBeNull()
        ->species->value->toBe('dog')
        ->optional_note->toBe('Sántít a bal hátsó lábán.')
        ->anonymized_at->toIso8601String()->toBe('2027-01-14T01:00:00+00:00')
        ->and($visit->fresh())
        ->revision->toBe($before->revision)
        ->updated_at->toIso8601String()->toBe($before->updated_at->toIso8601String());

    test()->travelTo(CarbonImmutable::parse('2027-01-15 02:00', 'Europe/Budapest'));
    test()->artisan('foglalo:anonymize')->expectsOutput('Anonimizálva: 0 foglalás.')->assertSuccessful();
    expect($details->fresh()->anonymized_at->toIso8601String())->toBe('2027-01-14T01:00:00+00:00');

    Log::shouldHaveReceived('info')->with('Anonimizálva: 1 foglalás.')->once();
    Log::shouldHaveReceived('info')->with('Anonimizálva: 0 foglalás.')->once();
    Log::shouldNotHaveReceived('info', fn (string $message) => str_contains($message, 'Minta Márta')
        || str_contains($message, 'Bodri')
        || str_contains($message, 'minta.marta@example.test'));
});

it('a 00:30-kor (budapesti idő) lezárt foglalás nem aznap éjjel, hanem a következő éjszakán anonimizálódik', function () {
    $visit = anonymizableVisit(AppointmentStatus::Cancelled, startsAt: '2027-01-20 16:00', closedAt: '2027-01-11 00:30');

    runAnonymizeAt('2027-01-11 03:30');
    expect(isAnonymized($visit))->toBeFalse();

    runAnonymizeAt('2027-01-12 03:30');
    expect(isAnonymized($visit))->toBeTrue();
});

it('az éjszakai feladatok budapesti idő szerint, a percenkénti UTC-ben, átfedés nélkül és rövid zárlejárattal futnak', function (string $command, string $expression, string $timezone, int $lockMinutes) {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event) => str_ends_with((string) $event->command, $command));

    expect($events)->toHaveCount(1)
        ->and($events->first())
        ->expression->toBe($expression)
        ->timezone->toBe($timezone)
        ->withoutOverlapping->toBeTrue()
        ->expiresAt->toBe($lockMinutes);
})->with([
    'anonimizálás' => ['foglalo:anonymize', '30 3 * * *', 'Europe/Budapest', 60],
    'nap végi lezárás' => ['foglalo:varoterem-napzaras', '10 0 * * *', 'Europe/Budapest', 60],
    'függő kérelem lejárata' => ['foglalo:expire-pending', '* * * * *', 'UTC', 5],
]);

it('a napi nézet az anonimizált vizitnél a nevek és az e-mail helyén nullt ad', function () {
    $doctor = User::factory()->staff()->create();
    $staff = Staff::factory()->for($doctor)->create();
    anonymizableVisit(AppointmentStatus::Completed, ticket: TicketStatus::Done, staff: $staff);

    runAnonymizeAt('2027-01-14 02:00');

    $this->actingAs($doctor)->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertOk()
        ->assertDontSee('Minta Márta')
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.rows.0.appointment.details.ownerName', null)
            ->where('day.rows.0.appointment.details.petName', null)
            ->where('day.rows.0.appointment.details.email', null)
            ->where('day.rows.0.appointment.details.note', 'Sántít a bal hátsó lábán.'));
});
