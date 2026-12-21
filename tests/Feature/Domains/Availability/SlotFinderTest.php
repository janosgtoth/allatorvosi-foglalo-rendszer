<?php

use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Availability\Slot;
use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\Placement;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
});

function sfDate(string $date = Atvetel03Day::DATE): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'Europe/Budapest');
}

function sfAt(string $local): CarbonImmutable
{
    return CarbonImmutable::parse($local, 'Europe/Budapest');
}

/**
 * @param  list<Slot>  $slots
 * @return list<string> HH:MM, budapesti idő
 */
function sfTimes(array $slots): array
{
    return array_map(fn (Slot $slot): string => $slot->startsAt->setTimezone('Europe/Budapest')->format('H:i'), $slots);
}

/**
 * @param  list<Slot>  $slots
 * @return list<string> "staffId HH:MM"
 */
function sfStaffTimes(array $slots): array
{
    return array_map(fn (Slot $slot): string => $slot->staffId.' '.$slot->startsAt->setTimezone('Europe/Budapest')->format('H:i'), $slots);
}

/** @return list<string> */
function sfPublic(Service $service, ?Staff $staff = null, string $date = Atvetel03Day::DATE): array
{
    return sfTimes(app(SlotFinder::class)->publicStarts($service, $staff, sfDate($date)));
}

/** @return list<string> */
function sfStaff(Service $service, Staff $staff, string $date = Atvetel03Day::DATE): array
{
    return sfTimes(app(SlotFinder::class)->staffStarts($service, $staff, sfDate($date)));
}

it('az ATVETEL 03 táblázatát pontosan adja a nyilvános csatornán', function () {
    $day = Atvetel03Day::create();

    expect(sfPublic($day->vaccination))->toBe(['16:00', '16:10', '16:20', '16:30', '18:20', '18:30', '18:40', '18:50'])
        ->and(sfPublic($day->examination))->toBe(['16:00', '16:10', '16:20', '18:20', '18:30', '18:40'])
        ->and(sfPublic($day->control))->toBe(['16:00', '16:10', '18:20', '18:30'])
        ->and(sfPublic($day->surgery))->toBe([])
        ->and(app(SlotFinder::class)->earliestPublic($day->surgery))->toBe([])
        ->and(app(SlotFinder::class)->nextPublicDate($day->surgery, null, sfDate('2027-01-11')))->toBeNull();
});

it('a speciális sávot csak a célja szerinti vizit kapja a személyzeti csatornán', function () {
    $day = Atvetel03Day::create();
    $control = sfStaff($day->control, $day->staffA);

    expect(sfStaff($day->surgery, $day->staffA))->toBe(['17:00'])
        ->and($control)->toContain('10:00', '16:10', '18:20')
        ->and(array_filter($control, fn (string $time): bool => $time >= '17:00' && $time <= '17:50'))->toBe([]);
});

it('minden személyzeti kezdés átmegy a Placement ellenőrzésén', function () {
    $day = Atvetel03Day::create();
    $finder = app(SlotFinder::class);
    $placement = app(Placement::class);

    foreach ([$day->vaccination, $day->examination, $day->control, $day->surgery, $day->medicinePurchase] as $service) {
        $slots = $finder->staffStarts($service, $day->staffA, sfDate());
        expect($slots)->not->toBeEmpty();

        foreach ($slots as $slot) {
            expect($placement->check($day->staffA, $service, $slot->startsAt, $slot->endsAt))->toBeNull();
        }
    }
});

it('az 5 perces vizit a saját hosszával lép, és a 16:05-ös foglalás elveszi a 16:00-s 10 perces kezdést (K1)', function () {
    $day = Atvetel03Day::create();
    $medicine = sfPublic($day->medicinePurchase);

    expect($medicine)->toHaveCount(16)
        ->and(array_slice($medicine, 0, 8))->toBe(['16:00', '16:05', '16:10', '16:15', '16:20', '16:25', '16:30', '16:35'])
        ->and(array_slice($medicine, 8))->toBe(['18:20', '18:25', '18:30', '18:35', '18:40', '18:45', '18:50', '18:55']);

    $day->book($day->medicinePurchase, '2027-01-13 16:05');

    expect(sfPublic($day->vaccination))->not->toContain('16:00')
        ->and(sfPublic($day->medicinePurchase))->toContain('16:00')->not->toContain('16:05');
});

it('a 16:10-es 30 perces kezdést elfogadja, a többit a spec szövegével elutasítja (1. pont)', function () {
    $day = Atvetel03Day::create();
    $finder = app(SlotFinder::class);

    $finder->assertAvailable($day->control, $day->staffA, sfAt('2027-01-13 16:10'), Channel::Public);

    foreach (['16:20', '16:05', '17:00', '15:50'] as $time) {
        expect(fn () => $finder->assertAvailable($day->control, $day->staffA, sfAt("2027-01-13 {$time}"), Channel::Public))
            ->toThrow(SlotUnavailable::class, 'Ez az időpont már nem foglalható. Kérjük, válasszon másikat!');
    }
});

