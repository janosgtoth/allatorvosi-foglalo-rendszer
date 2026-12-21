<?php

use App\Domains\Appointments\BookingDetails;
use App\Domains\Operations\Device;
use App\Domains\Schedule\OpeningHour;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);
    Device::factory()->paired('kiosk-token')->create();
});

function requestKioskCode(?string $requestKey, string $token = 'kiosk-token'): TestResponse
{
    return test()->withCredentials()->withCookie(Device::COOKIE, $token)
        ->postJson(route('kiosk.tickets.store'), $requestKey === null ? [] : ['requestKey' => $requestKey]);
}

it('ugyanazzal a kulccsal kétszer kérve ugyanazt a kódot adja, egy jeggyel', function () {
    $requestKey = (string) Str::uuid();

    $first = requestKioskCode($requestKey)->assertOk()->json('code');
    $second = requestKioskCode($requestKey)->assertOk()->json('code');

    expect($second)->toBe($first)
        ->and(Ticket::sole())
        ->code->toBe($first)
        ->source->toBe(TicketSource::Kiosk)
        ->status->toBe(TicketStatus::Waiting);
});

it('a tegnapi kulcs nem adja vissza a tegnapi jegyet: új jegy készül, hiba nélkül', function () {
    $requestKey = (string) Str::uuid();
    $yesterday = Ticket::factory()->walkIn()->create(['service_date' => '2027-01-12', 'status' => TicketStatus::Void, 'request_key' => $requestKey]);

    requestKioskCode($requestKey)->assertOk()->assertJson(['kind' => 'issued']);
    $repeated = requestKioskCode($requestKey)->assertOk()->json('code');

    $today = Ticket::query()->where('request_key', $requestKey)->sole();
    expect($today->id)->not->toBe($yesterday->id)
        ->and($today->code)->toBe($repeated)
        ->and($today->service_date->toDateString())->toBe('2027-01-13')
        ->and($yesterday->fresh()->status)->toBe(TicketStatus::Void);
});

it('zárva a tegnapi kulcs sem kap jegyet', function () {
    $requestKey = (string) Str::uuid();
    Ticket::factory()->walkIn()->create(['service_date' => '2027-01-12', 'request_key' => $requestKey]);
    $this->travelTo(CarbonImmutable::parse('2027-01-13 21:00', 'Europe/Budapest'));

    requestKioskCode($requestKey)->assertOk()->assertJson(['kind' => 'closed']);
    expect(Ticket::count())->toBe(1);
});

it('két különböző kulccsal két különböző kódot ad', function () {
    $first = requestKioskCode((string) Str::uuid())->json('code');
    $second = requestKioskCode((string) Str::uuid())->json('code');

    expect($second)->not->toBe($first)
        ->and(Ticket::count())->toBe(2);
});

it('a válasz csak a kódot és a visszaállási időt adja, személyes adat nélkül', function () {
    $this->seed(DemoSeeder::class);
    $qrTicket = Ticket::factory()->qr()->create();
    $personal = BookingDetails::query()->get()
        ->flatMap(fn (BookingDetails $details) => [$details->owner_name, $details->pet_name, $details->email, $details->optional_note])
        ->merge(User::pluck('email'))
        ->push($qrTicket->complaint)
        ->filter();

    $response = requestKioskCode((string) Str::uuid())->assertOk();

    expect(array_keys($response->json()))->toBe(['kind', 'code', 'resetAfterSeconds'])
        ->and($response->json())->toMatchArray(['kind' => 'issued', 'resetAfterSeconds' => config('clinic.waiting_room.kiosk_reset_seconds')])
        ->and($personal)->not->toBeEmpty();
    $personal->each(fn (string $value) => expect($response->getContent())->not->toContain($value));
});

it('egy percen belül a 11. új jegy helyett szünetet ad, az ismételt kulcs nem számít bele', function () {
    $keys = collect(range(1, 10))->map(fn () => (string) Str::uuid());
    $keys->each(fn (string $key) => requestKioskCode($key)->assertJson(['kind' => 'issued']));
    $repeated = requestKioskCode($keys->first())->assertJson(['kind' => 'issued'])->json('code');

    requestKioskCode((string) Str::uuid())->assertOk()->assertExactJson([
        'kind' => 'paused',
        'message' => 'Most túl sok kódkérés érkezett. Kérjük, várjon egy percet.',
    ]);
    expect(Ticket::count())->toBe(10)
        ->and(requestKioskCode($keys->first())->json('code'))->toBe($repeated);

    $this->travel(61)->seconds();

    requestKioskCode((string) Str::uuid())->assertJson(['kind' => 'issued']);
    expect(Ticket::count())->toBe(11);
});

it('a korlát eszközönként számol: az újrapárosított tablet kiadhat', function () {
    collect(range(1, 10))->each(fn () => requestKioskCode((string) Str::uuid()));
    // Profilonként egy élő eszköz lehet, ezért a második tablet az első visszavonása után párosul.
    Device::query()->update(['revoked_at' => now()]);
    Device::factory()->paired('second-kiosk')->create();

    requestKioskCode((string) Str::uuid(), 'second-kiosk')->assertJson(['kind' => 'issued']);
});

it('kulcs nélkül vagy hibás kulccsal 422, magyar üzenettel, jegy nélkül', function (?string $requestKey, string $message) {
    requestKioskCode($requestKey)->assertUnprocessable()->assertJsonValidationErrors(['requestKey' => $message]);

    expect(Ticket::count())->toBe(0);
})->with([
    'nincs kulcs' => [null, 'Hiányzik a kódkérés azonosítója. Kérjük, próbálja újra.'],
    'nem uuid' => ['nem-uuid', 'A kódkérés azonosítója érvénytelen. Kérjük, próbálja újra.'],
]);

it('a kijelző tokenjével 403, visszavont sorszámkiadóval 401', function () {
    Device::factory()->display()->paired('display-token')->create();
    Device::factory()->paired('revoked-token')->revoked()->create();

    requestKioskCode((string) Str::uuid(), 'display-token')->assertForbidden();
    requestKioskCode((string) Str::uuid(), 'revoked-token')->assertUnauthorized();
    expect(Ticket::count())->toBe(0);
});
