<?php

use App\Domains\Schedule\ShiftRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\Atvetel03Day;

/*
 * Demó-visszajelzés 09: a dolgozói új időpont ablak „Legkorábbi szabad időpontok” része (GET /nap/legkorabbi).
 * A 03-as nap (szerda): A 10–20, szünet 16:40–17:00, Kisműtét belső sáv 17–18, függő vizit 18:00–18:20.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->day = Atvetel03Day::create();
    $this->doctor = $this->day->staffA->user;
});

function esGet(User $user, int $serviceId, int $staffId): TestResponse
{
    return test()->actingAs($user)->getJson(route('staff.bookings.earliest', ['szolgaltatas' => $serviceId, 'munkatars' => $staffId]));
}

/**
 * @return list<string>
 */
function esStarts(TestResponse $response): array
{
    return array_column($response->assertOk()->json('slots'), 'startsAt');
}

it('az orvos a saját első öt kezdését kapja sorrendben, a foglalt idő kimarad, előzetes határ nélkül', function () {
    $this->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' 10:00', 'Europe/Budapest'));
    $this->day->book($this->day->vaccination, Atvetel03Day::DATE.' 10:10');

    $response = esGet($this->doctor, $this->day->vaccination->id, $this->day->staffA->id)->assertJsonPath('days', 60);

    expect(esStarts($response))->toBe(array_map(fn (string $time) => Atvetel03Day::DATE."T{$time}:00+01:00", ['10:00', '10:20', '10:30', '10:40', '10:50']))
        ->and(array_unique(array_column($response->json('slots'), 'staffId')))->toBe([$this->day->staffA->id])
        // Csak időpont és azonosító megy ki, gazdi- vagy vizitadat nem.
        ->and(array_keys($response->json('slots.0')))->toBe(['startsAt', 'endsAt', 'staffId', 'durationMin']);
});

it('a szünet, a belső sáv, a foglalt és a zárt idő kimarad; a belső szolgáltatás a belső sávba kerül', function () {
    $this->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' 16:20', 'Europe/Budapest'));

    expect(esStarts(esGet($this->doctor, $this->day->control->id, $this->day->staffA->id)))
        ->toBe(array_map(fn (string $time) => Atvetel03Day::DATE."T{$time}:00+01:00", ['18:20', '18:30', '18:40', '18:50', '19:00']))
        ->and(esStarts(esGet($this->doctor, $this->day->surgery->id, $this->day->staffA->id)))
        ->toBe([Atvetel03Day::DATE.'T17:00:00+01:00']);

    // Péntek 19:35: a 30 perces vizit már nem fér el, a hétvége zárva, az első kezdés hétfőn 10:00.
    $this->travelTo(CarbonImmutable::parse('2027-01-15 19:35', 'Europe/Budapest'));

    expect(esStarts(esGet($this->doctor, $this->day->control->id, $this->day->staffA->id))[0])->toBe('2027-01-18T10:00:00+01:00');
});

it('az admin a választott orvos kezdéseit kapja, az orvos más naptárát nem (404)', function () {
    $this->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' 10:00', 'Europe/Budapest'));
    $staffB = $this->day->withSecondStaff('16:00');
    $this->day->book($this->day->vaccination, Atvetel03Day::DATE.' 10:00', $staffB);

    $response = esGet(User::factory()->admin()->create(), $this->day->vaccination->id, $staffB->id);

    expect(esStarts($response)[0])->toBe(Atvetel03Day::DATE.'T10:10:00+01:00')
        ->and(array_unique(array_column($response->json('slots'), 'staffId')))->toBe([$staffB->id]);
    esGet($this->doctor, $this->day->vaccination->id, $staffB->id)->assertNotFound()->assertDontSee('10:10');
});

it('ha a horizonon belül nincs szabad kezdés, üres listát ad', function (Closure $block) {
    $this->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' 10:00', 'Europe/Budapest'));
    $block($this->day);

    esGet($this->doctor, $this->day->control->id, $this->day->staffA->id)
        ->assertOk()
        ->assertExactJson(['days' => 60, 'slots' => []]);
})->with([
    'nincs műszak' => [fn (Atvetel03Day $day) => ShiftRule::where('staff_id', $day->staffA->id)->delete()],
    'nem végzi a vizitet' => [fn (Atvetel03Day $day) => $day->control->staff()->detach($day->staffA)],
]);
