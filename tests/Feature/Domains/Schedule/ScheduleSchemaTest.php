<?php

use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ClinicSettings;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParityMode;
use App\Domains\Staff\Staff;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('az adatbázis elutasítja a hibás beosztási sort', function (Closure $create, string $constraint) {
    expect($create)->toThrow(QueryException::class, $constraint);
})->with([
    'fordított idejű szünet' => [fn () => ScheduleBlock::factory()->create(['start_time' => '13:00', 'end_time' => '12:00']), 'schedule_blocks_time_shape'],
    'fordított idejű műszak' => [fn () => ShiftRule::factory()->create(['start_time' => '18:00', 'end_time' => '10:00']), 'shift_rules_time_order'],
    'fordított nyitvatartás' => [fn () => OpeningHour::factory()->create(['start_time' => '20:00', 'end_time' => '10:00']), 'opening_hours_time_order'],
    'nem létező nap' => [fn () => OpeningHour::factory()->create(['weekday' => 8]), 'opening_hours_weekday'],
    'fordított érvényesség' => [fn () => ShiftRule::factory()->create(['valid_from' => '2027-02-01', 'valid_until' => '2027-01-31']), 'shift_rules_validity_order'],
    'több napos szünet' => [fn () => ScheduleBlock::factory()->create(['starts_on' => '2027-01-04', 'ends_on' => '2027-01-05']), 'schedule_blocks_time_shape'],
    'órás szabadság' => [fn () => ScheduleBlock::factory()->leave()->create(['start_time' => '10:00', 'end_time' => '12:00']), 'schedule_blocks_time_shape'],
    'cél nélküli belső sáv' => [fn () => ScheduleBlock::factory()->onlineWindow()->create(['kind' => ScheduleBlockKind::InternalWindow]), 'schedule_blocks_target'],
    'két célú belső sáv' => [fn () => ScheduleBlock::factory()->internalWindow(Category::factory()->create())->create(['target_service_id' => Service::factory()]), 'schedule_blocks_target'],
    'céllal rendelkező szünet' => [fn () => ScheduleBlock::factory()->create(['target_category_id' => Category::factory()]), 'schedule_blocks_target'],
    'munkatárs nélküli szabadság' => [fn () => ScheduleBlock::factory()->leave()->create(['staff_id' => null]), 'schedule_blocks_scope'],
    'munkatárshoz kötött zárás' => [fn () => ScheduleBlock::factory()->closure()->create(['staff_id' => Staff::factory()]), 'schedule_blocks_scope'],
    'ismétlődő szabadság' => [fn () => ScheduleBlock::factory()->leave()->recurring()->create(), 'schedule_blocks_recurrence'],
    'közzététel nélküli szünet' => [fn () => ScheduleBlock::factory()->draft()->create(), 'schedule_blocks_published'],
    'második beállítássor' => [fn () => ClinicSettings::query()->insert(['id' => 2, 'week_parity_mode' => 'iso']), 'clinic_settings_single_row'],
]);

it('a gyárak minden típusból érvényes sort adnak', function () {
    $staff = Staff::factory()->create();
    $blocks = ScheduleBlock::factory()->for($staff);

    $blocks->create();
    $blocks->recurring()->create(['recurring_until' => now()->addMonths(2)->toDateString()]);
    $blocks->leave()->create(['starts_on' => '2027-01-04', 'ends_on' => '2027-01-08']);
    $blocks->shiftOverride()->create();
    $blocks->onlineWindow()->draft()->recurring()->create();
    $blocks->internalWindow(Category::factory()->create())->create();
    $blocks->internalWindow(Service::factory()->create())->draft()->create();
    ScheduleBlock::factory()->closure()->create();
    ScheduleBlock::factory()->openingOverride()->create();
    ScheduleBlock::factory()->create(['staff_id' => null]);
    ShiftRule::factory()->for($staff)->odd()->create(['valid_from' => '2027-01-04', 'valid_until' => '2027-06-30']);
    ShiftRule::factory()->for($staff)->even()->create();
    OpeningHour::factory()->create();

    expect(ScheduleBlock::count())->toBe(10)
        ->and(ShiftRule::first()->staff->is($staff))->toBeTrue();
});

it('a dátumot és az időt helyi értékként, átváltás nélkül adja vissza', function () {
    $block = ScheduleBlock::factory()->create(['starts_on' => '2027-03-28', 'start_time' => '18:00', 'end_time' => '20:00']);

    $block->refresh();

    expect($block->starts_on->toDateString())->toBe('2027-03-28')
        ->and($block->ends_on->toDateString())->toBe('2027-03-28')
        ->and($block->start_time)->toBe('18:00:00')
        ->and($block->kind)->toBe(ScheduleBlockKind::Break);
});

it('az alap seeder után a beosztás üres, a hétparitás ISO', function () {
    $this->seed(DatabaseSeeder::class);

    expect(OpeningHour::count() + ShiftRule::count() + ScheduleBlock::count() + ClinicSettings::count())->toBe(0)
        ->and(ClinicSettings::current()->week_parity_mode)->toBe(WeekParityMode::Iso)
        ->and(ClinicSettings::current()->week_parity_anchor)->toBeNull();
});
