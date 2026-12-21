<?php

use App\Domains\Availability\Slot;
use Carbon\CarbonImmutable;

test('a toArray alakja a TS SlotOption, budapesti időeltolással', function () {
    $start = CarbonImmutable::parse('2027-01-13 15:00', 'UTC');

    expect((new Slot(1, $start, $start->addMinutes(10), 10))->toArray())->toBe([
        'startsAt' => '2027-01-13T16:00:00+01:00',
        'endsAt' => '2027-01-13T16:10:00+01:00',
        'staffId' => 1,
        'durationMin' => 10,
    ]);
});
