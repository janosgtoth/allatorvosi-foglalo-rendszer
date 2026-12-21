<?php

use App\Domains\Operations\Device;
use App\Domains\Schedule\ClinicSettings;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Events\DisplayChanged;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketActions;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use App\Http\Controllers\QrWalkInController;
use App\Http\Middleware\EnsureInternalNetwork;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const WALK_IN_COMPLAINT = 'Reggel óta sántít a bal hátsó lábára.';

beforeEach(function () {
    // 2027-01-13 szerda, nyitva 10–20.
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);
});

/** Kódkérés a telefonról; a süti csak akkor megy, ha a hívó withCookie-val beállította. */
function requestWalkInCode(array $data = [], string $ip = '198.51.100.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('arrival.walk-in.store'), [
        'complaint' => WALK_IN_COMPLAINT,
        'species' => 'dog',
        'submissionKey' => (string) Str::uuid(),
        ...$data,
    ]);
}

/** Az oldal `state` propsa az átirányítás után (ugyanaz a munkamenet és a beállított süti). */
function walkInState(): array
{
    return test()->get(route('arrival.walk-in'))->assertOk()->inertiaProps('state');
}

/** A válasz sütijét a következő kérésekhez is elküldi, ahogy a telefon böngészője. */
function keepWalkInCookie(TestResponse $response): void
{
    test()->withCookie(QrWalkInController::COOKIE, $response->getCookie(QrWalkInController::COOKIE)->getValue());
}

it('az űrlap vendégként és kívülről is betölt, friss beküldési kulccsal', function (string $ip, bool $publicEntrance) {
    $this->withServerVariables(['REMOTE_ADDR' => $ip]);

    if ($publicEntrance) {
        $this->withHeader(EnsureInternalNetwork::PUBLIC_ENTRANCE_HEADER, '1');
    }

    $this->get(route('arrival.walk-in'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Gazdi/QrWalkIn')
        ->where('state', ['kind' => 'form'])
        ->where('formUrl', route('arrival.walk-in.store'))
        ->where('entryHref', url('/erkezes'))
        ->where('complaintMaxLength', 200)
        ->where('submissionKey', fn (string $key) => Str::isUuid($key)));
})->with([
    'belső cím' => ['192.168.10.20', false],
    'nyilvános bejárat' => ['203.0.113.10', true],
]);

it('várakozó QR-jegyet ad a panasszal és a fajjal, átirányítás után a kóddal és httpOnly sütivel', function () {
    $response = requestWalkInCode()->assertRedirect(route('arrival.walk-in'));

    $ticket = Ticket::sole();
    $cookie = $response->getCookie(QrWalkInController::COOKIE);
    expect($ticket)
        ->status->toBe(TicketStatus::Waiting)
        ->source->toBe(TicketSource::Qr)
        ->complaint->toBe(WALK_IN_COMPLAINT)
        ->species->value->toBe('dog')
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getValue())->toBe((string) $ticket->id)
        ->and($cookie->getExpiresTime())->toBe(CarbonImmutable::parse('2027-01-14 00:00', 'Europe/Budapest')->getTimestamp());

    keepWalkInCookie($response);

    expect(walkInState())->toBe(['kind' => 'issued', 'code' => $ticket->code, 'issuedAt' => '2027-01-13T10:00:00+01:00', 'justIssued' => true])
        // Újratöltés: ugyanaz a kód, új jegy nélkül.
        ->and(walkInState())->toMatchArray(['code' => $ticket->code, 'justIssued' => false])
        ->and(Ticket::count())->toBe(1);
});

it('panasz nélkül, túl hosszú panasszal vagy ismeretlen fajjal magyar hibát ad, jegy nélkül', function (array $data, string $field, string $message) {
    requestWalkInCode($data)->assertSessionHasErrors([$field => $message]);

    expect(Ticket::count())->toBe(0);
})->with([
    'panasz nélkül' => [['complaint' => '  '], 'complaint', 'Írja le röviden, mi a panasz.'],
    '201 karakter' => [['complaint' => str_repeat('á', 201)], 'complaint', 'A panasz legfeljebb 200 karakter lehet.'],
    'ismeretlen faj' => [['species' => 'dragon'], 'species', 'Válasszon a felsorolt fajok közül.'],
    'kulcs nélkül' => [['submissionKey' => ''], 'submissionKey', 'A kódkérés nem azonosítható. Kérjük, töltse újra az oldalt.'],
]);

it('ugyanarról a telefonról a második kérés a meglévő kódot mutatja, új jegy nélkül', function () {
    keepWalkInCookie(requestWalkInCode());
    $code = Ticket::sole()->code;

    requestWalkInCode(['complaint' => 'Másik panasz.'])->assertRedirect(route('arrival.walk-in'));

    expect(walkInState())->toMatchArray(['kind' => 'issued', 'code' => $code, 'justIssued' => false])
        ->and(Ticket::count())->toBe(1);
});

