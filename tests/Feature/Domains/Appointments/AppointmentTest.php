<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Staff\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('adatbázishibát ad átfedő aktív foglalásra ugyanannál a munkatársnál', function (string $status) {
    $staff = Staff::factory()->create();
    Appointment::factory()->for($staff)->at('2027-01-13 16:00')->create(['duration_min' => 30]);

    Appointment::factory()->for($staff)->at('2027-01-13 16:20')->create(['duration_min' => 20, 'status' => $status]);
})->with(['pending', 'confirmed', 'completed'])->throws(QueryException::class, 'no_staff_overlap');

it('lemondott foglalás nem foglal helyet', function () {
    $staff = Staff::factory()->create();
    Appointment::factory()->for($staff)->cancelled()->at('2027-01-13 16:00')->create(['duration_min' => 30]);

    Appointment::factory()->for($staff)->at('2027-01-13 16:20')->create(['duration_min' => 20]);

    expect(Appointment::count())->toBe(2);
});

it('két különböző munkatársnál ugyanaz az idő nem ütközik', function () {
    Appointment::factory()->at('2027-01-13 16:00')->create(['duration_min' => 30]);
    Appointment::factory()->at('2027-01-13 16:00')->create(['duration_min' => 30]);

    expect(Appointment::count())->toBe(2);
});

it('egymás után következő foglalások nem ütköznek', function () {
    $staff = Staff::factory()->create();
    Appointment::factory()->for($staff)->at('2027-01-13 16:00')->create(['duration_min' => 30]);
    Appointment::factory()->for($staff)->at('2027-01-13 16:30')->create(['duration_min' => 30]);

    expect(Appointment::count())->toBe(2);
});

it('elutasítja a nem pozitív hosszú vizitet', function (array $attributes) {
    Appointment::factory()->at('2027-01-13 16:00')->create($attributes);
})->with([
    'nulla perc' => [['duration_min' => 0, 'ends_at' => CarbonImmutable::parse('2027-01-13 16:10', 'Europe/Budapest')]],
    'vég a kezdés előtt' => [['ends_at' => CarbonImmutable::parse('2027-01-13 15:50', 'Europe/Budapest')]],
])->throws(QueryException::class, 'violates check constraint');

it('elutasítja az engedélyezett listán kívüli állapotot', function () {
    $appointment = Appointment::factory()->create();

    DB::table('appointments')->where('id', $appointment->id)->update(['status' => 'arrived']);
})->throws(QueryException::class, 'appointments_status_check');

it('a budapesti időben megadott kezdést időzónahelyesen tárolja', function () {
    $appointment = Appointment::factory()->at('2027-01-13 16:00')->create(['duration_min' => 20]);

    expect(DB::table('appointments')->where('id', $appointment->id)->value('starts_at'))->toBe('2027-01-13 15:00:00+00')
        ->and($appointment->fresh()->ends_at->setTimezone('Europe/Budapest')->format('H:i'))->toBe('16:20');
});

it('véletlen, egyedi nyilvános azonosítót ad', function () {
    [$first, $second] = Appointment::factory()->count(2)->sequence(
        ['starts_at' => CarbonImmutable::parse('2027-01-13 16:00', 'Europe/Budapest')],
        ['starts_at' => CarbonImmutable::parse('2027-01-13 17:00', 'Europe/Budapest')],
    )->create();

    expect($first->public_id)->toBeUuid()
        ->and($first->public_id)->not->toBe($second->public_id);
});