it('az elutasított kérelem helyét a következő számítás már kínálja (2. pont)', function () {
    $day = Atvetel03Day::create();
    $day->pendingRequest->update(['status' => AppointmentStatus::Rejected]);

    expect(sfPublic($day->vaccination))->toContain('18:00', '18:10')
        ->and(sfPublic($day->control))->toBe(['16:00', '16:10', '18:00', '18:10', '18:20', '18:30']);
});

it('munkatársanként az első kezdést adja a legkorábbi keresésben (3. pont)', function (?string $windowB, array $expected) {
    $day = Atvetel03Day::create();
    $staffB = $windowB === null ? null : $day->withSecondStaff($windowB);
    $names = [$day->staffA->id => 'A', $staffB?->id => 'B'];

    expect(array_map(
        fn (Slot $slot): string => $names[$slot->staffId].' '.$slot->startsAt->setTimezone('Europe/Budapest')->format('Y-m-d H:i'),
        app(SlotFinder::class)->earliestPublic($day->examination),
    ))->toBe($expected);
})->with([
    'csak A' => [null, ['A 2027-01-13 16:00']],
    'B 15:50-kor kezd' => ['15:50', ['B 2027-01-13 15:50', 'A 2027-01-13 16:00']],
    'holtverseny 16:00-kor' => ['16:00', ['A 2027-01-13 16:00', 'B 2027-01-13 16:00']],
]);

it('a nem jogosult munkatárs korábbi sávja nem számít', function () {
    $day = Atvetel03Day::create();
    $staffC = Staff::factory()->create();
    ShiftRule::factory()->for($staffC)->create(['weekday' => 3]);
    $day->publishOnlineWindow(Atvetel03Day::DATE, '15:00', '16:30', $staffC);

    expect(sfStaffTimes(app(SlotFinder::class)->earliestPublic($day->examination)))->toBe(["{$day->staffA->id} 16:00"]);
});

it('az 5 perces holtversenyben és „Bárki” választásnál mindkét munkatársat adja', function () {
    $day = Atvetel03Day::create();
    $staffB = $day->withSecondStaff('16:00');
    $day->book($day->medicinePurchase, '2027-01-13 16:00');
    $day->book($day->medicinePurchase, '2027-01-13 16:00', $staffB);
    [$a, $b] = [$day->staffA->id, $staffB->id];

    expect(sfStaffTimes(app(SlotFinder::class)->earliestPublic($day->medicinePurchase)))->toBe(["{$a} 16:05", "{$b} 16:05"])
        ->and(array_slice(sfStaffTimes(app(SlotFinder::class)->publicStarts($day->vaccination, null, sfDate())), 0, 5))
        ->toBe(["{$a} 16:10", "{$b} 16:10", "{$a} 16:20", "{$b} 16:20", "{$a} 16:30"]);
});

it('a kézi kérelmet az előző előjegyzési munkanap határidejéig kínálja (K4)', function (bool $tuesdayClosed, array $expected) {
    $this->travelTo(sfAt('2027-01-11 18:01'));
    $day = Atvetel03Day::create();

    if ($tuesdayClosed) {
        ScheduleBlock::factory()->closure()->create(['starts_on' => '2027-01-12']);
    }

    expect(sfPublic($day->examination))->toBe($expected);
})->with([
    'zárt kedd' => [true, ['18:20', '18:30', '18:40']],
    'nyitott kedd' => [false, ['16:00', '16:10', '16:20', '18:20', '18:30', '18:40']],
]);

it('ugyanaznap az automatikus foglalás 60 perces előzetes határát tartja', function () {
    $this->travelTo(sfAt('2027-01-13 15:30'));
    $day = Atvetel03Day::create();

    expect(sfPublic($day->vaccination)[0])->toBe('16:30');
});

it('a foglalási ablak határán a horizonig kínál', function () {
    $day = Atvetel03Day::create();
    $finder = app(SlotFinder::class);
    $horizon = $finder->publicHorizon();

    $day->publishOnlineWindow('2027-02-10', '16:00', '19:00');
    expect(sfPublic($day->vaccination, null, '2027-02-10'))->not->toBeEmpty()
        ->and($finder->nextPublicDate($day->vaccination, null, sfDate('2027-02-09'))?->toDateString())->toBe('2027-02-10')
        ->and([$horizon['first']->toDateString(), $horizon['last']->toDateString()])->toBe(['2027-01-11', '2027-02-10']);

    $day->publishOnlineWindow('2027-01-18', '16:00', '19:00');
    expect($finder->nextPublicDate($day->vaccination, null, sfDate())?->toDateString())->toBe('2027-01-18');
});

it('a horizonon túli napot nem kínálja', function () {
    $day = Atvetel03Day::create();
    $day->publishOnlineWindow('2027-02-11', '16:00', '19:00');

    expect(sfPublic($day->vaccination, null, '2027-02-11'))->toBe([])
        ->and(app(SlotFinder::class)->nextPublicDate($day->vaccination, null, sfDate('2027-02-09')))->toBeNull();
});

