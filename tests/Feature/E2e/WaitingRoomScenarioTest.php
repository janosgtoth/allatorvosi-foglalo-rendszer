<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Operations\DevicePairing;
use App\Domains\Operations\DeviceProfile;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\E2e\WaitingRoomScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('a váróterem forgatókönyve mai, visszaigazolt vizitet ad reserved jeggyel, érvényes párosítókódokkal és kitalált címekkel', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00:30', 'Europe/Budapest'));

    $fixture = (new WaitingRoomScenario)->run();

    $appointment = Appointment::sole();
    expect($appointment->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appointment->starts_at->equalTo(CarbonImmutable::parse('2027-01-13 10:05', 'Europe/Budapest')))->toBeTrue()
        ->and($appointment->tickets()->sole()->status)->toBe(TicketStatus::Reserved)
        ->and($fixture['arrivalUrl'])->toContain('/erkezes/'.$appointment->public_id.'?v=');

    $pairing = app(DevicePairing::class);
    expect($pairing->redeem(DeviceProfile::Kiosk, $fixture['devices']['kiosk'], null))->not->toBeNull()
        ->and($pairing->redeem(DeviceProfile::Display, $fixture['devices']['display'], null))->not->toBeNull();

    expect([...User::pluck('email'), ...BookingDetails::pluck('email')])->toHaveCount(4)
        ->each->toEndWith('@example.test')
        ->and([$fixture['admin']['email'], $fixture['staff']['a']['email'], $fixture['staff']['b']['email']])
        ->toEqualCanonicalizing(User::pluck('email')->all());
});

it('az E2E-előkészítés más adatbázison semmit nem ír', function () {
    DB::connection()->setDatabaseName('foglalo');

    try {
        $this->artisan('foglalo:e2e-prepare', ['scenario' => 'WaitingRoom'])
            ->expectsOutputToContain('csak a(z) foglalo_test adatbázison futhat')
            ->assertFailed()
            ->run();
    } finally {
        DB::connection()->setDatabaseName('foglalo_test');
    }

    expect(User::count())->toBe(0);
});
