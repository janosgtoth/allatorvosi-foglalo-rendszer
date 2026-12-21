<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Http\Controllers\QrWalkInController;
use App\Http\Middleware\EnsureInternalNetwork;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // 2027-01-13 szerda 15:55, nyitva 10–20; beosztott orvos nincs, így legalább 1-gyel, 15 perces fallbackkel számol.
    $this->travelTo(CarbonImmutable::parse('2027-01-13 15:55', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);
    config(['clinic.waiting_room.estimate_fallback_minutes' => 15]);
});

/** A 16:00-s visszaigazolt vizit (Bodri, K7M4) foglalt jeggyel; a másik gazdi adatai a válaszban nem lehetnek benne. */
function arrivalStatusVisit(): Appointment
{
    $appointment = Appointment::factory()->at('2027-01-13 16:00')->create(['duration_min' => 30]);
    BookingDetails::factory()->for($appointment)->create(['pet_name' => 'Bodri', 'email' => 'bodri@example.test']);
    Ticket::factory()->reserved()->for($appointment)->create(['code' => 'K7M4']);

    return $appointment->refresh();
}

it('saját sütivel 200 a saját állapottal, a létszámmal és a sávval; más jegy adata nincs benne', function () {
    $other = Ticket::factory()->waiting()->create(['code' => 'X2Y3', 'arrived_at' => now()->subMinutes(10), 'assigned_staff_id' => Staff::factory()]);
    $mine = Ticket::factory()->waiting()->create(['code' => 'M6C9', 'arrived_at' => now()->subMinutes(2)]);

    $response = $this->withCookie(QrWalkInController::COOKIE, (string) $mine->id)
        ->withCredentials()->getJson(route('arrival.status'))
        ->assertOk()
        ->assertExactJson(['status' => 'waiting', 'ahead' => 1, 'expected' => 'kb. 15–25 perc']);

    expect($response->getContent())
        ->not->toContain($other->code)
        ->not->toContain('staff');
});

it('behívott jegynél csak az állapotot adja', function () {
    $ticket = Ticket::factory()->called(Staff::factory()->create())->create();

    $this->withCookie(QrWalkInController::COOKIE, (string) $ticket->id)
        ->withCredentials()->getJson(route('arrival.status'))
        ->assertExactJson(['status' => 'called']);
});

it('süti nélkül, lezárt, tegnapi vagy nem létező jegyre 404', function (?Closure $ticketId) {
    if ($ticketId !== null) {
        $this->withCookie(QrWalkInController::COOKIE, (string) $ticketId());
    }

    $this->withCredentials()->getJson(route('arrival.status'))->assertNotFound();
})->with([
    'süti nélkül' => [null],
    'lezárt jegy' => [fn () => Ticket::factory()->create(['status' => TicketStatus::Done])->id],
    'tegnapi jegy' => [fn () => Ticket::factory()->waiting()->create(['service_date' => '2027-01-12'])->id],
    'nem létező jegy' => [fn () => 999999],
]);

it('a nyilvános bejáraton is elérhető', function () {
    $ticket = Ticket::factory()->waiting()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
        ->withHeader(EnsureInternalNetwork::PUBLIC_ENTRANCE_HEADER, '1')
        ->withCookie(QrWalkInController::COOKIE, (string) $ticket->id)
        ->withCredentials()->getJson(route('arrival.status'))
        ->assertOk()
        ->assertJsonPath('status', 'waiting');
});

it('az e-mailes „Megérkeztem” beállítja a sütit, utána a becslés a saját jegyé', function () {
    $appointment = arrivalStatusVisit();

    $response = $this->post(ArrivalLink::url($appointment))->assertRedirect();
    $this->withCookie(QrWalkInController::COOKIE, $response->getCookie(QrWalkInController::COOKIE)->getValue())
        ->withCredentials()->getJson(route('arrival.status'))
        // 15:55-kor a 16:00-s vizit: legalább a kezdésig hátralévő 5 perc.
        ->assertExactJson(['status' => 'waiting', 'ahead' => 0, 'expected' => 'kb. 5–15 perc']);
});

it('a QR-érkezés sikere beállítja a sütit a saját jegyre', function () {
    $appointment = arrivalStatusVisit();

    $response = $this->post(route('qr.arrival.store'), ['code' => 'K7M4', 'petName' => 'Bodri'])
        ->assertRedirect(route('qr.arrival'));

    expect((int) $response->getCookie(QrWalkInController::COOKIE)->getValue())
        ->toBe(Ticket::where('appointment_id', $appointment->id)->sole()->id);
});
