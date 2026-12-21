<?php

use App\Domains\Operations\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('a vendéget a bejelentkezésre küldi', function () {
    $this->get(route('admin.devices.index'))->assertRedirect(route('login'));
});

it('a munkatárs nem indíthat párosítást és nem kezelheti az eszközöket', function (string $method, Closure $url) {
    $device = Device::factory()->create();

    $this->actingAs(User::factory()->staff()->create())->{$method}($url($device), ['profile' => 'kiosk'])
        ->assertForbidden();

    expect(Device::count())->toBe(1)->and($device->refresh()->revoked_at)->toBeNull();
})->with([
    'lista' => ['get', fn () => route('admin.devices.index')],
    'párosítás indítása' => ['post', fn () => route('admin.devices.store')],
    'visszavonás' => ['post', fn (Device $device) => route('admin.devices.revoke', $device)],
    'megszakítás' => ['delete', fn (Device $device) => route('admin.devices.destroy', $device)],
    'ajtómatrica' => ['get', fn () => route('admin.devices.sticker')],
]);

it('az admin párosítást indít, és a kódot csak egyszer mutatja meg', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.devices.store'), ['profile' => 'display'])
        ->assertRedirect(route('admin.devices.index'));

    $this->actingAs($admin)->get(route('admin.devices.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Devices')
            ->where('devices.0.profile', 'display')
            ->where('devices.0.name', 'Várótermi kijelző')
            ->where('devices.0.status', 'pairing')
            ->where('devices.0.pairing.code', fn (string $code) => preg_match('/^[ACDEFHJKMNPRTUVWXY34679]{4}-[ACDEFHJKMNPRTUVWXY34679]{4}$/', $code) === 1)
            ->has('devices.0.pairing.expiresAt'));

    $this->actingAs($admin)->get(route('admin.devices.index'))
        ->assertInertia(fn (Assert $page) => $page->where('devices.0.pairing.code', null));

    expect(Device::sole()->pairing_expires_at->diffInMinutes(now(), absolute: true))->toBeGreaterThan(9.9);
});

it('a párosításra váró eszközt megszakítja, a párosítottat nem', function () {
    $admin = User::factory()->admin()->create();
    $pending = Device::factory()->create(['token_hash' => null, 'paired_at' => null, 'pairing_expires_at' => now()->addMinutes(10)]);

    $this->actingAs($admin)->delete(route('admin.devices.destroy', $pending))->assertRedirect(route('admin.devices.index'));
    expect(Device::count())->toBe(0);

    $paired = Device::factory()->create();
    $this->actingAs($admin)->delete(route('admin.devices.destroy', $paired))->assertNotFound();
});

it('megmutatja az utolsó kapcsolatot és a visszavont eszközöket', function () {
    $this->travelTo(now()->setTimezone('Europe/Budapest')->setDate(2027, 1, 13)->setTime(16, 6));
    Device::factory()->revoked()->create(['last_seen_at' => now()->subDay()]);
    Device::factory()->create(['last_seen_at' => now()]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.devices.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('devices.0.status', 'revoked')
            ->where('devices.1.status', 'paired')
            ->where('devices.1.lastSeenAt', '2027-01-13T16:06:00+01:00')
            ->where('stickerHref', route('admin.devices.sticker')));
});