it('átfoglalásnál a saját régi vizit nem foglalt idő, archivált szolgáltatásnál sem', function () {
    $day = Atvetel03Day::create();
    $visit = $day->book($day->control, '2027-01-13 16:00');
    $finder = app(SlotFinder::class);

    expect(sfStaff($day->control, $day->staffA))->not->toContain('16:00')->not->toContain('16:10')
        ->and(sfTimes($finder->staffStarts($day->control, $day->staffA, sfDate(), $visit)))->toContain('16:00', '16:10');

    $day->control->update(['archived_at' => now()]);

    expect($finder->staffStarts($day->control, $day->staffA, sfDate()))->toBe([])
        ->and($finder->staffStarts($day->control, $day->staffA, sfDate(), $visit))->not->toBeEmpty();
});

it('a kezdést nyári és téli időszámításban is helyi falióra szerint adja', function (string $now, string $date, string $expected) {
    $this->travelTo(sfAt($now));
    $day = Atvetel03Day::create();
    OpeningHour::factory()->create(['weekday' => 7, 'start_time' => '18:00', 'end_time' => '20:00']);
    ShiftRule::factory()->for($day->staffA)->create(['weekday' => 7, 'start_time' => '18:00', 'end_time' => '20:00']);
    $day->publishOnlineWindow($date, '18:00', '20:00');

    expect(app(SlotFinder::class)->publicStarts($day->vaccination, null, sfDate($date))[0]->toArray()['startsAt'])->toBe($expected);
})->with([
    'tavaszi váltás' => ['2027-03-20 10:00', '2027-03-28', '2027-03-28T18:00:00+02:00'],
    'őszi váltás' => ['2027-10-25 10:00', '2027-10-31', '2027-10-31T18:00:00+01:00'],
]);

it('a PHP alapértelmezett időzónájától független', function () {
    $day = Atvetel03Day::create();
    $original = date_default_timezone_get();
    date_default_timezone_set('America/New_York');

    try {
        expect(sfPublic($day->vaccination))->toBe(['16:00', '16:10', '16:20', '16:30', '18:20', '18:30', '18:40', '18:50']);
    } finally {
        date_default_timezone_set($original);
    }
});

it('a rejtett munkatárs nyilvánosan nem kínál, az inaktív a személyzeti csatornán sem', function () {
    $day = Atvetel03Day::create();
    $staffB = $day->withSecondStaff('15:50');

    $staffB->update(['online_visible' => false]);
    expect(sfPublic($day->vaccination))->not->toContain('15:50')
        ->and(sfStaff($day->vaccination, $staffB))->not->toBeEmpty();

    $staffB->update(['online_visible' => true, 'active' => false]);
    expect(sfPublic($day->vaccination))->not->toContain('15:50')
        ->and(sfStaff($day->vaccination, $staffB->refresh()))->toBe([]);
});

it('a legkorábbi keresés és a napi kínálat lekérdezésszáma nem nő a munkatársakkal és a szolgáltatásokkal', function () {
    $day = Atvetel03Day::create();
    $finder = app(SlotFinder::class);
    $queries = function (Closure $call): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $call();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $oneStaff = $queries(fn () => $finder->earliestPublic($day->examination));
    $day->withSecondStaff('15:50');
    $day->withSecondStaff('16:00');
    $oneService = $queries(fn () => $finder->staffDayOptions($day->staffA, sfDate(), [$day->control]));
    $allServices = Service::all();

    expect($queries(fn () => $finder->earliestPublic($day->examination)))->toBe($oneStaff)
        ->and($queries(fn () => $finder->staffDayOptions($day->staffA, sfDate(), $allServices)))->toBe($oneService);
});

it('nem pozitív rácslépésnél egyértelmű hibát ad végtelen ciklus helyett', function (int $grid) {
    config(['clinic.booking.grid_minutes' => $grid]);
    $day = Atvetel03Day::create();

    expect(fn () => sfPublic($day->vaccination))
        ->toThrow(InvalidArgumentException::class, 'BOOKING_GRID_MINUTES');
})->with([0, -10]);

it('a napi nézet bookingOptions propja a személyzeti kínálatot adja', function () {
    $day = Atvetel03Day::create();

    $this->actingAs($day->staffA->user)->get(route('staff.day', ['datum' => Atvetel03Day::DATE]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where("bookingOptions.{$day->control->id}", function ($options) use ($day): bool {
                $starts = collect($options)->pluck('startsAt');

                return $starts->contains('2027-01-13T16:00:00+01:00')
                    && ! $starts->contains('2027-01-13T17:00:00+01:00')
                    && collect($options)->first() === [
                        'startsAt' => '2027-01-13T10:00:00+01:00',
                        'endsAt' => '2027-01-13T10:30:00+01:00',
                        'staffId' => $day->staffA->id,
                        'durationMin' => 30,
                    ];
            })
            ->has("bookingOptions.{$day->surgery->id}", 1)
            ->where("bookingOptions.{$day->surgery->id}.0.startsAt", '2027-01-13T17:00:00+01:00'));
});
