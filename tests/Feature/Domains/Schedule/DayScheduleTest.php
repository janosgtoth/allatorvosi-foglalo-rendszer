<?php

use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ClinicHours;
use App\Domains\Schedule\DayScheduleResolver;
use App\Domains\Schedule\Interval;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\Placement;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\StaffDaySchedule;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Europe/Budapest'));
});

function scheduleAt(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'Europe/Budapest');
}

/**
 * @param  list<Interval>  $intervals
 * @return list<string> helyi „HH:MM–HH:MM” alakban
 */
function scheduleSpans(array $intervals): array
{
    return array_map(fn (Interval $interval): string => $interval->start->format('H:i').'–'.$interval->end->format('H:i'), $intervals);
}

function scheduleDay(Staff $staff, string $date): StaffDaySchedule
{
    return app(DayScheduleResolver::class)->day($staff, scheduleAt($date));
}

/** A tesztminta nyitvatartása: H–P 10–20, Szo 10–12, V 18–20 (ATVETEL 02 · 3.). */
function sampleOpeningHours(): void
{
    foreach (range(1, 5) as $weekday) {
        OpeningHour::factory()->create(['weekday' => $weekday]);
    }

    OpeningHour::factory()->create(['weekday' => 6, 'end_time' => '12:00']);
    OpeningHour::factory()->create(['weekday' => 7, 'start_time' => '18:00', 'end_time' => '20:00']);
}

/**
 * Kitalált orvos: H–P 10–20 és Szo 10–12 műszak, hétköznaponként ismétlődő, közzétett online sáv $onlineFrom–20.
 *
 * @param  array<string, mixed>  $attributes
 */
function sampleDoctor(string $onlineFrom = '16:00', array $attributes = []): Staff
{
    $staff = Staff::factory()->create($attributes);

    foreach (range(1, 5) as $weekday) {
        ShiftRule::factory()->for($staff)->create(['weekday' => $weekday]);
    }

    ShiftRule::factory()->for($staff)->create(['weekday' => 6, 'end_time' => '12:00']);

    foreach (range(0, 4) as $offset) {
        ScheduleBlock::factory()->onlineWindow()->recurring()->for($staff)->create([
            'starts_on' => scheduleAt('2026-12-28')->addDays($offset)->toDateString(),
            'start_time' => $onlineFrom,
        ]);
    }

    return $staff;
}

it('a tesztminta hétköznapján 10-kor nyitva és dolgozik, a nyilvános sáv csak 16-tól él (ATVETEL 02 · 3.)', function () {
    sampleOpeningHours();
    $doctor = sampleDoctor();
    ScheduleBlock::factory()->onlineWindow()->draft()->for($doctor)->create([
        'starts_on' => '2027-01-13', 'start_time' => '10:00', 'end_time' => '12:00',
    ]);

    $day = scheduleDay($doctor, '2027-01-13');

    expect(app(ClinicHours::class)->isOpenAt(scheduleAt('2027-01-13 10:00')))->toBeTrue()
        ->and(scheduleSpans($day->opening))->toBe(['10:00–20:00'])
        ->and(scheduleSpans($day->shift))->toBe(['10:00–20:00'])
        ->and(scheduleSpans($day->working))->toBe(['10:00–20:00'])
        ->and(scheduleSpans($day->publicWindows))->toBe(['16:00–20:00']);
});

it('a hétvégi nyitvatartás nem ad nyilvános sávot', function (string $date, string $opening) {
    sampleOpeningHours();

    $day = scheduleDay(sampleDoctor(), $date);

    expect(scheduleSpans($day->opening))->toBe([$opening])
        ->and($day->publicWindows)->toBe([]);
})->with([
    'szombat' => ['2027-01-16', '10:00–12:00'],
    'vasárnap' => ['2027-01-17', '18:00–20:00'],
]);

it('a páratlan heti műszak az ISO 53. és 1. héten is él, a páros heteken nem (ATVETEL 02 · 4.)', function () {
    OpeningHour::factory()->create();
    $staff = Staff::factory()->create();
    ShiftRule::factory()->odd()->for($staff)->create(['end_time' => '14:00']);

    $days = app(DayScheduleResolver::class)->forStaff([$staff], scheduleAt('2026-12-21'), scheduleAt('2027-01-11'))[$staff->id];

    expect($days)->toHaveCount(22)
        ->and(collect($days)->reject(fn (StaffDaySchedule $day): bool => $day->shift === [])
            ->map(fn (StaffDaySchedule $day): array => scheduleSpans($day->shift))->all())
        ->toBe(['2026-12-28' => ['10:00–14:00'], '2027-01-04' => ['10:00–14:00']]);
});

