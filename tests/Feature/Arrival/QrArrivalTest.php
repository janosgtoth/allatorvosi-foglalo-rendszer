<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Http\Controllers\QrWalkInController;
use App\Http\Middleware\EnsureInternalNetwork;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/** Visszaigazolt vizit 2027-01-13-án, foglalt jeggyel; a gazdi és a panasz kitalált. */
function qrVisit(string $code, string $petName, string $start = '2027-01-13 16:00', int $durationMin = 30, array $appointmentState = [], string $ticketStatus = 'reserved'): Appointment
{
    $appointment = Appointment::factory()->at($start)->create(['duration_min' => $durationMin, ...$appointmentState]);
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => "Teszt Gazdi {$code}",
        'pet_name' => $petName,
        'email' => strtolower($code).'@example.test',
        'optional_note' => 'Kitalált panasz a próbához.',
    ]);
    Ticket::factory()->reserved()->for($appointment)->create([
        'code' => $code,
        'service_date' => substr($start, 0, 10),
        'status' => $ticketStatus,
    ]);

    return $appointment->refresh();
}

function qrAt(string $localTime): void
{
    test()->travelTo(CarbonImmutable::parse("2027-01-13 {$localTime}", 'Europe/Budapest'));
}

function qrTicket(Appointment $appointment): Ticket
{
    return Ticket::where('appointment_id', $appointment->id)->sole();
}

function qrPost(string $code, string $petName, string $ip = '198.51.100.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(route('qr.arrival.store'), ['code' => $code, 'petName' => $petName]);
}

beforeEach(function () {
    $this->visitA = qrVisit('K7M4', 'Bodri');
    $this->visitB = qrVisit('P5R2', 'Bodi', durationMin: 20);
});

it('15:50-kor a K7M4 + „bödri ” érkeztet: csak A jegye várakozik, B foglalt marad', function () {
    qrAt('15:50');

    qrPost('K7M4', 'bödri ')->assertRedirect(route('qr.arrival'));

    expect(qrTicket($this->visitA))->status->toBe(TicketStatus::Waiting)
        ->and(qrTicket($this->visitB))->status->toBe(TicketStatus::Reserved);

    $this->get(route('qr.arrival'))->assertInertia(fn (Assert $page) => $page->component('Gazdi/QrArrival')
        ->where('state', ['kind' => 'arrived', 'code' => 'K7M4', 'arrivedAt' => '2027-01-13T15:50:00+01:00', 'justArrived' => true])
        ->where('formUrl', route('qr.arrival.store'))
        ->where('entryHref', url('/erkezes')));
});

it('a kisbetűs kód nagybetűsítve egyezik', function () {
    qrAt('15:50');

    qrPost('k7m4', 'Bodri')->assertRedirect(route('qr.arrival'));

    expect(qrTicket($this->visitA)->status)->toBe(TicketStatus::Waiting);
});

it('a tűrés nem enged át másik vizitet: a kód választ, a név csak megerősít', function () {
    qrAt('15:50');

    // B kisállatneve A-tól egy betűre: a K7M4 kódon csak A érkezhet.
    qrPost('K7M4', 'Bodi')->assertRedirect(route('qr.arrival'));
    expect(qrTicket($this->visitA)->status)->toBe(TicketStatus::Waiting)
        ->and(qrTicket($this->visitB)->status)->toBe(TicketStatus::Reserved);
});

it('a P5R2 + „Bodri” csak B-re vonatkozhat', function () {
    qrAt('15:50');

    qrPost('P5R2', 'Bodri')->assertRedirect(route('qr.arrival'));

    expect(qrTicket($this->visitB)->status)->toBe(TicketStatus::Waiting)
        ->and(qrTicket($this->visitA)->status)->toBe(TicketStatus::Reserved);
});

it('a K7M4 + „Rex” nem egyezik, egyik jegy sem változik', function () {
    qrAt('15:50');

    qrPost('K7M4', 'Rex')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'form', 'mismatch' => true]));

    expect(qrTicket($this->visitA)->status)->toBe(TicketStatus::Reserved)
        ->and(qrTicket($this->visitB)->status)->toBe(TicketStatus::Reserved);
});

