<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Operations\Device;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.10.20']);
    $this->staff = Staff::factory()->create();
    Device::factory()->display()->paired('display-token')->create(['last_seen_at' => now()]);
});

function fetchDisplayState(string $token = 'display-token'): TestResponse
{
    auth('device')->forgetUser();

    return test()->withCredentials()->withCookie(Device::COOKIE, $token)->getJson(route('display.state'));
}

function calledTicket(array $attributes = []): Ticket
{
    $ticket = Ticket::factory()->called(test()->staff)->create($attributes);
    CallEvent::factory()->for($ticket)->for(test()->staff)->create(['called_at' => now()->subMinute()]);

    return $ticket;
}

it('csak kódot, célállomást és időket ad, személyes adatot nem', function () {
    $appointment = Appointment::factory()->at('2027-01-13 10:00')->create();
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Próba Panna', 'pet_name' => 'Zizike', 'email' => 'proba.panna@example.test', 'optional_note' => 'Köhög és tüsszög.',
    ]);
    calledTicket(['appointment_id' => $appointment->id, 'source' => 'appointment']);
    calledTicket(['source' => 'qr', 'complaint' => 'Vérzik a mancsa.', 'species' => 'cat']);

    $response = fetchDisplayState()->assertOk();

    expect(array_keys($response->json()))->toBe(['current', 'history', 'now'])
        ->and($response->json('now'))->toBe('2027-01-13T10:00:00+01:00')
        ->and(array_keys($response->json('current')))->toBe(['sequence', 'ticketId', 'code', 'destination', 'calledAt', 'expiresAt', 'kind'])
        ->and(array_keys($response->json('history.0')))->toBe(['sequence', 'ticketId', 'code', 'destination', 'calledAt', 'expiresAt', 'kind']);

    foreach (['Próba Panna', 'Zizike', 'proba.panna@example.test', 'Köhög és tüsszög.', 'Vérzik a mancsa.'] as $personal) {
        expect($response->getContent())->not->toContain($personal);
    }
});

it('behívás előtt a lefoglalt és a várakozó jegy kódja nincs a kijelzőn (ATVETEL 05 · 1.)', function () {
    Ticket::factory()->reserved()->create(['code' => 'C4H9']);
    Ticket::factory()->waiting()->create(['code' => 'F7K3']);
    calledTicket(['code' => 'M6X4']);

    $content = fetchDisplayState()->assertOk()->getContent();

    expect($content)->toContain('M6X4')->not->toContain('C4H9')->not->toContain('F7K3');
});

it('a hívások számától függetlenül ugyanannyi lekérdezés fut', function () {
    $queriesFor = function (int $calls): int {
        CallEvent::query()->delete();
        Ticket::query()->delete();
        collect(range(1, $calls))->each(fn () => calledTicket());

        DB::flushQueryLog();
        DB::enableQueryLog();
        fetchDisplayState()->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($queriesFor(20))->toBe($queriesFor(2));
});

it('a sorszámkiadó 403-at, a visszavont kijelző és az eszköz nélküli kérés 401-et, a külső cím 404-et kap', function () {
    Device::factory()->paired('kiosk-token')->create();
    Device::factory()->display()->paired('revoked-token')->revoked()->create();

    fetchDisplayState('kiosk-token')->assertForbidden();
    fetchDisplayState('revoked-token')->assertUnauthorized();
    fetchDisplayState('')->assertUnauthorized();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10']);
    fetchDisplayState()->assertNotFound();
});

it('a kijelzőoldal a párosított eszköznek a valódi állapotot és a szerver idejét adja', function () {
    calledTicket(['code' => 'W3N7']);

    $this->withCredentials()->withCookie(Device::COOKIE, 'display-token')->get(route('display.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Kijelzo/Display')
            ->where('state.current.code', 'W3N7')
            ->where('now', '2027-01-13T10:00:00+01:00')
            ->where('paired', true));
});