it('egyedi műszak napján csak az él, és a szünet abból is kiesik', function () {
    OpeningHour::factory()->create();
    $staff = Staff::factory()->create();
    ShiftRule::factory()->odd()->for($staff)->create(['end_time' => '14:00']);
    ScheduleBlock::factory()->shiftOverride()->for($staff)->create(['starts_on' => '2027-01-04', 'start_time' => '12:00', 'end_time' => '15:00']);
    ScheduleBlock::factory()->for($staff)->create(['starts_on' => '2027-01-04', 'start_time' => '12:30', 'end_time' => '13:00']);

    $day = scheduleDay($staff, '2027-01-04');

    expect(scheduleSpans($day->shift))->toBe(['12:00–15:00'])
        ->and(scheduleSpans($day->working))->toBe(['12:00–12:30', '13:00–15:00'])
        ->and($day->unavailable)->toHaveCount(1)
        ->and($day->unavailable[0]['kind'])->toBe(ScheduleBlockKind::Break);
});

it('zárás vagy szabadság napján semmi nem marad, az egyedi műszak sem', function (string $absence) {
    OpeningHour::factory()->create();
    $staff = Staff::factory()->create();
    ShiftRule::factory()->odd()->for($staff)->create();
    ScheduleBlock::factory()->shiftOverride()->for($staff)->create(['starts_on' => '2027-01-04', 'start_time' => '12:00', 'end_time' => '15:00']);
    ScheduleBlock::factory()->onlineWindow()->for($staff)->create(['starts_on' => '2027-01-04']);

    match ($absence) {
        'closure' => ScheduleBlock::factory()->closure()->create(['starts_on' => '2027-01-04']),
        'leave' => ScheduleBlock::factory()->leave()->for($staff)->create(['starts_on' => '2027-01-03', 'ends_on' => '2027-01-05']),
    };

    $day = scheduleDay($staff, '2027-01-04');

    expect($day->working)->toBe([])
        ->and($day->publicWindows)->toBe([])
        ->and($day->unavailable[0]['kind'])->toBe(ScheduleBlockKind::from($absence));
})->with(['zárás' => 'closure', 'szabadság' => 'leave']);

it('az eltérő nyitvatartás felülírja a mintát, és a munkaidő arra szűkül', function () {
    OpeningHour::factory()->create();
    $staff = Staff::factory()->create();
    ShiftRule::factory()->for($staff)->create();
    ScheduleBlock::factory()->openingOverride()->create(['starts_on' => '2027-01-04', 'start_time' => '12:00', 'end_time' => '14:00']);

    $day = scheduleDay($staff, '2027-01-04');

    expect(scheduleSpans($day->opening))->toBe(['12:00–14:00'])
        ->and(scheduleSpans($day->working))->toBe(['12:00–14:00'])
        ->and(scheduleSpans(scheduleDay($staff, '2027-01-11')->opening))->toBe(['10:00–20:00']);
});

it('a belső sáv a céljával kiesik a nyilvános sávból, és nem egyesül az eltérő célú szomszédjával', function () {
    sampleOpeningHours();
    $doctor = sampleDoctor();
    $vaccination = Service::factory()->create(['name' => 'Oltás']);
    $clawTrim = Service::factory()->create(['name' => 'Karomvágás']);
    ScheduleBlock::factory()->internalWindow($vaccination)->for($doctor)->create(['starts_on' => '2027-01-13', 'start_time' => '17:00', 'end_time' => '18:00']);
    ScheduleBlock::factory()->internalWindow($vaccination)->for($doctor)->create(['starts_on' => '2027-01-13', 'start_time' => '10:00', 'end_time' => '11:00']);
    ScheduleBlock::factory()->internalWindow($clawTrim)->for($doctor)->create(['starts_on' => '2027-01-13', 'start_time' => '11:00', 'end_time' => '12:00']);

    $day = scheduleDay($doctor, '2027-01-13');

    expect(scheduleSpans($day->publicWindows))->toBe(['16:00–17:00', '18:00–20:00'])
        ->and(array_map(fn (array $window): array => [
            scheduleSpans([$window['interval']])[0], $window['targetServiceId'], $window['label'],
        ], $day->internalWindows))->toBe([
            ['10:00–11:00', $vaccination->id, 'Oltás'],
            ['11:00–12:00', $clawTrim->id, 'Karomvágás'],
            ['17:00–18:00', $vaccination->id, 'Oltás'],
        ]);
});

