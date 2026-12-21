<?php

use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ScheduleChange;
use App\Domains\Schedule\ScheduleLock;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Két valódi kapcsolat: a RefreshDatabase tranzakcióját a második kapcsolat nem látná. A teszt-adatbázis a végén is üres
// (szerepkörökkel), mint a RefreshDatabase után.
uses(DatabaseTruncation::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Europe/Budapest'));
    config(['database.connections.second' => config('database.connections.pgsql')]);
});

afterEach(function () {
    DB::connection('second')->rollBack();
    DB::purge('second');
    $this->truncateDatabaseTables();
});

/** A második kapcsolat nyitott tranzakcióban tartja a zárat; a teszt végéig nem engedi el. */
function secondConnectionHolding(string $sql, array $bindings = []): Connection
{
    $second = DB::connection('second');
    $second->beginTransaction();
    $second->select($sql, $bindings);

    return $second;
}

it('tranzakción kívül LogicExceptiont dob', function (Closure $lock) {
    expect($lock)->toThrow(LogicException::class);
})->with([
    'megosztott' => [fn () => ScheduleLock::clinicShared()],
    'kizárólagos' => [fn () => ScheduleLock::clinicExclusive()],
    'munkatárs' => [fn () => ScheduleLock::staff(1)],
]);

it('ha egy foglalás tartja a munkatárs sorát, a beosztásmentés a magyar hibával megáll, és semmit nem ment', function () {
    $admin = User::factory()->admin()->create();
    $doctor = Staff::factory()->create();
    secondConnectionHolding('SELECT id FROM staff WHERE id = ? FOR UPDATE', [$doctor->id]);

    expect(fn () => app(ScheduleChange::class)->addBlock([
        'kind' => ScheduleBlockKind::Break, 'staff_id' => $doctor->id, 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-16',
        'start_time' => '18:00', 'end_time' => '18:30', 'published_at' => now(),
    ], $admin))->toThrow(ValidationException::class, ScheduleChange::BUSY_MESSAGE);

    expect(ScheduleBlock::count())->toBe(0)
        ->and(DB::transactionLevel())->toBe(0);
});

it('ha egy foglalás tartja a megosztott rendelői zárat, a globális változás a magyar hibával megáll', function () {
    $admin = User::factory()->admin()->create();
    secondConnectionHolding('SELECT pg_advisory_xact_lock_shared(?)', [ScheduleLock::CLINIC_KEY]);

    expect(fn () => app(ScheduleChange::class)->addBlock([
        'kind' => ScheduleBlockKind::Closure, 'staff_id' => null, 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-16', 'published_at' => now(),
    ], $admin))->toThrow(ValidationException::class, ScheduleChange::BUSY_MESSAGE);

    expect(ScheduleBlock::count())->toBe(0);
});
