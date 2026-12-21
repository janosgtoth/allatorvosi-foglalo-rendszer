<?php

use App\Console\Commands\CreateAdminCommand;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Staff\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Exception\InvalidOptionException;

uses(RefreshDatabase::class);

afterEach(fn () => putenv(CreateAdminCommand::PASSWORD_ENV));

it('interaktívan létrehozza az első admint rejtett jelszóval, foglalható profil nélkül', function () {
    $this->artisan('foglalo:admin')
        ->expectsQuestion('Név', 'Teszt Admin')
        ->expectsQuestion('E-mail-cím', 'Admin@Example.test')
        ->expectsQuestion('Jelszó (legalább 12 karakter)', 'hosszu-teszt-jelszo-1')
        ->expectsQuestion('Jelszó még egyszer', 'hosszu-teszt-jelszo-1')
        ->expectsConfirmation('Foglalható munkatársi profilt is készít?', 'no')
        ->expectsOutput('Admin fiók létrehozva: admin@example.test')
        ->assertSuccessful();

    $admin = User::where('email', 'admin@example.test')->sole();

    expect($admin->hasRole(StaffRole::Admin))->toBeTrue()
        ->and(Hash::check('hosszu-teszt-jelszo-1', $admin->password))->toBeTrue()
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and($admin->staff)->toBeNull();
});

it('nem interaktívan a jelszót a környezeti változóból veszi, és kérésre foglalható profilt is készít', function () {
    putenv(CreateAdminCommand::PASSWORD_ENV.'=hosszu-teszt-jelszo-2');

    $this->artisan('foglalo:admin', [
        '--name' => 'dr. Teszt Elek',
        '--email' => 'teszt.elek@example.test',
        '--bookable' => true,
        '--no-interaction' => true,
    ])->assertSuccessful();

    $admin = User::where('email', 'teszt.elek@example.test')->sole();

    expect($admin->hasRole(StaffRole::Admin))->toBeTrue()
        ->and($admin->staff->display_name)->toBe('dr. Teszt Elek');
});

it('nem fut le jelszó nélkül, alapjelszót nem használ', function () {
    $this->artisan('foglalo:admin', ['--name' => 'Teszt Admin', '--email' => 'admin@example.test', '--no-interaction' => true])
        ->expectsOutput('Adjon meg jelszót! Nem interaktív futásnál a FOGLALO_ADMIN_PASSWORD környezeti változóban.')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

it('rövid jelszóval nem fut le', function () {
    putenv(CreateAdminCommand::PASSWORD_ENV.'=password');

    $this->artisan('foglalo:admin', ['--name' => 'Teszt Admin', '--email' => 'admin@example.test', '--no-interaction' => true])
        ->expectsOutput('A jelszó legalább 12 karakter legyen.')
        ->assertFailed();

    expect(User::count())->toBe(0);
});

it('parancssori jelszó-argumentumot nem fogad el', function () {
    $this->artisan('foglalo:admin', ['--password' => 'hosszu-teszt-jelszo-3', '--no-interaction' => true]);
})->throws(InvalidOptionException::class);

it('az első adminnal az induló katalógust is betölti, meglévő katalógushoz nem nyúl', function () {
    putenv(CreateAdminCommand::PASSWORD_ENV.'=hosszu-teszt-jelszo-4');
    $options = ['--name' => 'Teszt Admin', '--no-interaction' => true];

    $this->artisan('foglalo:admin', [...$options, '--email' => 'elso@example.test'])->assertSuccessful();

    expect(Category::count())->toBe(4)
        ->and(Service::count())->toBe(6);

    Service::where('name', 'Oltás')->sole()->update(['archived_at' => now()]);
    $this->artisan('foglalo:admin', [...$options, '--email' => 'masodik@example.test'])->assertSuccessful();

    expect(Category::count())->toBe(4)
        ->and(Service::count())->toBe(6)
        ->and(Service::where('name', 'Oltás')->sole()->archived_at)->not->toBeNull();
});
