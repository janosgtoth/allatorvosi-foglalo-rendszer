<?php

use App\Console\Commands\DemoInstallCommand;
use App\Domains\Appointments\Appointment;
use App\Domains\Catalog\Service;
use App\Domains\Notifications\OutboxMail;
use App\Domains\Operations\Device;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Staff\Staff;
use App\Domains\Staff\StaffRole;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function demoMode(): void
{
    app()->detectEnvironment(fn (): string => 'demo');
}

/**
 * A telepítő egyszer kiírt jelszavai e-mail-cím szerint.
 *
 * @return array<string, string>
 */
function installDemo(): array
{
    expect(Artisan::call('foglalo:demo-install'))->toBe(0);
    preg_match_all('/([a-z.]+@example\.test)\s*\|\s*(\S+)\s*\|/', Artisan::output(), $matches, PREG_SET_ORDER);

    return collect($matches)->mapWithKeys(fn (array $match): array => [$match[1] => $match[2]])->all();
}

it('a telepítő demó módban betölti a demóadatot, és 1 admin + 2 orvos véletlen jelszót kap', function () {
    demoMode();

    $passwords = installDemo();

    expect(array_keys($passwords))->toEqualCanonicalizing([DemoInstallCommand::ADMIN_EMAIL, ...DemoInstallCommand::DOCTOR_EMAILS])
        ->and(array_unique($passwords))->toHaveCount(3);

    foreach ($passwords as $email => $password) {
        expect(strlen($password))->toBe(20)
            ->and(Hash::check($password, User::where('email', $email)->sole()->password))->toBeTrue();
    }

    expect(User::where('email', DemoInstallCommand::ADMIN_EMAIL)->sole()->hasRole(StaffRole::Admin))->toBeTrue()
        ->and(Appointment::count())->toBe(4);
});

it('a telepítő második futásra elutasít, és nem ír át jelszót', function () {
    demoMode();
    installDemo();
    $hashes = User::pluck('password', 'email');

    $this->artisan('foglalo:demo-install')
        ->expectsOutputToContain('Már van fiók az adatbázisban')
        ->assertFailed();

    expect(User::pluck('password', 'email'))->toEqual($hashes);
});

it('demó mód nélkül sem a telepítő, sem a visszaállítás nem fut', function (string $command) {
    $this->artisan($command)->expectsOutputToContain('csak demó módban (APP_ENV=demo) futhat')->assertFailed();

    expect(User::count())->toBe(0);
})->with(['foglalo:demo-install', 'foglalo:demo-reset']);

it('a visszaállítás megtartja a fiókokat a jelszavakkal és az eszközöket, minden mást demó-alapállapotra állít', function () {
    demoMode();
    installDemo();
    config(['services.mailpit.api_url' => 'http://mailpit:8025/mailpit']);
    Http::fake(['mailpit:8025/*' => Http::response()]);

    $accounts = User::pluck('password', 'email');
    $device = Device::factory()->create();
    Service::where('name', 'Oltás')->update(['name' => 'Átnevezett oltás']);
    // Az újraszámozott szolgáltatások között a régi alapérték más típusra mutatna: a visszaállítás kiüríti.
    Staff::query()->update(['default_service_id' => Service::where('name', 'Átnevezett oltás')->value('id')]);
    OpeningHour::query()->delete();
    $extra = Appointment::factory()->create();
    OutboxMail::factory()->for($extra)->create();

    $this->artisan('foglalo:demo-reset')->assertSuccessful();

    expect(User::pluck('password', 'email'))->toEqual($accounts)
        ->and(Device::whereKey($device->id)->exists())->toBeTrue()
        ->and(Service::where('name', 'Oltás')->exists())->toBeTrue()
        ->and(Service::where('name', 'Átnevezett oltás')->exists())->toBeFalse()
        ->and(OpeningHour::count())->toBe(7)
        ->and(Appointment::count())->toBe(4)
        ->and(Appointment::whereKey($extra->id)->exists())->toBeFalse()
        ->and(OutboxMail::count())->toBe(0)
        ->and(Staff::whereNotNull('default_service_id')->exists())->toBeFalse();

    Http::assertSent(fn ($request): bool => $request->method() === 'DELETE'
        && $request->url() === 'http://mailpit:8025/mailpit/api/v1/messages');
});

it('az éjszakai visszaállítás 03:00-kor (Budapest), csak demó módban ütemeződik', function () {
    $event = collect(app(Schedule::class)->events())
        ->sole(fn ($event): bool => str_contains((string) $event->command, 'foglalo:demo-reset'));

    expect($event->expression)->toBe('0 3 * * *')
        ->and($event->timezone)->toBe('Europe/Budapest')
        ->and($event->runsInEnvironment('demo'))->toBeTrue()
        ->and($event->runsInEnvironment('production'))->toBeFalse()
        ->and($event->runsInEnvironment('local'))->toBeFalse();
});
