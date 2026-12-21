<?php

use App\Domains\Operations\Device;
use App\Domains\Operations\DeviceProfile;
use App\Domains\Schedule\OpeningHour;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/**
 * Az admin párosítást indít, és visszaadja a felületen egyszer megmutatott kódot.
 */
function startPairing(string $profile): string
{
    $admin = User::factory()->admin()->create();

    test()->actingAs($admin)->post(route('admin.devices.store'), ['profile' => $profile])
        ->assertRedirect(route('admin.devices.index'));

    $code = null;
    test()->actingAs($admin)->get(route('admin.devices.index'))
        ->assertInertia(function (Assert $page) use (&$code) {
            $code = $page->toArray()['props']['devices'][0]['pairing']['code'];
        });
    auth()->logout();

    return $code;
}

const INVALID_CODE = 'A kód hibás vagy lejárt. Kérjen új kódot az admin felület Eszközök oldalán.';

it('párosítja a sorszámkiadót, sütit ad és a saját nézetébe küldi', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 12:00', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);
    $code = startPairing('kiosk');

    $response = $this->post(route('kiosk.pair'), ['code' => strtolower(str_replace('-', ' ', $code))])
        ->assertRedirect(route('kiosk.show'))
        ->assertCookie(Device::COOKIE);

    $cookie = $response->getCookie(Device::COOKIE);
    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addYears(4)->getTimestamp());

    $device = Device::sole();
    expect($device->status())->toBe('paired')
        ->and($device->token_hash)->toBe(hash('sha256', $cookie->getValue()))
        ->and($device->pairing_code_hash)->toBeNull();

    $this->withCookie(Device::COOKIE, $cookie->getValue())->get(route('kiosk.show'))
        ->assertInertia(fn (Assert $page) => $page->component('Sorszam/Kiosk')->where('state.kind', 'ready'));
});

it('elutasítja a már felhasznált kódot', function () {
    $code = startPairing('display');
    $this->post(route('display.pair'), ['code' => $code])->assertRedirect(route('display.show'));

    $this->post(route('display.pair'), ['code' => $code])
        ->assertSessionHasErrors(['code' => INVALID_CODE]);
});

it('elutasítja a lejárt kódot', function () {
    $code = startPairing('kiosk');
    $this->travel(11)->minutes();

    $this->post(route('kiosk.pair'), ['code' => $code])
        ->assertSessionHasErrors(['code' => INVALID_CODE]);

    expect(Device::sole()->status())->toBe('pairing');
});

it('a kijelzőnek szóló kódot a sorszámkiadó képernyőjén elutasítja', function () {
    $code = startPairing('display');

    $this->post(route('kiosk.pair'), ['code' => $code])
        ->assertSessionHasErrors(['code' => INVALID_CODE]);
});

it('a párosítás kijelentkezteti a böngészőben maradt személyzeti munkamenetet', function () {
    $code = startPairing('kiosk');
    $this->actingAs(User::factory()->staff()->create());

    $this->post(route('kiosk.pair'), ['code' => $code])->assertRedirect(route('kiosk.show'));

    $this->assertGuest();
});

it('öt hibás kód után egy percig a helyes kódot sem fogadja el', function () {
    $code = startPairing('kiosk');

    foreach (range(1, 5) as $attempt) {
        $this->post(route('kiosk.pair'), ['code' => 'AAAA-AAAA'])->assertSessionHasErrors('code');
    }

    $this->post(route('kiosk.pair'), ['code' => $code])
        ->assertSessionHasErrors(['code' => 'Túl sok hibás próbálkozás. Kérjük, várjon egy percet.']);

    $this->travel(61)->seconds();
    $this->post(route('kiosk.pair'), ['code' => $code])->assertRedirect(route('kiosk.show'));
});

it('naplózza a párosítást és az elutasítást a kód nélkül', function () {
    $code = startPairing('kiosk');
    Log::spy();

    $this->post(route('kiosk.pair'), ['code' => 'AAAA-AAAA']);
    $this->post(route('kiosk.pair'), ['code' => $code]);

    Log::shouldHaveReceived('warning')->with('device.pairing_rejected', Mockery::on(
        fn (array $context) => $context['profile'] === 'kiosk' && ! str_contains(json_encode($context), 'AAAA'),
    ))->once();
    Log::shouldHaveReceived('info')->with('device.paired', Mockery::on(
        fn (array $context) => $context['device_id'] === Device::sole()->id && ! str_contains(json_encode($context), str_replace('-', '', $code)),
    ))->once();
});

it('a nem párosított tablet a saját képernyőjén a kódmezőt kapja', function () {
    $this->get(route('kiosk.show'))
        ->assertInertia(fn (Assert $page) => $page->component('Sorszam/Kiosk')->where('state.kind', 'unpaired'));
    $this->get(route('display.show'))
        ->assertInertia(fn (Assert $page) => $page->component('Kijelzo/Display')->where('paired', false));
});

it('a párosított tablet a másik profil nézetéből a sajátjába kerül', function () {
    Device::factory()->paired('kiosk-token')->create();

    $this->withCookie(Device::COOKIE, 'kiosk-token')->get(route('display.show'))
        ->assertRedirect(route('kiosk.show'));
});

it('profilonként csak egy élő eszköz lehet', function () {
    Device::factory()->create(['profile' => DeviceProfile::Kiosk]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.devices.store'), ['profile' => 'kiosk'])
        ->assertSessionHasErrors(['profile' => 'Már van párosított Sorszámkiadó. Új párosítás előtt vonja vissza a hozzáférését.']);
});
