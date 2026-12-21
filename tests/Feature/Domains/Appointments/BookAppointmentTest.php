<?php

use App\Domains\Appointments\Actions\BookAppointment;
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
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    Event::fake([AppointmentChanged::class]);
    $this->day = Atvetel03Day::create();
});

/** @return array<string, mixed> kitalált adatlap, új állat */
function baDetails(array $overrides = []): array
{
    return [
        'owner_name' => 'Kitalált Kornélia',
        'pet_name' => 'Pöttyös',
        'returning' => false,
        'species' => 'dog',
        'email' => 'kitalalt.kornelia@example.test',
        ...$overrides,
    ];
}

/**
 * Foglalás az ATVETEL 03 napján, alapból A-nál, nyilvános csatornán, új kulccsal.
 *
 * @param  array<string, mixed>  $arguments  a BookingRequest nevesített argumentumai
 */
function baBook(Service $service, string $localTime, array $arguments = []): Appointment
{
    return app(BookAppointment::class)->handle(new BookingRequest(...[
        'service' => $service,
        'staff' => test()->day->staffA,
        'startsAt' => CarbonImmutable::parse(Atvetel03Day::DATE.' '.$localTime, 'Europe/Budapest'),
        'details' => baDetails(),
        'channel' => Channel::Public,
        'requestKey' => (string) Str::uuid(),
        ...$arguments,
    ]));
}

/** @return array{int, int, int} vizitek, adatlapok, jegyek */
function baCounts(): array
{
    return [Appointment::count(), BookingDetails::count(), Ticket::count()];
}

/** A hiba üzenete; ha nem SlotUnavailable jön, a teszt elbukik. */
function baFailure(Closure $booking): string
{
    try {
        $booking();
    } catch (SlotUnavailable $exception) {
        return $exception->getMessage();
    }

    throw new RuntimeException('SlotUnavailable várt, de a foglalás sikerült.');
}

function baAssertOneEvent(Appointment $appointment, AppointmentChange $change): void
{
    Event::assertDispatchedTimes(AppointmentChanged::class, 1);
    Event::assertDispatched(AppointmentChanged::class, fn (AppointmentChanged $event): bool => $event->appointment->is($appointment) && $event->change === $change);
}

it('visszaigazolja az automatikus nyilvános foglalást, és jegyet foglal hozzá', function () {
    $appointment = baBook($this->day->control, '16:10')->fresh();

    expect($appointment->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appointment->source)->toBe(AppointmentSource::Online)
        ->and($appointment->service_name)->toBe('Kontroll')
        ->and($appointment->duration_min)->toBe(30)
        ->and($appointment->revision)->toBe(1)
        ->and($appointment->ends_at->setTimezone('Europe/Budapest')->toIso8601String())->toBe('2027-01-13T16:40:00+01:00')
        ->and($appointment->details)->not->toBeNull()
        ->and($appointment->tickets)->toHaveCount(1);

    $ticket = $appointment->tickets->first();
    expect($ticket->status)->toBe(TicketStatus::Reserved)
        ->and($ticket->code)->toMatch('/^['.Ticket::CODE_ALPHABET.']{4}$/')
        ->and($ticket->service_date->toDateString())->toBe('2027-01-13');

    baAssertOneEvent($appointment, AppointmentChange::Confirmed);
});

it('elutasítja a kínálaton kívüli kezdést, és semmit nem ír', function (string $time) {
    $before = baCounts();

    expect(baFailure(fn () => baBook($this->day->control, $time)))->toBe(SlotUnavailable::notOffered()->getMessage())
        ->and(baCounts())->toBe($before);
    Event::assertNotDispatched(AppointmentChanged::class);
})->with(['16:20 (szünetbe lógna)' => '16:20', '16:05 (rácson kívül)' => '16:05']);

it('a jóváhagyást igénylő szolgáltatásból jegy nélküli függő kérelem lesz', function () {
    $appointment = baBook($this->day->examination, '16:20');

    expect($appointment->status)->toBe(AppointmentStatus::Pending)
        ->and($appointment->tickets()->count())->toBe(0);
    baAssertOneEvent($appointment, AppointmentChange::Requested);
});

it('a belső szolgáltatást a nyilvános csatornán a katalógus utasítja el', function () {
    $before = baCounts();

    expect(fn () => baBook($this->day->surgery, '17:00'))->toThrow(ValidationException::class)
        ->and(baCounts())->toBe($before);
    Event::assertNotDispatched(AppointmentChanged::class);
});

it('a személyzet a belső sávba foglalja a belső szolgáltatást, máshová nem', function () {
    $actor = User::factory()->create();
    $staffBooking = ['channel' => Channel::Staff, 'actor' => $actor];

    $appointment = baBook($this->day->surgery, '17:00', $staffBooking);

    expect($appointment->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appointment->source)->toBe(AppointmentSource::Staff)
        ->and($appointment->created_by)->toBe($actor->id)
        ->and($appointment->tickets()->sole()->status)->toBe(TicketStatus::Reserved)
        ->and(baFailure(fn () => baBook($this->day->surgery, '16:00', $staffBooking)))->toBe(SlotUnavailable::notOffered()->getMessage());
});

