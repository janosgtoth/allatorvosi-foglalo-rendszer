<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Schedule\Interval;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\StaffDayRows;
use App\Domains\Schedule\StaffDaySchedule;
use Carbon\CarbonImmutable;

/** Helyi „HH:MM–HH:MM” 2027-01-13-on. */
function rowsInterval(string $span): Interval
{
    [$start, $end] = explode('–', $span);

    return new Interval(CarbonImmutable::parse("2027-01-13 $start", 'Europe/Budapest'), CarbonImmutable::parse("2027-01-13 $end", 'Europe/Budapest'));
}

/**
 * Adatbázis nélküli nap: a megadott műszakkal és munkaidővel, opcionális szünettel.
 *
 * @param  list<string>  $working
 */
function rowsDay(string $shift, array $working, ?string $break = null): StaffDaySchedule
{
    return new StaffDaySchedule(
        staffId: 1,
        date: CarbonImmutable::parse('2027-01-13', 'Europe/Budapest'),
        opening: [rowsInterval('10:00–20:00')],
        shift: [rowsInterval($shift)],
        working: array_map(rowsInterval(...), $working),
        unavailable: $break === null ? [] : [['kind' => ScheduleBlockKind::Break, 'interval' => rowsInterval($break)]],
        internalWindows: [],
        publicWindows: [],
    );
}

function rowsVisit(string $span, AppointmentStatus $status = AppointmentStatus::Confirmed): Appointment
{
    $interval = rowsInterval($span);

    return new Appointment(['starts_at' => $interval->start, 'ends_at' => $interval->end, 'status' => $status]);
}

/**
 * @param  array{rows: list<array<string, mixed>>}  $built
 * @return list<string> „fajta HH:MM–HH:MM”
 */
function rowsSummary(array $built): array
{
    return array_map(
        fn (array $row): string => $row['kind'].' '.substr($row['startsAt'], 11, 5).'–'.substr($row['endsAt'], 11, 5),
        $built['rows'],
    );
}

it('egymást érő vizitek között nem ad üres szabad sort', function () {
    $built = (new StaffDayRows)->build(rowsDay('16:00–19:00', ['16:00–19:00']), collect([
        rowsVisit('16:00–16:30'),
        rowsVisit('16:30–16:40'),
        rowsVisit('17:00–17:10', AppointmentStatus::Cancelled),
    ]));

    expect(rowsSummary($built))->toBe(['free 16:40–19:00']);
});

it('a műszak végén álló vizit után nincs szabad sor', function () {
    $built = (new StaffDayRows)->build(rowsDay('16:00–19:00', ['16:00–19:00']), collect([rowsVisit('18:40–19:00')]));

    expect(rowsSummary($built))->toBe(['free 16:00–18:40'])
        ->and($built['shift'])->toBe(['startsAt' => '2027-01-13T16:00:00+01:00', 'endsAt' => '2027-01-13T19:00:00+01:00']);
});

it('a műszak szélén álló szünet a műszakon belül marad, a műszakra vágva', function () {
    $built = (new StaffDayRows)->build(rowsDay('16:00–19:00', ['16:00–18:30'], '18:30–19:30'), collect());

    expect(rowsSummary($built))->toBe(['free 16:00–18:30', 'break 18:30–19:00'])
        ->and($built['shift']['endsAt'])->toBe('2027-01-13T19:00:00+01:00');
});

it('üres munkaidőnél nincs műszak és sor', function () {
    expect((new StaffDayRows)->build(rowsDay('16:00–19:00', [], '16:40–17:00'), collect([rowsVisit('16:00–16:30')])))
        ->toBe(['shift' => null, 'rows' => []]);
});
