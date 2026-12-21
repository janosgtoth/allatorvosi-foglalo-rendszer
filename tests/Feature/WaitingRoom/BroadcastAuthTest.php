<?php

use App\Domains\Operations\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Valódi aláíró broadcaster hamis kulcsokkal; a csatornákat erre is fel kell venni (a rendszer a null-ra vette fel).
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    require base_path('routes/channels.php');

    $this->withServerVariables(['REMOTE_ADDR' => '192.168.10.20']);
});

function authorizeChannel(string $channel, ?string $deviceToken = null): TestResponse
{
    // A süti és a guard felhasználója a tesztesetben megmarad: minden kérés friss eszközzel indul (üres: nincs eszköz).
    auth('device')->forgetUser();

    return test()->withCredentials()->withCookie(Device::COOKIE, $deviceToken ?? '')->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-{$channel}"]);
}

it('a várólista csatornájára csak aktív munkatárs iratkozhat fel', function () {
    Device::factory()->paired('kiosk-token')->create();
    Device::factory()->display()->paired('display-token')->create();

    authorizeChannel('waiting-room.queue')->assertForbidden();
    authorizeChannel('waiting-room.queue', 'kiosk-token')->assertForbidden();
    authorizeChannel('waiting-room.queue', 'display-token')->assertForbidden();

    $this->actingAs(User::factory()->staff()->create());
    expect(authorizeChannel('waiting-room.queue')->assertOk()->json('auth'))->toStartWith('test-key:');
});

it('az inaktív fiók munkamenetét lezárja, aláírást nem kap', function () {
    $this->actingAs(User::factory()->staff()->inactive()->create());

    authorizeChannel('waiting-room.queue')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('a kijelző csatornájára csak a párosított, vissza nem vont kijelző iratkozhat fel', function () {
    Device::factory()->display()->paired('display-token')->create();
    Device::factory()->display()->paired('revoked-token')->revoked()->create();
    Device::factory()->paired('kiosk-token')->create();

    expect(authorizeChannel('waiting-room.display', 'display-token')->assertOk()->json('auth'))->toStartWith('test-key:');
    authorizeChannel('waiting-room.display', 'revoked-token')->assertForbidden();
    authorizeChannel('waiting-room.display', 'kiosk-token')->assertForbidden();
    authorizeChannel('waiting-room.display')->assertForbidden();

    $this->actingAs(User::factory()->staff()->create());
    authorizeChannel('waiting-room.display')->assertForbidden();
});
