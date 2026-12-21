<?php

use App\Domains\Schedule\Room;
use App\Domains\Schedule\ScheduledRoom;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function roomAt(Staff $staff, string $localNow): ?string
{
    return app(ScheduledRoom::class)->for($staff->refresh(), CarbonImmutable::parse($localNow, 'Europe/Budapest'))?->name;
}

it('a heti váltás szerinti rendelőt adja, műszak nélkül az orvos alapértelmezettjét', function () {
    $staff = Staff::factory()->create(['default_room_id' => Room::factory()->create(['name' => '3. rendelő'])->id]);
    // Hétfő: páratlan ISO-héten az 1., páros héten a 2. rendelő (2027-01-04 az 1. hét, 2027-01-11 a 2.).
    ShiftRule::factory()->for($staff)->create(['weekday' => 1, 'parity' => WeekParity::Odd, 'room_id' => Room::factory()->create(['name' => '1. rendelő'])->id]);
    ShiftRule::factory()->for($staff)->create(['weekday' => 1, 'parity' => WeekParity::Even, 'room_id' => Room::factory()->create(['name' => '2. rendelő'])->id]);

    expect(roomAt($staff, '2027-01-04 11:00'))->toBe('1. rendelő')
        ->and(roomAt($staff, '2027-01-11 11:00'))->toBe('2. rendelő')
        ->and(roomAt($staff, '2027-01-05 11:00'))->toBe('3. rendelő');
});

it('két műszakos napon a most tartó, szünetben a következő, a nap végén az utolsó műszak rendelőjét adja', function () {
    $staff = Staff::factory()->create();
    ShiftRule::factory()->for($staff)->create(['start_time' => '08:00', 'end_time' => '12:00', 'room_id' => Room::factory()->create(['name' => 'Délelőtti'])->id]);
    ShiftRule::factory()->for($staff)->create(['start_time' => '14:00', 'end_time' => '18:00', 'room_id' => Room::factory()->create(['name' => 'Délutáni'])->id]);

    expect(roomAt($staff, '2027-01-04 07:00'))->toBe('Délelőtti')
        ->and(roomAt($staff, '2027-01-04 11:59'))->toBe('Délelőtti')
        ->and(roomAt($staff, '2027-01-04 13:00'))->toBe('Délutáni')
        ->and(roomAt($staff, '2027-01-04 19:00'))->toBe('Délutáni')
        ->and(roomAt(Staff::factory()->create(), '2027-01-04 15:00'))->toBeNull();
});
