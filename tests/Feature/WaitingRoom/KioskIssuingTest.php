<?php

use App\Domains\Operations\Device;
use App\Domains\Schedule\ClinicSettings;
use App\Domains\Schedule\OpeningHour;
use App\Domains\WaitingRoom\KioskStatus;
use App\Domains\WaitingRoom\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Szerda 12:00, a rendelő szerdán 10–20 nyitva.
    $this->travelTo(CarbonImmutable::parse('2027-01-13 12:00', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);
    Device::factory()->paired('kiosk-token')->create();
});

function kioskStateFor(string $token = 'kiosk-token'): TestResponse
{
    return test()->withCredentials()->withCookie(Device::COOKIE, $token)->getJson(route('kiosk.state'));
}

function issueFromKiosk(string $requestKey): TestResponse
{
    return test()->withCredentials()->withCookie(Device::COOKIE, 'kiosk-token')
        ->postJson(route('kiosk.tickets.store'), ['requestKey' => $requestKey]);
}

function pauseIssuing(?string $message = null): void
{
    ClinicSettings::current()->fill(['kiosk_issuing_paused' => true, 'kiosk_paused_message' => $message])->save();
}

it('szünetben és zárva nem ad ki új jegyet, a választ az állapot adja', function (Closure $arrange, array $expected) {
    $arrange();

    issueFromKiosk((string) Str::uuid())->assertOk()->assertExactJson($expected);

    expect(Ticket::count())->toBe(0);
})->with([
    'szünet' => [fn () => pauseIssuing('Ebédszünet.'), ['kind' => 'paused', 'message' => 'Ebédszünet.']],
    'zárva' => [fn () => test()->travelTo(CarbonImmutable::parse('2027-01-13 20:30', 'Europe/Budapest')), ['kind' => 'closed', 'nextOpeningAt' => '2027-01-20T10:00:00+01:00']],
]);

it('nyitva, szünet nélkül kiad; szünet után az ismételt kulcs a már kiadott kódot adja vissza', function () {
    $requestKey = (string) Str::uuid();
    $code = issueFromKiosk($requestKey)->assertJson(['kind' => 'issued'])->json('code');
    pauseIssuing();

    issueFromKiosk($requestKey)->assertJson(['kind' => 'issued', 'code' => $code]);
    issueFromKiosk((string) Str::uuid())->assertJson(['kind' => 'paused']);
    expect(Ticket::count())->toBe(1);
});

it('GET /sorszam/allapot csak a KioskState mezőit adja, a GET /sorszam ezzel indul', function () {
    kioskStateFor()->assertOk()->assertExactJson(['kind' => 'ready']);
    pauseIssuing();
    kioskStateFor()->assertOk()->assertExactJson(['kind' => 'paused', 'message' => KioskStatus::DEFAULT_MESSAGE]);

    $this->withCookie(Device::COOKIE, 'kiosk-token')->get(route('kiosk.show'))
        ->assertInertia(fn (Assert $page) => $page->component('Sorszam/Kiosk')->where('state', ['kind' => 'paused', 'message' => KioskStatus::DEFAULT_MESSAGE]));
});

it('GET /sorszam/allapot kijelzővel 403, visszavont eszközzel 401', function () {
    Device::factory()->display()->paired('display-token')->create();
    Device::factory()->paired('revoked-token')->revoked()->create();

    kioskStateFor('display-token')->assertForbidden();
    kioskStateFor('revoked-token')->assertUnauthorized();
});

it('munkatárs és admin is szüneteltetheti és folytathatja, naplóval (K1)', function (string $role) {
    Log::spy();
    $user = User::factory()->{$role}()->create();

    $this->actingAs($user)->from(route('staff.day'))
        ->put(route('waiting-room.issuing.update'), ['paused' => true, 'message' => 'Ebédszünet.'])
        ->assertRedirect(route('staff.day'))
        ->assertSessionHasNoErrors();
    auth()->logout();

    kioskStateFor()->assertExactJson(['kind' => 'paused', 'message' => 'Ebédszünet.']);

    $this->actingAs($user)->put(route('waiting-room.issuing.update'), ['paused' => false, 'message' => null]);
    kioskStateFor()->assertExactJson(['kind' => 'ready']);

    Log::shouldHaveReceived('info')->with('waiting_room.issuing_paused', ['user_id' => $user->id])->once();
    Log::shouldHaveReceived('info')->with('waiting_room.issuing_resumed', ['user_id' => $user->id])->once();
})->with(['munkatárs' => 'staff', 'admin' => 'admin']);

it('vendégként és eszközsütivel a bejelentkezésre küld, és nem ment', function () {
    $this->put(route('waiting-room.issuing.update'), ['paused' => true])->assertRedirect(route('login'));
    $this->withCookie(Device::COOKIE, 'kiosk-token')->put(route('waiting-room.issuing.update'), ['paused' => true])
        ->assertRedirect(route('login'));

    expect(KioskStatus::settings()['issuingPaused'])->toBeFalse();
});

it('a 200 karakternél hosszabb tájékoztatóra magyar hibát ad', function () {
    $this->actingAs(User::factory()->staff()->create())
        ->put(route('waiting-room.issuing.update'), ['paused' => true, 'message' => str_repeat('a', 201)])
        ->assertSessionHasErrors(['message' => 'A tájékoztató szöveg legfeljebb 200 karakter lehet.']);

    expect(ClinicSettings::query()->exists())->toBeFalse();
});

it('csak a küldött mezőt írja: a szöveg mentése a szünetet, a kapcsoló a szöveget nem változtatja (#5)', function () {
    $admin = User::factory()->admin()->create();
    pauseIssuing('Ebédszünet.');

    $this->actingAs($admin)->put(route('waiting-room.issuing.update'), ['message' => 'Hamarosan folytatjuk.'])
        ->assertSessionHasNoErrors();
    expect(KioskStatus::settings())->toBe(['issuingPaused' => true, 'pausedMessage' => 'Hamarosan folytatjuk.']);

    $this->actingAs($admin)->put(route('waiting-room.issuing.update'), ['paused' => false])
        ->assertSessionHasNoErrors();
    expect(KioskStatus::settings())->toBe(['issuingPaused' => false, 'pausedMessage' => 'Hamarosan folytatjuk.']);
});

it('üres kérésre magyar hibát ad, és nem ment', function () {
    $this->actingAs(User::factory()->staff()->create())
        ->put(route('waiting-room.issuing.update'), [])
        ->assertSessionHasErrors(['paused' => 'Adja meg a kódkiadás állapotát vagy a tájékoztató szöveget.']);

    expect(ClinicSettings::query()->exists())->toBeFalse();
});

it('az Admin › Eszközök és a napi nézet a tárolt beállítást adja', function () {
    pauseIssuing('Ebédszünet.');
    $expected = ['issuingPaused' => true, 'pausedMessage' => 'Ebédszünet.'];

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.devices.index'))
        ->assertInertia(fn (Assert $page) => $page->where('kioskSettings', $expected));
    $this->actingAs(User::factory()->staff()->create())->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page->where('issuing', $expected));
});