it('a személyzeti csatornán e-mail nélkül is foglal', function () {
    $appointment = baBook($this->day->control, '16:10', ['channel' => Channel::Staff, 'details' => baDetails(['email' => null])]);

    expect($appointment->details->email)->toBeNull();
});

it('az adatlap hibáját a megfelelő mezőn jelzi', function (array $details, string $field) {
    expect(fn () => baBook($this->day->control, '16:10', ['details' => baDetails($details)]))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey($field));
    expect(Appointment::count())->toBe(1);
})->with([
    'nyilvános csatorna e-mail nélkül' => [['email' => null], 'email'],
    'új állat faj nélkül' => [['species' => null], 'species'],
]);

it('azonos kulcsra és törzsre ugyanazt a vizitet adja, új írás és esemény nélkül', function () {
    $key = (string) Str::uuid();
    $before = baCounts();

    $first = baBook($this->day->control, '16:10', ['requestKey' => $key]);
    $second = baBook($this->day->control, '16:10', ['requestKey' => $key]);

    expect($second->id)->toBe($first->id)
        ->and(baCounts())->toBe([$before[0] + 1, $before[1] + 1, $before[2] + 1]);
    baAssertOneEvent($first, AppointmentChange::Confirmed);
});

it('azonos kulcs eltérő törzzsel hibát ad, és az első vizit változatlan', function () {
    $key = (string) Str::uuid();
    $first = baBook($this->day->control, '16:10', ['requestKey' => $key]);

    expect(baFailure(fn () => baBook($this->day->control, '16:00', ['requestKey' => $key])))->toBe(SlotUnavailable::keyReused()->getMessage())
        ->and($first->fresh()->starts_at->equalTo($first->starts_at))->toBeTrue()
        ->and(Appointment::where('request_key', $key)->count())->toBe(1);
});

it('a sikertelen kísérlet nem foglalja le a kulcsot', function () {
    $key = (string) Str::uuid();
    baFailure(fn () => baBook($this->day->control, '16:20', ['requestKey' => $key]));

    expect(baBook($this->day->control, '16:10', ['requestKey' => $key])->request_key)->toBe($key);
});

it('elutasítja a foglalást, ha a szolgáltatás közben megváltozott', function (array $expected, array $change) {
    $before = baCounts();
    $this->day->control->update($change);

    expect(baFailure(fn () => baBook($this->day->control, '16:10', $expected)))->toBe(SlotUnavailable::serviceChanged()->getMessage())
        ->and(baCounts())->toBe($before);
    Event::assertNotDispatched(AppointmentChanged::class);
})->with([
    'hossz' => [['expectedDurationMin' => 20], ['duration_min' => 30]],
    'jóváhagyási mód' => [['expectedApprovalMode' => ApprovalMode::Auto], ['approval_mode' => ApprovalMode::Manual]],
]);

it('az 5 perces vizitet a saját lépésén foglalja', function () {
    $appointment = baBook($this->day->medicinePurchase, '16:35');

    expect($appointment->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appointment->ends_at->setTimezone('Europe/Budapest')->format('H:i'))->toBe('16:40')
        ->and(baFailure(fn () => baBook($this->day->medicinePurchase, '16:37')))->toBe(SlotUnavailable::notOffered()->getMessage());
});

it('a no_staff_overlap kényszer fogja meg az átcsúszott ütközést, és a kapcsolat használható marad', function () {
    $this->mock(SlotFinder::class)->shouldReceive('assertAvailable');
    $this->day->book($this->day->control, Atvetel03Day::DATE.' 16:00');
    $before = baCounts();

    expect(baFailure(fn () => baBook($this->day->control, '16:20')))->toBe(SlotUnavailable::taken()->getMessage())
        ->and(baCounts())->toBe($before)
        ->and(DB::select('select 1 as ok')[0]->ok)->toBe(1);
    Event::assertNotDispatched(AppointmentChanged::class);
});

it('külső tranzakcióban mentési pontként fut: a hiba nem rontja el a hívó munkáját', function () {
    $this->mock(SlotFinder::class)->shouldReceive('assertAvailable');
    $this->day->book($this->day->control, Atvetel03Day::DATE.' 16:00');
    $before = baCounts();

    DB::transaction(function () {
        Category::factory()->create(['name' => 'Jelölő']);

        try {
            baBook($this->day->control, '16:20');
        } catch (SlotUnavailable) {
        }
    });

    expect(Category::where('name', 'Jelölő')->exists())->toBeTrue()
        ->and(baCounts())->toBe($before);
});

it('a naplóba csak azonosítók kerülnek', function () {
    Log::spy();

    baBook($this->day->control, '16:10');

    Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context): bool {
        $logged = json_encode($context, JSON_UNESCAPED_UNICODE);

        return $message === 'appointment.booked'
            && array_keys($context) === ['appointment_id', 'staff_id', 'service_id', 'actor_user_id']
            && ! str_contains($logged, 'Kornélia') && ! str_contains($logged, 'Pöttyös') && ! str_contains($logged, 'example.test');
    });
});
