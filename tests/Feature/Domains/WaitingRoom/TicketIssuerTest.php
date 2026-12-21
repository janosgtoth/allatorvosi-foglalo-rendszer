<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\Species;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
});

/**
 * Rögzített magú kiadó; a $draws a kiadó első húzásai ugyanebben a sorrendben.
 *
 * @return array{0: TicketIssuer, 1: list<string>}
 */
function seededIssuer(int $draws = 2): array
{
    $preview = new Randomizer(new Xoshiro256StarStar(42));

    return [
        new TicketIssuer(new Randomizer(new Xoshiro256StarStar(42))),
        array_map(fn () => $preview->getBytesFromString(Ticket::CODE_ALPHABET, 4), range(1, $draws)),
    ];
}

it('a kiadott kódok négy karakteresek, a kód-ábécéből', function () {
    $codes = collect(range(1, 200))->map(fn () => app(TicketIssuer::class)->issueWalkIn(TicketSource::Kiosk)->code);

    expect($codes->every(fn (string $code) => preg_match('/^[ACDEFHJKMNPRTUVWXY2-9]{4}$/', $code) === 1))->toBeTrue()
        ->and($codes->unique())->toHaveCount(200);
});

it('ha az első húzás aznap már kiadott (void) kód, a jegy a következő szabad kódot kapja', function () {
    [$issuer, [$taken, $free]] = seededIssuer();
    Ticket::factory()->create(['service_date' => '2027-01-13', 'code' => $taken, 'status' => TicketStatus::Void]);

    expect($issuer->issueWalkIn(TicketSource::Kiosk)->code)->toBe($free);
});

it('az ütközés egy külső tranzakción belül sem rontja el a tranzakciót', function () {
    [$issuer, [$taken, $free]] = seededIssuer();
    Ticket::factory()->create(['service_date' => '2027-01-13', 'code' => $taken]);

    $ticket = DB::transaction(function () use ($issuer) {
        $ticket = $issuer->issueWalkIn(TicketSource::Kiosk);
        Ticket::factory()->create(['service_date' => '2027-01-13', 'code' => 'XXXX']);

        return $ticket;
    });

    expect($ticket->code)->toBe($free)
        ->and(Ticket::where('service_date', '2027-01-13')->count())->toBe(3);
});

it('másnap ugyanaz a kód újra kiadható', function () {
    [$issuer, [$first]] = seededIssuer(1);
    Ticket::factory()->create(['service_date' => '2027-01-12', 'code' => $first]);

    expect($issuer->issueWalkIn(TicketSource::Kiosk)->code)->toBe($first);
});

it('húsz foglalt kód után kivételt dob', function () {
    [$issuer, $draws] = seededIssuer(TicketIssuer::MAX_ATTEMPTS);
    collect($draws)->unique()->each(fn (string $code) => Ticket::factory()->create(['service_date' => '2027-01-13', 'code' => $code]));

    $issuer->issueWalkIn(TicketSource::Kiosk);
})->throws(RuntimeException::class, 'Nem sikerült szabad behívókódot találni');

it('a foglalás jegye ismételt hívásra is egy', function () {
    $appointment = Appointment::factory()->at('2027-01-14 16:00')->create();
    $issuer = app(TicketIssuer::class);

    $first = $issuer->reserveForAppointment($appointment);
    $second = $issuer->reserveForAppointment($appointment);

    expect($second->id)->toBe($first->id)
        ->and($appointment->tickets()->count())->toBe(1)
        ->and($first->refresh())
        ->status->toBe(TicketStatus::Reserved)
        ->source->toBe(TicketSource::Appointment)
        ->arrived_at->toBeNull();
});

it('a rendelési nap a kezdés budapesti dátuma', function () {
    $appointment = Appointment::factory()->at('2027-01-14 00:30')->create();

    expect(app(TicketIssuer::class)->reserveForAppointment($appointment)->refresh()->service_date->toDateString())->toBe('2027-01-14');
});

it('void jegy mellé új jegyet ad, új kóddal', function () {
    $appointment = Appointment::factory()->at('2027-01-14 16:00')->create();
    $void = Ticket::factory()->for($appointment)->create(['service_date' => '2027-01-14', 'status' => TicketStatus::Void]);

    $ticket = app(TicketIssuer::class)->reserveForAppointment($appointment);

    expect($ticket->id)->not->toBe($void->id)
        ->and($ticket->code)->not->toBe($void->code)
        ->and($ticket->status)->toBe(TicketStatus::Reserved);
});

it('a foglalás jegye nem küld jelzést', function () {
    Event::fake([QueueChanged::class]);

    app(TicketIssuer::class)->reserveForAppointment(Appointment::factory()->create());

    Event::assertNotDispatched(QueueChanged::class);
});

it('az időpont nélküli jegy várakozik, foglalást és behívást nem hoz létre, és jelez', function () {
    Event::fake([QueueChanged::class]);
    Appointment::factory()->create();

    $ticket = app(TicketIssuer::class)->issueWalkIn(TicketSource::Qr, fake()->uuid(), 'Sántít a bal hátsó lábán.', Species::Dog);

    expect($ticket->refresh())
        ->status->toBe(TicketStatus::Waiting)
        ->source->toBe(TicketSource::Qr)
        ->appointment_id->toBeNull()
        ->complaint->toBe('Sántít a bal hátsó lábán.')
        ->species->toBe(Species::Dog)
        ->service_date->toDateString()->toBe('2027-01-13')
        ->arrived_at->toEqual(now()->toImmutable())
        ->and(Appointment::count())->toBe(1)
        ->and(DB::table('call_events')->count())->toBe(0);
    Event::assertDispatchedTimes(QueueChanged::class, 1);
});

it('azonos kérésazonosítóra ugyanazt a jegyet adja, jelzés nélkül', function () {
    $requestKey = fake()->uuid();
    $first = app(TicketIssuer::class)->issueWalkIn(TicketSource::Kiosk, $requestKey);
    Event::fake([QueueChanged::class]);

    $second = app(TicketIssuer::class)->issueWalkIn(TicketSource::Kiosk, $requestKey);

    expect($second->id)->toBe($first->id)
        ->and($second->wasRecentlyCreated)->toBeFalse()
        ->and(Ticket::count())->toBe(1);
    Event::assertNotDispatched(QueueChanged::class);
});

it('éjfél után a mai budapesti napra ad jegyet', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-14 00:05', 'Europe/Budapest'));

    expect(app(TicketIssuer::class)->issueWalkIn(TicketSource::Kiosk)->refresh()->service_date->toDateString())->toBe('2027-01-14');
});