it('a jegy lezárása vagy érvénytelenítése után, illetve másnap új kód kérhető', function (Closure $after) {
    keepWalkInCookie(requestWalkInCode());
    $after(Ticket::sole());

    keepWalkInCookie(requestWalkInCode());

    expect(Ticket::count())->toBe(2)
        ->and(walkInState())->toMatchArray(['kind' => 'issued', 'code' => Ticket::latest('id')->first()->code, 'justIssued' => true]);
})->with([
    'void' => [fn (Ticket $ticket) => $ticket->update(['status' => TicketStatus::Void])],
    'done' => [fn (Ticket $ticket) => $ticket->update(['status' => TicketStatus::Done])],
    'másnap (a tegnapi jegy még várakozik)' => [fn () => test()->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Europe/Budapest'))],
]);

it('azonos beküldési kulccsal süti nélkül is egy jegy jön létre', function () {
    $submissionKey = (string) Str::uuid();

    requestWalkInCode(['submissionKey' => $submissionKey])->assertRedirect(route('arrival.walk-in'));
    $second = requestWalkInCode(['submissionKey' => $submissionKey])->assertRedirect(route('arrival.walk-in'));

    expect(Ticket::count())->toBe(1)
        ->and($second->getCookie(QrWalkInController::COOKIE)->getValue())->toBe((string) Ticket::sole()->id);
});

it('szünetben és zárva az állapotot mutatja, jegy nélkül', function (Closure $arrange, array $state) {
    $arrange();

    requestWalkInCode()->assertRedirect(route('arrival.walk-in'));

    expect(Ticket::count())->toBe(0)
        ->and(walkInState())->toBe($state);
})->with([
    'szünet' => [
        fn () => ClinicSettings::current()->fill(['kiosk_issuing_paused' => true, 'kiosk_paused_message' => 'Ebédszünet 13 óráig.'])->save(),
        ['kind' => 'paused', 'message' => 'Ebédszünet 13 óráig.'],
    ],
    'zárva' => [
        fn () => test()->travelTo(CarbonImmutable::parse('2027-01-13 20:30', 'Europe/Budapest')),
        ['kind' => 'closed', 'opensAt' => '2027-01-20T10:00:00+01:00'],
    ],
]);

it('a tegnapi beküldési kulcs nem ismétlés: zárva nem ad új jegyet', function () {
    $submissionKey = (string) Str::uuid();
    requestWalkInCode(['submissionKey' => $submissionKey]);
    $this->travelTo(CarbonImmutable::parse('2027-01-20 20:30', 'Europe/Budapest'));

    requestWalkInCode(['submissionKey' => $submissionKey])->assertRedirect(route('arrival.walk-in'));

    expect(Ticket::count())->toBe(1)
        ->and(walkInState())->toBe(['kind' => 'closed', 'opensAt' => '2027-01-27T10:00:00+01:00']);
});

it('IPv6-címnél a kódkérési korlát a /64 előtag szerint számol', function () {
    collect(range(1, 5))->each(fn (int $n) => requestWalkInCode(ip: "2001:db8:1:2::{$n}"));

    requestWalkInCode(ip: '2001:db8:1:2:ffff:ffff:ffff:ffff');
    expect(Ticket::count())->toBe(5);

    requestWalkInCode(ip: '2001:db8:1:3::1');
    expect(Ticket::count())->toBe(6);
});

it('ugyanarról az IP-ről a 6. kódkérés 10 percen belül korlátba ütközik, jegy nélkül', function () {
    collect(range(1, 5))->each(fn () => requestWalkInCode()->assertRedirect(route('arrival.walk-in')));

    requestWalkInCode()->assertRedirect(route('arrival.walk-in'));

    expect(Ticket::count())->toBe(5)
        ->and(walkInState())->toBe(['kind' => 'rate_limited', 'retryAt' => '2027-01-13T10:10:00+01:00']);

    requestWalkInCode(ip: '198.51.100.8');
    expect(Ticket::count())->toBe(6);
});

it('a panasz és a faj nem kerül a kijelzőre, a sorszámkiadóhoz és az eseményekbe', function () {
    Event::fake([QueueChanged::class, DisplayChanged::class]);
    requestWalkInCode(['complaint' => 'Vérzik a mancsa.', 'species' => 'cat']);
    $user = User::factory()->staff()->create();
    Staff::factory()->for($user)->create();
    $qrTicket = Ticket::sole();
    app(TicketActions::class)->call($qrTicket, $user, '2. rendelő');

    Device::factory()->display()->paired('display-token')->create();
    Device::factory()->paired('kiosk-token')->create();
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.10.20'])->withCredentials();
    $responses = [
        $this->withCookie(Device::COOKIE, 'display-token')->getJson(route('display.state'))->assertOk(),
        // Az eszközguard a kérések között megjegyzi az eszközt; a tableten minden kérés új.
        tap($this, fn () => auth('device')->forgetUser())->withCookie(Device::COOKIE, 'kiosk-token')->getJson(route('kiosk.state'))->assertOk(),
        $this->postJson(route('kiosk.tickets.store'), ['requestKey' => (string) Str::uuid()])->assertOk(),
    ];

    expect($responses[0]->json('current.code'))->toBe($qrTicket->code);
    foreach ($responses as $response) {
        expect($response->getContent())->not->toContain('a mancsa')->not->toContain('complaint')->not->toContain('species');
    }
    Event::assertDispatched(QueueChanged::class, fn (QueueChanged $event) => array_keys($event->broadcastWith()) === ['version']);
    Event::assertDispatched(DisplayChanged::class, fn (DisplayChanged $event) => array_keys($event->broadcastWith()) === ['version']);
});

it('a személyzeti várólistán a QR-jegynél a panasz és a faj is látszik, más jegynél nincs ilyen kulcs', function () {
    requestWalkInCode(['complaint' => 'Két napja nem eszik.', 'species' => 'rabbit']);
    Ticket::factory()->walkIn()->create();
    $user = User::factory()->staff()->create();
    Staff::factory()->for($user)->create();

    $queue = $this->withServerVariables(['REMOTE_ADDR' => '192.168.10.20'])->actingAs($user)
        ->get(route('staff.day'))->assertOk()->inertiaProps('queue');

    $bySource = collect($queue)->keyBy('source');
    expect($bySource['qr'])->toMatchArray(['complaint' => 'Két napja nem eszik.', 'species' => 'rabbit'])
        ->and($bySource['kiosk'])->not->toHaveKey('complaint')->not->toHaveKey('species');
});