it('15:49-kor még korai: csak az opensAt jön, a jegy nem változik', function () {
    qrAt('15:49');

    qrPost('K7M4', 'Bodri')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'too_early', 'opensAt' => '2027-01-13T15:50:00+01:00']));

    expect(qrTicket($this->visitA))->status->toBe(TicketStatus::Reserved)->arrived_at->toBeNull();
});

it('16:31-kor az ablak lezárult: unavailable, a jegy nem változik', function () {
    qrAt('16:31');

    qrPost('K7M4', 'Bodri')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'unavailable']));

    expect(qrTicket($this->visitA)->status)->toBe(TicketStatus::Reserved);
});

it('a második jelzés ugyanazt adja: egy érkezés, egy esemény, és az újratöltés is az érkezést mutatja', function () {
    Event::fake([QueueChanged::class]);
    $changes = [];
    Event::listen(AppointmentChanged::class, function (AppointmentChanged $event) use (&$changes) {
        $changes[] = $event->change;
    });

    qrAt('15:50');
    qrPost('K7M4', 'Bodri')->assertRedirect(route('qr.arrival'));
    $first = qrTicket($this->visitA);

    qrAt('15:55');
    qrPost('K7M4', 'bodri')->assertRedirect(route('qr.arrival'));
    $second = qrTicket($this->visitA);

    expect($second->arrived_at->equalTo($first->arrived_at))->toBeTrue()
        ->and($second->revision)->toBe($first->revision)
        ->and($changes)->toBe([AppointmentChange::Arrived]);

    $arrivedAgain = ['kind' => 'arrived', 'code' => 'K7M4', 'arrivedAt' => '2027-01-13T15:50:00+01:00', 'justArrived' => false];
    $this->get(route('qr.arrival'))->assertInertia(fn (Assert $page) => $page->where('state', $arrivedAgain));
    $this->get(route('qr.arrival'))->assertInertia(fn (Assert $page) => $page->where('state', $arrivedAgain));
});

it('üres munkamenettel a GET üres űrlapot ad, és semmit nem ír', function () {
    qrAt('15:50');

    $this->get(route('qr.arrival'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'form', 'mismatch' => false]));

    expect(qrTicket($this->visitA)->status)->toBe(TicketStatus::Reserved);
});

it('nem érkeztethető jegy kódjára ugyanaz a válasz, mint a rossz névre', function (string $case) {
    $code = match ($case) {
        'lemondott vizit' => qrVisit('C3D4', 'Bodri', appointmentState: ['status' => 'cancelled'], ticketStatus: 'void') ? 'C3D4' : '',
        'tegnapi kód' => qrVisit('Y4H6', 'Bodri', start: '2027-01-12 16:00') ? 'Y4H6' : '',
        'nem létező kód' => 'X9X9',
        'sorszámkiadós jegy' => Ticket::factory()->walkIn()->create(['code' => 'W2W3', 'service_date' => '2027-01-13'])->code,
        'QR-ról kért jegy' => Ticket::factory()->qr()->create(['code' => 'W3W4', 'service_date' => '2027-01-13'])->code,
    };
    qrAt('15:50');

    $wrongName = qrPost('K7M4', 'Rex', '198.51.100.8')->viewData('page');
    $response = qrPost($code, 'Bodri')->assertOk();

    expect($response->viewData('page')['props'])->toEqual($wrongName['props']);
})->with(['lemondott vizit', 'tegnapi kód', 'nem létező kód', 'sorszámkiadós jegy', 'QR-ról kért jegy']);

it('a rossz páros válasza és naplója semmilyen foglalási adatot nem tartalmaz', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message.json_encode($event->context);
    });
    qrAt('15:50');

    $response = qrPost('K7M4', 'Rex')->assertOk();
    $html = $response->getContent();

    expect($response->viewData('page')['props'])->not->toHaveKey('appointment')->not->toHaveKey('staff')
        ->and($html)->not->toContain('16:00')
        ->not->toContain('2027-01-13T16')
        ->not->toContain($this->visitA->staff->display_name)
        ->not->toContain($this->visitB->staff->display_name)
        ->not->toContain('Teszt Gazdi')
        ->not->toContain('Bodri')
        ->not->toContain('Bodi')
        ->not->toContain('P5R2')
        ->and(implode("\n", $logged))->toContain('qr_arrival.mismatch')
        ->not->toContain('K7M4')
        ->not->toContain('Rex')
        ->not->toContain('198.51.100.7');
});

