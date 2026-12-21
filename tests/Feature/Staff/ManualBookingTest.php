<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentSource;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Catalog\Service;
use App\Domains\WaitingRoom\TicketStatus;
use App\Mail\BookingConfirmed;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    Mail::fake();
    $this->day = Atvetel03Day::create();
    $this->doctor = $this->day->staffA->user;
});

/**
 * Kézi foglalás törzse (TS ManualBooking): Oltás A-nál 11:00-kor, új állat, kitalált adatokkal.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function mbBody(array $overrides = []): array
{
    return [
        'serviceId' => test()->day->vaccination->id,
        'staffId' => test()->day->staffA->id,
        'startsAt' => Atvetel03Day::DATE.'T11:00:00+01:00',
        'requestKey' => (string) Str::uuid(),
        'details' => ['ownerName' => 'Kitalált Kálmán', 'petName' => 'Pamacs', 'returning' => false, 'species' => 'cat', 'email' => null, 'note' => null],
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $body
 */
function mbPost(User $user, array $body): TestResponse
{
    return test()->actingAs($user)->from(route('staff.day'))->post(route('staff.bookings.store'), $body);
}

it('e-mail nélkül visszaigazolt, reserved jegyű személyzeti vizitet rögzít, levél nélkül', function () {
    mbPost($this->doctor, mbBody())
        ->assertRedirect(route('staff.day'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Foglalás rögzítve.');

    $appointment = Appointment::where('source', AppointmentSource::Staff)->sole();
    expect($appointment)
        ->status->toBe(AppointmentStatus::Confirmed)
        ->created_by->toBe($this->doctor->id)
        ->staff_id->toBe($this->day->staffA->id)
        ->and($appointment->tickets()->sole()->status)->toBe(TicketStatus::Reserved);
    $this->assertSame($appointment->id, session('expandedAppointmentId'));
    Mail::assertNothingOutgoing();
});

it('a „Járt már nálunk?” válasz nélkül is rögzít, a válasz üresen marad', function () {
    mbPost($this->doctor, mbBody(['details' => [...mbBody()['details'], 'returning' => null, 'species' => null]]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Foglalás rögzítve.');

    expect(Appointment::where('source', AppointmentSource::Staff)->sole()->details->returning)->toBeNull();
});

it('e-maillel pontosan egy visszaigazolás megy, az azonos kérés kétszer is egy vizit és egy levél', function () {
    $body = mbBody(['details' => [...mbBody()['details'], 'email' => 'kitalalt.kalman@example.test']]);

    mbPost($this->doctor, $body)->assertInertiaFlash('toast.message', 'Foglalás rögzítve.');
    mbPost($this->doctor, $body)->assertInertiaFlash('toast.message', 'Foglalás rögzítve.');

    expect(Appointment::where('source', AppointmentSource::Staff)->count())->toBe(1);
    Mail::assertSent(BookingConfirmed::class, 1);
});

it('foglalt kezdésre a 03 üzenetét adja, vizit nélkül', function () {
    $this->day->book($this->day->vaccination, Atvetel03Day::DATE.' 11:00');
    $before = Appointment::count();

    mbPost($this->doctor, mbBody())
        ->assertRedirect(route('staff.day'))
        ->assertSessionHasErrors(['booking' => SlotUnavailable::notOffered()->getMessage()]);

    expect(Appointment::count())->toBe($before);
    Mail::assertNothingOutgoing();
});

it('új állatnál faj nélkül magyar hibát ad, vizit nélkül', function () {
    $before = Appointment::count();

    mbPost($this->doctor, mbBody(['details' => [...mbBody()['details'], 'species' => null]]))
        ->assertSessionHasErrors('species');

    expect(Appointment::count())->toBe($before);
});

it('archivált szolgáltatásra vagy letiltott ágra magyar hibát ad, vizit nélkül', function (Closure $disable) {
    $before = Appointment::count();
    $disable($this->day->vaccination);

    mbPost($this->doctor, mbBody())->assertSessionHasErrors(['service_id' => 'Ez a vizittípus most nem foglalható.']);

    expect(Appointment::count())->toBe($before);
    Mail::assertNothingOutgoing();
})->with([
    'archivált szolgáltatás' => [fn (Service $service) => $service->update(['archived_at' => now()])],
    'letiltott ág' => [fn (Service $service) => $service->category->update(['active' => false])],
]);

it('a munkatárs más naptárába nem foglalhat (404), az admin igen', function () {
    $staffB = $this->day->withSecondStaff('16:00');
    $body = mbBody(['staffId' => $staffB->id]);

    mbPost($this->doctor, $body)->assertNotFound();
    expect(Appointment::where('staff_id', $staffB->id)->count())->toBe(0);

    $admin = User::factory()->admin()->create();
    mbPost($admin, $body)->assertInertiaFlash('toast.message', 'Foglalás rögzítve.');

    expect(Appointment::where('staff_id', $staffB->id)->sole()->created_by)->toBe($admin->id);
});

it('a nem uuid kérésazonosítót elutasítja', function () {
    mbPost($this->doctor, mbBody(['requestKey' => 'nem-uuid']))->assertSessionHasErrors('requestKey');

    expect(Appointment::where('source', AppointmentSource::Staff)->count())->toBe(0);
});

it('a naptárból egyéni hosszal, 5 perces kezdésre is foglal', function () {
    mbPost($this->doctor, mbBody([
        'serviceId' => $this->day->control->id,
        'startsAt' => Atvetel03Day::DATE.'T11:05:00+01:00',
        'endsAt' => Atvetel03Day::DATE.'T11:50:00+01:00',
    ]))->assertInertiaFlash('toast.message', 'Foglalás rögzítve.');

    $appointment = Appointment::where('source', AppointmentSource::Staff)->sole();
    expect($appointment)
        ->duration_min->toBe(45)
        ->and($appointment->ends_at->setTimezone('Europe/Budapest')->format('H:i'))->toBe('11:50');
});

it('az egyéni hosszú foglalást ütközésnél, szünetben és műszakon kívül elutasítja', function (?string $busyAt, string $from, string $to) {
    if ($busyAt !== null) {
        $this->day->book($this->day->vaccination, Atvetel03Day::DATE.' '.$busyAt);
    }
    $before = Appointment::count();

    mbPost($this->doctor, mbBody([
        'serviceId' => $this->day->control->id,
        'startsAt' => Atvetel03Day::DATE."T{$from}:00+01:00",
        'endsAt' => Atvetel03Day::DATE."T{$to}:00+01:00",
    ]))->assertSessionHasErrors(['booking' => SlotUnavailable::notOffered()->getMessage()]);

    expect(Appointment::count())->toBe($before);
})->with([
    'ütközés' => ['11:30', '11:05', '11:50'],
    'szünet' => [null, '16:30', '16:50'],
    'műszakon kívül' => [null, '19:30', '20:30'],
]);

it('az egyéni vég a kezdés után, 5 perces lépésben legyen', function (string $to, string $message) {
    mbPost($this->doctor, mbBody(['endsAt' => Atvetel03Day::DATE."T{$to}:00+01:00"]))
        ->assertSessionHasErrors(['endsAt' => $message]);

    expect(Appointment::where('source', AppointmentSource::Staff)->count())->toBe(0);
})->with([
    'nem 5 perces' => ['11:07', 'A vizit hossza 5 perces lépésben adható meg.'],
    'a kezdés előtt' => ['10:50', 'A vizit vége a kezdés után legyen.'],
]);

it('egyéni hosszal sem foglalhat a munkatárs más naptárába (404)', function () {
    $staffB = $this->day->withSecondStaff('16:00');

    mbPost($this->doctor, mbBody(['staffId' => $staffB->id, 'endsAt' => Atvetel03Day::DATE.'T11:45:00+01:00']))->assertNotFound();

    expect(Appointment::where('staff_id', $staffB->id)->count())->toBe(0);
});
