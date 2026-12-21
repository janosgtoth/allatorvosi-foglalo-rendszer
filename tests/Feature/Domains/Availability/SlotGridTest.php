<?php

use App\Domains\Availability\BookingRules;
use App\Domains\Availability\Slot;
use App\Domains\Availability\SlotGrid;
use App\Domains\Schedule\Interval;
use Carbon\CarbonImmutable;

/**
 * @param  list<array{0: string, 1: string}>  $spans  helyi „HH:MM” párok
 * @return list<Interval>
 */
function gridIntervals(array $spans, string $date = '2027-01-13'): array
{
    return array_map(fn (array $span): Interval => new Interval(
        CarbonImmutable::parse("{$date} {$span[0]}", 'Europe/Budapest'),
        CarbonImmutable::parse("{$date} {$span[1]}", 'Europe/Budapest'),
    ), $spans);
}

/**
 * @param  list<array{0: string, 1: string}>  $windows
 * @param  list<array{0: string, 1: string}>  $busy
 * @return list<string> helyi „HH:MM” kezdések
 */
function gridStarts(array $windows, array $busy, int $durationMin, ?int $step = null): array
{
    $step ??= app(BookingRules::class)->stepFor($durationMin);

    return array_map(
        fn (CarbonImmutable $start): string => $start->setTimezone('Europe/Budapest')->format('H:i'),
        SlotGrid::starts(gridIntervals($windows), gridIntervals($busy), $durationMin, $step),
    );
}

it('az ATVETEL 03 napján pontosan a táblázat kezdéseit adja', function (int $durationMin, array $expected) {
    expect(gridStarts([['16:00', '16:40'], ['18:00', '19:00']], [['18:00', '18:20']], $durationMin))->toBe($expected);
})->with([
    '10 perc' => [10, ['16:00', '16:10', '16:20', '16:30', '18:20', '18:30', '18:40', '18:50']],
    '20 perc' => [20, ['16:00', '16:10', '16:20', '18:20', '18:30', '18:40']],
    '30 perc' => [30, ['16:00', '16:10', '18:20', '18:30']],
    '5 perc, 5 perces lépés (K1)' => [5, [
        '16:00', '16:05', '16:10', '16:15', '16:20', '16:25', '16:30', '16:35',
        '18:20', '18:25', '18:30', '18:35', '18:40', '18:45', '18:50', '18:55',
    ]],
]);

it('a sáv elejét és a foglalás végét a következő rácspontra kerekíti', function () {
    expect(gridStarts([['16:05', '17:00']], [], 10))->toHaveCount(5)->{0}->toBe('16:10')
        ->and(gridStarts([['16:00', '17:00']], [['16:00', '16:25']], 10))->toBe(['16:30', '16:40', '16:50'])
        ->and(gridStarts([['16:00', '17:30']], [['16:40', '16:55']], 10))->toBe(['16:00', '16:10', '16:20', '16:30', '17:00', '17:10', '17:20']);
});

it('a rácstól független hosszú vizit a sáv végéig fér, és pontosan kitöltheti a sávot', function () {
    expect(gridStarts([['16:00', '17:00']], [], 25))->toBe(['16:00', '16:10', '16:20', '16:30'])
        ->and(gridStarts([['16:00', '16:30']], [], 30))->toBe(['16:00'])
        ->and(gridStarts([['16:00', '16:30']], [], 31))->toBe([]);
});

it('egy listán belül az érintkező sávokat egyesíti, sorrendtől függetlenül', function () {
    expect(gridStarts([['16:30', '17:00'], ['16:00', '16:30']], [], 30))->toBe(['16:00', '16:10', '16:20', '16:30']);
});

it('két külön hívás sávjait nem egyesíti', function () {
    expect([...gridStarts([['16:00', '16:30']], [], 30), ...gridStarts([['16:30', '17:00']], [], 30)])->toBe(['16:00', '16:30']);
});

it('a stepFor csak a rács osztójaként megadott rövidebb vizitnek ad saját lépést (K1)', function (int $durationMin, int $step) {
    expect(app(BookingRules::class)->stepFor($durationMin))->toBe($step);
})->with([[5, 5], [7, 10], [10, 10], [15, 10], [20, 10], [25, 10], [30, 10], [60, 10]]);

it('az 5 perces foglalás a 10 perces vizitnek a rácspontot, az 5 percesnek csak a saját helyét veszi el', function () {
    $busy = [['16:05', '16:10']];

    expect(gridStarts([['16:00', '16:40']], $busy, 10))->not->toContain('16:00')->toContain('16:10')
        ->and(gridStarts([['16:00', '16:40']], $busy, 5))->not->toContain('16:05')->toContain('16:00');
});

it('a nyári időszámítás váltása után is helyi falióraidőben ad kezdést', function (string $date, string $iso, string $utc) {
    $starts = SlotGrid::starts(gridIntervals([['18:00', '20:00']], $date), [], 10, 10);
    $slot = new Slot(1, $starts[0], $starts[0]->addMinutes(10), 10);

    expect($starts)->toHaveCount(12)
        ->and($slot->toArray()['startsAt'])->toBe($iso)
        ->and($starts[0]->utc()->format('H:i'))->toBe($utc);
})->with([
    'tavaszi váltás' => ['2027-03-28', '2027-03-28T18:00:00+02:00', '16:00'],
    'őszi váltás' => ['2027-10-31', '2027-10-31T18:00:00+01:00', '17:00'],
]);

it('a PHP alapértelmezett időzónájától független', function () {
    $expected = gridStarts([['16:05', '16:40']], [['16:20', '16:25']], 10);
    $original = date_default_timezone_get();
    date_default_timezone_set('America/New_York');

    try {
        expect(gridStarts([['16:05', '16:40']], [['16:20', '16:25']], 10))->toBe($expected)->toBe(['16:10', '16:30']);
    } finally {
        date_default_timezone_set($original);
    }
});