it('10 rossz páros után a 11. próba rate_limited, akkor is, ha a páros jó; más IP-ről közben sikerül', function () {
    qrAt('15:50');

    foreach (range(1, 10) as $attempt) {
        qrPost('K7M4', 'Rex')->assertInertia(fn (Assert $page) => $page->where('state.kind', 'form'));
    }

    qrPost('K7M4', 'Bodri')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'rate_limited', 'retryAt' => '2027-01-13T16:00:00+01:00']));
    expect(qrTicket($this->visitA)->status)->toBe(TicketStatus::Reserved);

    qrPost('P5R2', 'Bodi', '198.51.100.99')->assertRedirect(route('qr.arrival'));
    expect(qrTicket($this->visitB)->status)->toBe(TicketStatus::Waiting);
});

it('IPv6-címnél a sikertelen párosok korlátja a /64 előtag szerint számol', function () {
    qrAt('15:50');

    foreach (range(1, 10) as $attempt) {
        qrPost('K7M4', 'Rex', "2001:db8:1:2::{$attempt}");
    }

    qrPost('K7M4', 'Bodri', '2001:db8:1:2:ffff:ffff:ffff:ffff')
        ->assertInertia(fn (Assert $page) => $page->where('state.kind', 'rate_limited'));
    qrPost('K7M4', 'Bodri', '2001:db8:1:3::1')->assertRedirect(route('qr.arrival'));
});

it('a sikeres jelzés nem számít bele a korlátba', function () {
    qrAt('15:50');

    foreach (range(1, 9) as $attempt) {
        qrPost('K7M4', 'Rex');
    }
    qrPost('K7M4', 'Bodri')->assertRedirect(route('qr.arrival'));

    qrPost('P5R2', 'Rex')->assertInertia(fn (Assert $page) => $page->where('state', ['kind' => 'form', 'mismatch' => true]));
    qrPost('P5R2', 'Bodi')->assertInertia(fn (Assert $page) => $page->where('state.kind', 'rate_limited'));
});

it('kívülről, a nyilvános bejáraton is elérhető', function () {
    qrAt('15:50');
    $this->withHeader(EnsureInternalNetwork::PUBLIC_ENTRANCE_HEADER, '1');

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->get(route('qr.arrival'))->assertOk();
    qrPost('K7M4', 'Bodri', '203.0.113.10')->assertRedirect(route('qr.arrival'));
});

it('az ajtómatrica belépője a két QR-útra mutat', function () {
    $this->get('/erkezes')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Gazdi/QrEntry')
            ->where('arrivalHref', route('qr.arrival'))
            ->where('walkInHref', route('arrival.walk-in')));
});

it('élő jegysütivel a belépő a saját jegy oldalára visz (05/13)', function () {
    qrAt('15:50');
    $cookie = qrPost('K7M4', 'Bodri')->getCookie(QrWalkInController::COOKIE)->getValue();

    $this->withCookie(QrWalkInController::COOKIE, $cookie)->get('/erkezes')
        ->assertRedirect(ArrivalLink::url($this->visitA));

    $walkIn = Ticket::factory()->qr()->create();
    $this->withCookie(QrWalkInController::COOKIE, (string) $walkIn->id)->get('/erkezes')
        ->assertRedirect(route('arrival.walk-in'));

    // A lezárt jegy sütije már nem visz tovább.
    $walkIn->update(['status' => TicketStatus::Done]);
    $this->withCookie(QrWalkInController::COOKIE, (string) $walkIn->id)->get('/erkezes')
        ->assertOk();
});

it('a hiányzó kódot és nevet magyarul jelzi', function () {
    qrAt('15:50');

    $this->post(route('qr.arrival.store'), ['code' => '', 'petName' => ''])
        ->assertSessionHasErrors([
            'code' => 'Adja meg a négykarakteres behívókódot.',
            'petName' => 'Adja meg a kisállat nevét.',
        ]);
});
