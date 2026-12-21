<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Http\Middleware\EnsureInternalNetwork;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/** A 2027-01-13-i 16:00–16:30-as visszaigazolt vizit, K7M4 foglalt jeggyel. */
function emailArrivalVisit(array $appointmentState = []): Appointment
{
    $appointment = Appointment::factory()->at('2027-01-13 16:00')->create(['duration_min' => 30, ...$appointmentState]);
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Teszt Gazdi Ödön',
        'pet_name' => 'Bodri',
        'email' => 'odon@example.test',
        'optional_note' => 'Kitalált panasz a próbához.',
    ]);
    Ticket::factory()->reserved()->for($appointment)->create(['code' => 'K7M4', 'service_date' => '2027-01-13']);

    return $appointment->refresh();
}

function arrivalAt(string $localTime): void
{
    test()->travelTo(CarbonImmutable::parse("2027-01-13 {$localTime}", 'Europe/Budapest'));
}

function arrivalTicket(Appointment $appointment): Ticket
{
    return Ticket::where('appointment_id', $appointment->id)->sole();
}

it('15:49-kor még korai: a GET too_early 15:50-es nyitással, a POST nem érkeztet', function () {
    $appointment = emailArrivalVisit();
    arrivalAt('15:49');

    $this->get(ArrivalLink::url($appointment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Gazdi/Arrival')
            ->where('state.kind', 'too_early')
            ->where('state.opensAt', '2027-01-13T15:50:00+01:00'));

    $this->post(ArrivalLink::url($appointment))
        ->assertInertia(fn (Assert $page) => $page->where('state.kind', 'too_early'));

    expect(arrivalTicket($appointment))
        ->status->toBe(TicketStatus::Reserved)
        ->arrived_at->toBeNull();
});

it('15:50-kor a GET ready, és semmit nem módosít', function () {
    $appointment = emailArrivalVisit();
    arrivalAt('15:50');
    $before = arrivalTicket($appointment)->only(['status', 'arrived_at', 'revision', 'updated_at']);

    $this->get(ArrivalLink::url($appointment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state.kind', 'ready')
            ->where('state.appointment.ticket.code', 'K7M4')
            ->where('staff.displayName', $appointment->staff->display_name)
            ->where('submitUrl', ArrivalLink::url($appointment)));

    expect(arrivalTicket($appointment)->only(['status', 'arrived_at', 'revision', 'updated_at']))->toEqual($before)
        ->and($appointment->fresh()->revision)->toBe($appointment->revision);
});

it('a POST érkeztet, a második POST ugyanazt adja: egy esemény, egy jelzés', function () {
    $appointment = emailArrivalVisit();
    Event::fake([QueueChanged::class]);
    $changes = [];
    Event::listen(AppointmentChanged::class, function (AppointmentChanged $event) use (&$changes) {
        $changes[] = $event->change;
    });
    $url = ArrivalLink::url($appointment);

    arrivalAt('15:50');
    $this->post($url)->assertRedirect($url)->assertSessionHas('justArrived', true);
    $first = arrivalTicket($appointment);

    expect($first->status)->toBe(TicketStatus::Waiting)
        ->and($first->arrived_at->equalTo(CarbonImmutable::parse('2027-01-13 15:50', 'Europe/Budapest')))->toBeTrue();

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state.kind', 'arrived')
        ->where('state.arrivedAt', '2027-01-13T15:50:00+01:00')
        ->where('justArrived', true));

    arrivalAt('15:52');
    $this->post($url)->assertRedirect($url)->assertSessionHas('justArrived', false);
    $second = arrivalTicket($appointment);

    expect($second->id)->toBe($first->id)
        ->and($second->arrived_at->equalTo($first->arrived_at))->toBeTrue()
        ->and($second->revision)->toBe($first->revision)
        ->and($changes)->toBe([AppointmentChange::Arrived])
        ->and($appointment->fresh()->revision)->toBe($appointment->revision);
    Event::assertDispatchedTimes(QueueChanged::class, 1);

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state.kind', 'arrived')->where('justArrived', false));
});

it('az első jelzés 16:31-kor sikertelen (expired), a jegy foglalt marad', function () {
    $appointment = emailArrivalVisit();
    arrivalAt('16:31');

    $this->post(ArrivalLink::url($appointment))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'expired'])->where('staff', null));

    expect(arrivalTicket($appointment)->status)->toBe(TicketStatus::Reserved);
});

it('16:30:00-kor még érkeztet', function () {
    $appointment = emailArrivalVisit();
    arrivalAt('16:30:00');

    $this->post(ArrivalLink::url($appointment))->assertRedirect();

    expect(arrivalTicket($appointment)->status)->toBe(TicketStatus::Waiting);
});