it('inaktív vagy online nem látható munkatárs nyilvános sávja nem jelenik meg', function (array $attributes) {
    sampleOpeningHours();
    $doctor = sampleDoctor('16:00', $attributes);

    expect(scheduleDay($doctor, '2027-01-13')->publicWindows)->toBe([]);
})->with([
    'inaktív' => [['active' => false]],
    'online nem látható' => [['online_visible' => false]],
]);

it('az óraátállítás napján is a helyi óra számít', function () {
    sampleOpeningHours();
    $doctor = sampleDoctor();
    $utc = fn (array $intervals): array => array_map(
        fn (Interval $interval): string => $interval->start->utc()->format('H:i').'Z–'.$interval->end->utc()->format('H:i').'Z',
        $intervals,
    );

    expect($utc(scheduleDay($doctor, '2027-03-28')->opening))->toBe(['16:00Z–18:00Z'])
        ->and($utc(scheduleDay($doctor, '2027-10-31')->opening))->toBe(['17:00Z–19:00Z'])
        ->and($utc(scheduleDay($doctor, '2027-03-29')->publicWindows))->toBe(['14:00Z–18:00Z']);

    ScheduleBlock::factory()->closure()->create(['starts_on' => '2027-03-28']);
    $closure = scheduleDay($doctor, '2027-03-28')->unavailable[0]['interval'];

    expect((int) $closure->start->diffInHours($closure->end))->toBe(23)
        ->and($closure->end->toDateTimeString())->toBe('2027-03-29 00:00:00');
});

/**
 * Szerda 2027-01-13: nyitva 10–20, a munkatárs 10–16 dolgozik, szünet 12:00–12:30, kategóriacélú belső sáv 14–15.
 *
 * @return array{staff: Staff, service: Service, other: Service}
 */
function placementSetup(): array
{
    OpeningHour::factory()->create(['weekday' => 3]);
    $staff = Staff::factory()->create();
    ShiftRule::factory()->for($staff)->create(['weekday' => 3, 'end_time' => '16:00']);
    $root = Category::factory()->create();
    $service = Service::factory()->for(Category::factory()->for($root, 'parent'))->create();
    $other = Service::factory()->create();
    $service->staff()->attach($staff);
    $other->staff()->attach($staff);
    ScheduleBlock::factory()->for($staff)->create(['starts_on' => '2027-01-13', 'start_time' => '12:00', 'end_time' => '12:30']);
    ScheduleBlock::factory()->internalWindow($root)->for($staff)->create(['starts_on' => '2027-01-13', 'start_time' => '14:00', 'end_time' => '15:00']);

    return compact('staff', 'service', 'other');
}

it('az elhelyezési szabály az idő szerinti első okot adja', function (string $which, string $from, string $to, ?string $reason) {
    $setup = placementSetup();

    expect(app(Placement::class)->check($setup['staff'], $setup[$which], scheduleAt("2027-01-13 {$from}"), scheduleAt("2027-01-13 {$to}")))
        ->toBe($reason);
})->with([
    'munkaidőben, az online sávon kívül' => ['service', '10:00', '10:20', null],
    'nyitás előtt kezdődik' => ['service', '09:50', '10:10', 'A rendelő ekkor zárva.'],
    'a műszak után' => ['service', '16:00', '16:20', 'A munkatárs ekkor nem dolgozik.'],
    'szünetbe lóg' => ['service', '11:50', '12:10', 'Szünet fedi.'],
    'általános vizit a belső sávba lóg' => ['other', '13:50', '14:10', 'Belső speciális sáv fedi.'],
    'leszármazott szolgáltatás a kategóriacélú sávba lóg' => ['service', '14:50', '15:10', 'Belső speciális sáv fedi.'],
    'leszármazott szolgáltatás a kategóriacélú sávban' => ['service', '14:00', '14:20', null],
    'más szolgáltatás a kategóriacélú sávban' => ['other', '14:00', '14:20', 'Belső speciális sáv fedi.'],
]);

