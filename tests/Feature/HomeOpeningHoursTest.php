<?php

use App\Domains\Availability\SlotFinder;
use App\Domains\Schedule\ClinicHours;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

/** Demó-visszajelzés 12: nyitvatartás a gazdi főoldalán, közelgő eltérések, ünnepnapi zárás. */
beforeEach(function () {
    // 2026-12-15 kedd, a horizont (30 nap) vége 2027-01-14.
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Europe/Budapest'));
});

/** H–P 10–20, Szo 10–12, V 18–20 (KOVETELMENYEK 3.). */
function homeOpeningHours(): void
{
    foreach (range(1, 5) as $weekday) {
        OpeningHour::factory()->create(['weekday' => $weekday, 'start_time' => '10:00', 'end_time' => '20:00']);
    }

    OpeningHour::factory()->create(['weekday' => 6, 'start_time' => '10:00', 'end_time' => '12:00']);
    OpeningHour::factory()->create(['weekday' => 7, 'start_time' => '18:00', 'end_time' => '20:00']);
}

function homeProp(string $key): mixed
{
    $prop = null;
    test()->get('/')->assertOk()->assertInertia(function (Assert $page) use ($key, &$prop) {
        $prop = $page->toArray()['props'][$key];
    });

    return $prop;
}

it('a heti mintát az azonos idejű szomszédos napokat összevonva adja', function () {
    homeOpeningHours();

    expect(homeProp('openingHours'))->toBe([
        ['days' => 'Hétfő–péntek', 'hours' => '10–20'],
        ['days' => 'Szombat', 'hours' => '10–12'],
        ['days' => 'Vasárnap', 'hours' => '18–20'],
    ]);
});

it('a hiányzó napot zárvaként mutatja, a perceket kiírja, nyitvatartás nélkül üres', function () {
    expect(homeProp('openingHours'))->toBe([]);

    OpeningHour::factory()->create(['weekday' => 1, 'start_time' => '09:30', 'end_time' => '12:00']);
    OpeningHour::factory()->create(['weekday' => 3, 'start_time' => '09:30', 'end_time' => '12:00']);

    expect(homeProp('openingHours'))->toBe([
        ['days' => 'Hétfő', 'hours' => '9:30–12'],
        ['days' => 'Kedd', 'hours' => 'zárva'],
        ['days' => 'Szerda', 'hours' => '9:30–12'],
        ['days' => 'Csütörtök–vasárnap', 'hours' => 'zárva'],
    ]);
});

it('a heti minta páros és páratlan héten ugyanaz, mert csak a műszak függ a héttől', function () {
    homeOpeningHours();
    $staff = Staff::factory()->create();
    ShiftRule::factory()->odd()->for($staff)->create(['weekday' => 6, 'start_time' => '10:00', 'end_time' => '12:00']);

    $oddWeek = homeProp('openingHours');
    $this->travel(7)->days();

    expect(homeProp('openingHours'))->toBe($oddWeek)
        ->and($oddWeek[1])->toBe(['days' => 'Szombat', 'hours' => '10–12']);
});

it('a horizonton belüli zárást és eltérő nyitvatartást listázza, a horizonton kívülit és a munkatársét nem', function () {
    homeOpeningHours();
    ScheduleBlock::factory()->closure()->create(['starts_on' => '2026-12-24', 'ends_on' => '2026-12-26']);
    ScheduleBlock::factory()->openingOverride()->create(['starts_on' => '2026-12-30', 'start_time' => '10:00', 'end_time' => '12:00']);
    ScheduleBlock::factory()->closure()->create(['starts_on' => '2026-12-31', 'ends_on' => '2027-01-01']);
    ScheduleBlock::factory()->closure()->create(['starts_on' => '2027-01-15', 'ends_on' => '2027-01-15']);
    ScheduleBlock::factory()->leave()->for(Staff::factory())->create(['starts_on' => '2026-12-28', 'ends_on' => '2026-12-28']);

    expect(homeProp('openingExceptions'))->toBe([
        ['days' => 'December 24–26.', 'hours' => 'zárva'],
        ['days' => 'December 30.', 'hours' => '10–12'],
        ['days' => 'December 31. – január 1.', 'hours' => 'zárva'],
    ]);
});

it('eltérés nélkül az eltérés-lista üres', function () {
    homeOpeningHours();

    expect(homeProp('openingExceptions'))->toBe([]);
});

it('ünnepnapi zárás napján nincs online időpont, és a rendelő zárva', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    $day = Atvetel03Day::create();
    $date = CarbonImmutable::parse(Atvetel03Day::DATE, 'Europe/Budapest');
    $slots = fn (): array => app(SlotFinder::class)->publicStarts($day->vaccination, null, $date);
    $isOpen = fn (): bool => app(ClinicHours::class)->isOpenAt($date->setTime(16, 0));

    expect($slots())->not->toBe([])->and($isOpen())->toBeTrue();

    ScheduleBlock::factory()->closure()->create(['starts_on' => Atvetel03Day::DATE, 'ends_on' => Atvetel03Day::DATE]);

    expect($slots())->toBe([])->and($isOpen())->toBeFalse();
});