it('30 perces beállításnál 15:30-kor már ready', function () {
    config(['clinic.arrival_opens_before_minutes' => 30]);
    $appointment = emailArrivalVisit();
    arrivalAt('15:30');

    $this->get(ArrivalLink::url($appointment))->assertInertia(fn (Assert $page) => $page->where('state.kind', 'ready'));
});

it('érvénytelen linkre invalid, foglalási adat nélkül, és a POST nem ír', function (Closure $makeUrl) {
    $appointment = emailArrivalVisit();
    arrivalAt('15:55');
    $url = $makeUrl($appointment);

    $response = $this->get($url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'invalid'])->where('staff', null));
    expect($response->getContent())->not->toContain('K7M4')->not->toContain('Bodri')->not->toContain('2027-01-13');

    $this->post($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'invalid']));
    expect(arrivalTicket($appointment)->status)->toBe(TicketStatus::Reserved);
})->with([
    'módosított aláírás' => [fn (Appointment $a) => preg_replace('/s=[0-9a-f]/', 's=x', ArrivalLink::url($a))],
    'hiányzó aláírás' => [fn (Appointment $a) => strstr(ArrivalLink::url($a), '&s=', true)],
    'régi credential_version' => [function (Appointment $a) {
        $url = ArrivalLink::url($a);
        $a->forceFill(['credential_version' => $a->credential_version + 1])->save();

        return $url;
    }],
    'lemondott vizit' => [function (Appointment $a) {
        $a->forceFill(['status' => AppointmentStatus::Cancelled])->save();

        return ArrivalLink::url($a);
    }],
    'elutasított vizit' => [function (Appointment $a) {
        $a->forceFill(['status' => AppointmentStatus::Rejected])->save();

        return ArrivalLink::url($a);
    }],
    'függő vizit' => [function (Appointment $a) {
        $a->forceFill(['status' => AppointmentStatus::Pending])->save();

        return ArrivalLink::url($a);
    }],
    'nem létező UUID' => [fn (Appointment $a) => str_replace($a->public_id, '00000000-0000-4000-8000-000000000000', ArrivalLink::url($a))],
]);

it('nem UUID alakú azonosítóra 404', function () {
    $this->get('/erkezes/12345?v=1&s=abc')->assertNotFound();
    $this->post('/erkezes/12345?v=1&s=abc')->assertNotFound();
});

it('a ready válaszban nincs gazdinév, e-mail, panasz, belső azonosító és munkatárs-azonosító', function () {
    $appointment = emailArrivalVisit();
    arrivalAt('15:55');

    $response = $this->get(ArrivalLink::url($appointment))
        ->assertInertia(fn (Assert $page) => $page->where('state.kind', 'ready')
            ->where('state.appointment', fn ($visit) => $visit->keys()->sort()->values()->all() === ['details', 'durationMin', 'endsAt', 'serviceName', 'startsAt', 'ticket'])
            ->where('state.appointment.details', ['petName' => 'Bodri'])
            ->where('staff', ['displayName' => $appointment->staff->display_name]));

    expect($response->getContent())->not->toContain('Teszt Gazdi')->not->toContain('odon@example.test')->not->toContain('Kitalált panasz');
});

it('a link kívülről és belülről, bármely hoszton működik', function (string $ip, bool $publicEntrance, string $host) {
    $appointment = emailArrivalVisit();
    arrivalAt('15:55');
    $pathAndQuery = str_replace(url('/'), '', ArrivalLink::url($appointment));

    $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->withHeader(EnsureInternalNetwork::PUBLIC_ENTRANCE_HEADER, $publicEntrance ? '1' : '')
        ->get($host.$pathAndQuery)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state.kind', 'ready'));
})->with([
    'kívülről, nyilvános bejáraton' => ['203.0.113.10', true, 'https://foglalas.example.test'],
    'belülről' => ['192.168.10.20', false, 'http://127.0.0.1:8080'],
]);

it('ugyanarról az IP-ről a 11. POST egy percen belül 429, magyarul', function () {
    $url = '/erkezes/00000000-0000-4000-8000-000000000000?v=1&s=abc';

    foreach (range(1, 10) as $attempt) {
        $this->post($url)->assertOk();
    }

    $this->post($url)->assertStatus(429)->assertSee('Túl sok kérés');
});

it('a link a belső bejárat kérésén belül is a nyilvános APP_URL-re mutat (sync queue)', function () {
    config(['app.url' => 'https://foglalas.example.test']);
    URL::forceRootUrl('http://127.0.0.1:8090');
    $appointment = emailArrivalVisit();

    expect(ArrivalLink::url($appointment))->toStartWith('https://foglalas.example.test/erkezes/'.$appointment->public_id.'?v=');
});
