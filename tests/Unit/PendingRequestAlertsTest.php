<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\PendingRequestAlerts;
use App\Domains\Schedule\ScheduleBlock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // Hétköznap 8–12 és 14–20: szerdán és csütörtökön (2027. január 13–14.) eltérő nyitvatartásként; az időzített bejegyzés egynapos.
    foreach (['2027-01-13', '2027-01-14'] as $day) {
        foreach ([['08:00', '12:00'], ['14:00', '20:00']] as [$start, $end]) {
            ScheduleBlock::factory()->openingOverride()->create(['starts_on' => $day, 'start_time' => $start, 'end_time' => $end]);
        }
    }
});

function requestCreatedAt(string $local, AppointmentStatus $status = AppointmentStatus::Pending): Appointment
{
    return Appointment::factory()->at('2027-01-20 16:00')->create([
        'status' => $status,
        'created_at' => CarbonImmutable::parse($local, 'Europe/Budapest')->utc(), // a created_at időzóna nélküli, UTC-ben tárolt
    ]);
}

/** @return list<int> */
function overdueIdsAt(string $local): array
{
    return app(PendingRequestAlerts::class)->overdue(CarbonImmutable::parse($local, 'Europe/Budapest'))->pluck('id')->all();
}

it('napközben két nyitott óra után esedékes', function () {
    $request = requestCreatedAt('2027-01-13 09:00');

    expect(overdueIdsAt('2027-01-13 10:59'))->toBe([])
        ->and(overdueIdsAt('2027-01-13 11:00'))->toBe([$request->id]);
});

it('az ebédszünet nem számít', function () {
    $request = requestCreatedAt('2027-01-13 11:30');

    expect(overdueIdsAt('2027-01-13 15:29'))->toBe([])
        ->and(overdueIdsAt('2027-01-13 15:30'))->toBe([$request->id]);
});

it('zárás előtt érkezett kérelem másnap nyitás után esedékes', function () {
    $request = requestCreatedAt('2027-01-13 19:30');

    expect(overdueIdsAt('2027-01-14 09:29'))->toBe([])
        ->and(overdueIdsAt('2027-01-14 09:30'))->toBe([$request->id]);
});

it('zárt időben érkezett kérelemnél a nyitástól számol, és csak a küszöbig érkezetteket adja, a legrégebbit elöl', function () {
    $later = requestCreatedAt('2027-01-13 12:30');
    $earlier = requestCreatedAt('2027-01-13 11:50');
    requestCreatedAt('2027-01-13 14:01');

    expect(overdueIdsAt('2027-01-13 15:59'))->toBe([$earlier->id])
        ->and(overdueIdsAt('2027-01-13 16:00'))->toBe([$earlier->id, $later->id]);
});

it('az elbírált kérelem soha nem esedékes', function () {
    requestCreatedAt('2027-01-13 09:00', AppointmentStatus::Confirmed);

    expect(overdueIdsAt('2027-01-14 19:00'))->toBe([]);
});
