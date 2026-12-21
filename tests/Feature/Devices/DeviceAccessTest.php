<?php

use App\Domains\Operations\Device;
use App\Domains\Operations\DeviceProfile;
use App\Domains\Schedule\OpeningHour;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('a kijelző a saját végpontján adatot kap, a sorszámkiadóén 403-at', function () {
    Device::factory()->display()->paired('display-token')->create();

    $this->withCredentials()->withCookie(Device::COOKIE, 'display-token')->getJson(route('display.state'))
        ->assertOk()
        ->assertJson(['current' => null, 'history' => []]);

    $this->withCredentials()->withCookie(Device::COOKIE, 'display-token')->postJson(route('kiosk.tickets.store'))
        ->assertForbidden();
});

it('a sorszámkiadó a saját végpontján kódot kap, a kijelzőén 403-at', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 12:00', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);
    Device::factory()->paired('kiosk-token')->create();

    $this->withCredentials()->withCookie(Device::COOKIE, 'kiosk-token')->postJson(route('kiosk.tickets.store'), ['requestKey' => fake()->uuid()])
        ->assertOk()
        ->assertJson(['kind' => 'issued']);

    $this->withCredentials()->withCookie(Device::COOKIE, 'kiosk-token')->getJson(route('display.state'))
        ->assertForbidden();
});

it('visszavonás után ugyanaz a süti mindkét végponton 401-et kap', function (DeviceProfile $profile) {
    $device = Device::factory()->paired('old-token')->create(['profile' => $profile]);
    $admin = User::factory()->admin()->create();
    $ownEndpoint = $profile === DeviceProfile::Display
        ? fn () => $this->withCredentials()->withCookie(Device::COOKIE, 'old-token')->getJson(route('display.state'))
        : fn () => $this->withCredentials()->withCookie(Device::COOKIE, 'old-token')->postJson(route('kiosk.tickets.store'), ['requestKey' => fake()->uuid()]);
    expect($ownEndpoint()->status())->toBe(200);

    $this->actingAs($admin)->post(route('admin.devices.revoke', $device))->assertRedirect(route('admin.devices.index'));
    auth()->logout();

    $this->withCredentials()->withCookie(Device::COOKIE, 'old-token')->getJson(route('display.state'))->assertUnauthorized();
    $this->withCredentials()->withCookie(Device::COOKIE, 'old-token')->postJson(route('kiosk.tickets.store'))->assertUnauthorized();
    expect($device->refresh()->status())->toBe('revoked');
})->with(['kijelző' => DeviceProfile::Display, 'sorszámkiadó' => DeviceProfile::Kiosk]);

it('ismeretlen vagy hiányzó süti 401-et kap', function () {
    $this->getJson(route('display.state'))->assertUnauthorized();
    $this->withCredentials()->withCookie(Device::COOKIE, 'nincs-ilyen')->postJson(route('kiosk.tickets.store'))->assertUnauthorized();
});

it('frissíti az utolsó kapcsolat idejét', function () {
    $device = Device::factory()->display()->paired('display-token')->create(['last_seen_at' => now()->subHour()]);

    $this->withCredentials()->withCookie(Device::COOKIE, 'display-token')->getJson(route('display.state'))->assertOk();

    expect($device->refresh()->last_seen_at->diffInSeconds(now()))->toBeLessThan(5);
});