it('az elhelyezési szabály a munkatársat, a szabadságot és a zárást is vizsgálja', function (string $case, string $reason) {
    ['staff' => $staff, 'service' => $service] = placementSetup();

    match ($case) {
        'inactive' => $staff->update(['active' => false]),
        'not-eligible' => $service->staff()->detach($staff),
        'leave' => ScheduleBlock::factory()->leave()->for($staff)->create(['starts_on' => '2027-01-13']),
        'closure' => ScheduleBlock::factory()->closure()->create(['starts_on' => '2027-01-13']),
    };

    expect(app(Placement::class)->check($staff, $service, scheduleAt('2027-01-13 10:00'), scheduleAt('2027-01-13 10:20')))
        ->toBe($reason);
})->with([
    'inaktív profil' => ['inactive', 'A munkatárs profilja inaktív.'],
    'nem jogosult' => ['not-eligible', 'A munkatárs nem végezheti ezt a vizitet.'],
    'szabadság' => ['leave', 'Szabadság fedi.'],
    'zárás' => ['closure', 'Zárás fedi.'],
]);

it('a következő nyitás péntek este szombat 10 óra, zárt szombatnál vasárnap 18 óra', function () {
    sampleOpeningHours();
    $hours = app(ClinicHours::class);
    $fridayEvening = scheduleAt('2027-01-15 20:05');

    expect($hours->isOpenAt($fridayEvening))->toBeFalse()
        ->and($hours->nextOpeningAfter($fridayEvening)?->toDateTimeString())->toBe('2027-01-16 10:00:00');

    ScheduleBlock::factory()->closure()->create(['starts_on' => '2027-01-16']);

    expect($hours->nextOpeningAfter($fridayEvening)?->toDateTimeString())->toBe('2027-01-17 18:00:00');
});

it('nyitvatartás nélkül a rendelő zárva, és nincs következő nyitás', function () {
    $hours = app(ClinicHours::class);
    $now = scheduleAt('2027-01-13 15:00');

    expect($hours->isOpenAt($now))->toBeFalse()
        ->and($hours->nextOpeningAfter($now))->toBeNull()
        ->and($hours->nextChangeAfter($now))->toBeNull();
});

it('a következő váltás nyitva a zárás, zárva a nyitás', function () {
    sampleOpeningHours();
    $hours = app(ClinicHours::class);

    expect($hours->isOpenAt(scheduleAt('2027-01-13 15:00')))->toBeTrue()
        ->and($hours->nextChangeAfter(scheduleAt('2027-01-13 15:00'))?->toDateTimeString())->toBe('2027-01-13 20:00:00')
        ->and($hours->isOpenAt(scheduleAt('2027-01-13 20:00')))->toBeFalse()
        ->and($hours->nextChangeAfter(scheduleAt('2027-01-13 20:05'))?->toDateTimeString())->toBe('2027-01-14 10:00:00');
});

it('30 nap 3 munkatárssal ugyanannyi lekérdezéssel fut, mint 1 nap 1 munkatárssal', function () {
    sampleOpeningHours();
    $staff = collect([sampleDoctor(), sampleDoctor(), sampleDoctor()]);
    $service = Service::factory()->create();

    foreach ($staff as $member) {
        ScheduleBlock::factory()->for($member)->create(['starts_on' => '2027-01-13']);
        ScheduleBlock::factory()->internalWindow($service)->for($member)->create(['starts_on' => '2027-01-13']);
    }

    $resolver = app(DayScheduleResolver::class);
    $queries = function (callable $resolve): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resolve();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $single = $queries(fn () => $resolver->forStaff($staff->take(1), scheduleAt('2027-01-13'), scheduleAt('2027-01-13')));
    $month = $queries(fn () => expect(collect($resolver->forStaff($staff, scheduleAt('2027-01-01'), scheduleAt('2027-01-30')))->flatten())
        ->toHaveCount(90));

    expect($month)->toBe($single);
});
