<?php

use App\Domains\Schedule\ClinicSettings;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\WaitingRoom\KioskStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Nyitvatartás H–P 10–20 és szombaton 10–14. 2027-01-13 szerda, 01-15 péntek. */
function openClinicWeek(): void
{
    foreach (range(1, 5) as $weekday) {
        OpeningHour::factory()->create(['weekday' => $weekday]);
    }

    OpeningHour::factory()->create(['weekday' => 6, 'end_time' => '14:00']);
}

/** @return array<string, mixed> */
function kioskStatusAt(string $dateTime): array
{
    return app(KioskStatus::class)->current(CarbonImmutable::parse($dateTime, 'Europe/Budapest'));
}

it('nyitás előtt zárva, a következő nyitással; nyitáskor kész', function () {
    openClinicWeek();

    expect(kioskStatusAt('2027-01-13 09:59'))->toBe(['kind' => 'closed', 'nextOpeningAt' => '2027-01-13T10:00:00+01:00'])
        ->and(kioskStatusAt('2027-01-13 10:00'))->toBe(['kind' => 'ready']);
});

it('péntek zárás után a szombati nyitást írja ki', function () {
    openClinicWeek();

    expect(kioskStatusAt('2027-01-15 20:05'))->toBe(['kind' => 'closed', 'nextOpeningAt' => '2027-01-16T10:00:00+01:00']);
});

it('nyitvatartás nélkül zárva, következő nyitás nélkül', function () {
    expect(kioskStatusAt('2027-01-13 12:00'))->toBe(['kind' => 'closed', 'nextOpeningAt' => null]);
});

it('zárás napján zárva', function () {
    openClinicWeek();
    ScheduleBlock::factory()->closure()->create(['starts_on' => '2027-01-13']);

    expect(kioskStatusAt('2027-01-13 12:00'))->toBe(['kind' => 'closed', 'nextOpeningAt' => '2027-01-14T10:00:00+01:00']);
});

it('szünetben az admin szövegét adja, üres szövegnél az alapszöveget', function (?string $message, string $expected) {
    openClinicWeek();
    ClinicSettings::current()->fill(['kiosk_issuing_paused' => true, 'kiosk_paused_message' => $message])->save();

    expect(kioskStatusAt('2027-01-13 12:00'))->toBe(['kind' => 'paused', 'message' => $expected]);
})->with([
    'saját szöveg' => ['Ebédszünet 13 óráig.', 'Ebédszünet 13 óráig.'],
    'üres' => [null, 'A kódkiadás most szünetel.'],
]);

it('zárva és szünetben egyszerre a „Zárva” látszik (K8)', function () {
    openClinicWeek();
    ClinicSettings::current()->fill(['kiosk_issuing_paused' => true])->save();

    expect(kioskStatusAt('2027-01-13 20:00')['kind'])->toBe('closed');
});
