<?php

use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    $this->day = Atvetel03Day::create();
});

/**
 * @return array<string, mixed>
 */
function slotsQuery(Service $service, Staff|string $staff = 'barki', ?string $date = Atvetel03Day::DATE): array
{
    return array_filter([
        'szolgaltatas' => $service->id,
        'munkatars' => $staff instanceof Staff ? $staff->id : $staff,
        'nap' => $date,
    ]);
}

/**
 * @param  list<array<string, mixed>>  $slots
 * @return list<string> "staffId HH:MM", budapesti idő
 */
function slotTimes(array $slots): array
{
    return array_map(fn (array $slot): string => $slot['staffId'].' '.CarbonImmutable::parse($slot['startsAt'])->setTimezone('Europe/Budapest')->format('H:i'), $slots);
}

/**
 * @param  list<array<string, mixed>>  $slots
 * @param  bool  $anyone  „Bárki” lista vagy legkorábbi találat: a hivatkozás `mod=barki`-t hordoz.
 */
function expectDetailsHrefs(Service $service, array $slots, bool $anyone): void
{
    foreach ($slots as $slot) {
        expect($slot['href'])->toBe(route('booking.details', [
            'szolgaltatas' => $service->id,
            'munkatars' => $slot['staffId'],
            'kezdes' => $slot['startsAt'],
            ...($anyone ? ['mod' => 'barki'] : []),
        ]));
    }
}

it('a „Bárki” kínálat pontosan az ATVETEL 03 táblázata, a foglalási adatlapra mutató hivatkozásokkal', function (string $service, array $times) {
    $service = $this->day->{$service};

    $this->get(route('booking.slots', slotsQuery($service)))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Gazdi/ChooseSlot')
            ->where('date', Atvetel03Day::DATE)
            ->where('slots', function ($slots) use ($service, $times): bool {
                expect(slotTimes($slots->all()))->toBe(array_map(fn (string $time): string => "{$this->day->staffA->id} {$time}", $times))
                    ->and(array_keys($slots->first()))->toBe(['startsAt', 'endsAt', 'staffId', 'durationMin', 'href']);
                expectDetailsHrefs($service, $slots->all(), anyone: true);

                return true;
            })
            ->where('staff', [['id' => $this->day->staffA->id, 'displayName' => 'dr. Minta Anna']])
            ->where('picks.1', ['label' => 'Munkatárs', 'value' => 'Bárki'])
            ->where('conflict', null)
            ->where('retainedDetails', null));
})->with([
    'Oltás' => ['vaccination', ['16:00', '16:10', '16:20', '16:30', '18:20', '18:30', '18:40', '18:50']],
    'Betegvizsgálat' => ['examination', ['16:00', '16:10', '16:20', '18:20', '18:30', '18:40']],
    'Kontroll' => ['control', ['16:00', '16:10', '18:20', '18:30']],
]);

it('kiválasztott munkatársnál csak az ő kezdéseit adja', function () {
    $staffB = $this->day->withSecondStaff('15:50');

    $this->get(route('booking.slots', slotsQuery($this->day->vaccination, $staffB)))
        ->assertInertia(fn (Assert $page) => $page
            ->where('slots', function ($slots) use ($staffB): bool {
                expectDetailsHrefs($this->day->vaccination, $slots->all(), anyone: false);

                return slotTimes($slots->all()) === array_map(fn (string $time): string => "{$staffB->id} {$time}", ['15:50', '16:00', '16:10', '16:20']);
            })
            ->where('staff', [['id' => $staffB->id, 'displayName' => 'dr. Próba Péter']])
            ->where('picks', [
                ['label' => 'Vizit', 'value' => 'Oltás · 10 perc'],
                ['label' => 'Munkatárs', 'value' => 'dr. Próba Péter'],
            ])
            ->where('backHref', route('booking.by-service.staff', ['szolgaltatas' => $this->day->vaccination->id])));
});

it('a nem nyilvános szolgáltatásra és a nem alkalmas munkatársra 404-et ad', function () {
    $hidden = Staff::factory()->create(['online_visible' => false]);
    $this->day->vaccination->staff()->attach($hidden);

    $this->get(route('booking.slots', slotsQuery($this->day->surgery)))->assertNotFound();
    $this->get(route('booking.slots', slotsQuery($this->day->surgery, $this->day->staffA)))->assertNotFound();
    $this->get(route('booking.earliest.result', ['szolgaltatas' => $this->day->surgery->id]))->assertNotFound();
    $this->get(route('booking.slots', slotsQuery($this->day->vaccination, $hidden)))->assertNotFound();
    $this->get(route('booking.slots', slotsQuery($this->day->vaccination, 'valaki')))->assertNotFound();
    $this->get(route('booking.slots', [...slotsQuery($this->day->vaccination), 'nap' => '2027-02-30']))->assertNotFound();
    $this->get(route('booking.earliest.result', ['szolgaltatas' => 'x']))->assertNotFound();
});

it('a horizont szélén nem lapoz tovább, a horizonton kívüli napot a szélére irányítja', function () {
    $service = $this->day->vaccination;

    $this->get(route('booking.slots', slotsQuery($service, date: null)))
        ->assertInertia(fn (Assert $page) => $page
            ->where('date', '2027-01-11')
            ->where('prevDayHref', null)
            ->where('nextDayHref', route('booking.slots', slotsQuery($service, date: '2027-01-12'))));

    $this->get(route('booking.slots', slotsQuery($service, date: '2027-02-10')))
        ->assertInertia(fn (Assert $page) => $page
            ->where('nextDayHref', null)
            ->where('prevDayHref', route('booking.slots', slotsQuery($service, date: '2027-02-09'))));

    $this->get(route('booking.slots', slotsQuery($service, date: '2027-02-11')))
        ->assertRedirect(route('booking.slots', slotsQuery($service, date: '2027-02-10')));
    $this->get(route('booking.slots', slotsQuery($service, date: '2027-01-10')))
        ->assertRedirect(route('booking.slots', slotsQuery($service, date: '2027-01-11')));
});

it('üres napon a következő szabad napra mutat, a horizont végén nincs ilyen', function () {
    $service = $this->day->vaccination;

    $this->get(route('booking.slots', slotsQuery($service, date: '2027-01-12')))
        ->assertInertia(fn (Assert $page) => $page
            ->where('slots', [])
            ->where('nextAvailable', ['date' => '2027-01-13', 'href' => route('booking.slots', slotsQuery($service))]));

    $this->get(route('booking.slots', slotsQuery($service, date: '2027-01-14')))
        ->assertInertia(fn (Assert $page) => $page->where('nextAvailable', null));
});

it('ütközés után a 03 üzenetét mutatja, és visszaadja a vázlat adatlapját', function (SlotUnavailable $reason) {
    $details = ['ownerName' => 'Teszt Elek', 'petName' => 'Bodri', 'returning' => true, 'species' => null, 'email' => 'elek@example.test', 'note' => null];

    $this->withSession(['conflict' => $reason->getMessage(), 'booking.draft' => ['details' => $details]])
        ->get(route('booking.slots', slotsQuery($this->day->vaccination)))
        ->assertInertia(fn (Assert $page) => $page
            ->where('conflict', $reason->getMessage())
            ->where('retainedDetails', $details));
})->with([
    'közben lefoglalták' => [fn () => SlotUnavailable::taken()],
    'változott a vizit' => [fn () => SlotUnavailable::serviceChanged()],
]);

it('a legkorábbi út sávjaiban minden szolgáltatás mellett az első szabad nyilvános kezdés áll', function () {
    $this->get(route('booking.earliest'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Gazdi/Choose')
            ->where('groups', function ($groups): bool {
                expect(collect($groups)->mapWithKeys(fn (array $group): array => [
                    $group['heading'] => array_map(fn (array $option): string => $option['name'].' '.$option['earliestAt'], $group['options']),
                ])->all())->toBe([
                    '5 perces' => ['Gyógyszervásárlás 2027-01-13T16:00:00+01:00'],
                    '10 perces' => ['Oltás 2027-01-13T16:00:00+01:00'],
                    '20 perces' => ['Betegvizsgálat 2027-01-13T16:00:00+01:00'],
                    '30 perces' => ['Kontroll 2027-01-13T16:00:00+01:00'],
                ]);

                return true;
            }));
});

it('a legkorábbi találat a globálisan első kezdés elöl, holtversenyben mindkettő', function (string $windowB, array $expected) {
    $staffB = $this->day->withSecondStaff($windowB);
    $service = $this->day->examination;
    $names = [$this->day->staffA->id => 'A', $staffB->id => 'B'];

    $this->get(route('booking.earliest.result', ['szolgaltatas' => $service->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Gazdi/Earliest')
            ->where('options', function ($options) use ($names, $expected, $service): bool {
                expect(array_map(fn (array $option): string => $names[$option['staffId']].' '.CarbonImmutable::parse($option['startsAt'])->setTimezone('Europe/Budapest')->format('Y-m-d H:i'), $options->all()))->toBe($expected);
                expectDetailsHrefs($service, $options->all(), anyone: true);

                return true;
            })
            ->where('allSlotsHref', route('booking.slots', slotsQuery($service)))
            ->where('picks', [['label' => 'Vizit', 'value' => 'Betegvizsgálat · 20 perc']])
            ->where('backHref', route('booking.earliest')));
})->with([
    'B 15:50-kor kezd' => ['15:50', ['B 2027-01-13 15:50', 'A 2027-01-13 16:00']],
    'holtverseny 16:00-kor' => ['16:00', ['A 2027-01-13 16:00', 'B 2027-01-13 16:00']],
]);
