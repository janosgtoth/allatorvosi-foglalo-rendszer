<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ClinicSettings;
use App\Domains\Schedule\DayScheduleResolver;
use App\Domains\Schedule\Interval;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\Placement;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use App\Domains\Staff\Capability;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\InitialCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('a jogosultsági seeder többször futtatva sem duplikál', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::count())->toBe(2)
        ->and(Permission::count())->toBe(count(Capability::cases()));
});

it('az alap seeder nem tölt demóadatot', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(0);
});

it('a demó seeder kitalált munkatársakat, katalógust és foglalásokat tölt, egyszer', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(User::pluck('email')->sort()->values()->all())
        ->toBe(['minta.anna@example.test', 'proba.peter@example.test'])
        ->and(Staff::pluck('display_name')->sort()->values()->all())->toBe(['dr. Minta Anna', 'dr. Próba Péter'])
        ->and(Service::where('name', 'Kisműtét')->sole())
        ->duration_min->toBe(60)
        ->visibility->value->toBe('internal')
        ->and(Service::count())->toBe(9)
        ->and(Appointment::count())->toBe(4)
        ->and(Ticket::pluck('code')->sort()->values()->all())->toBe(['K7M4', 'P5R2', 'T3VX']);
});

it('a demó katalógusa az induló katalógusra épül, azonos nevű testvérelem nélkül', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $initialServiceNames = collect(InitialCatalogSeeder::CATALOG)->flatMap(fn (array $services) => array_keys($services));

    expect(Category::whereIn('name', array_keys(InitialCatalogSeeder::CATALOG))->count())->toBe(4)
        ->and(Service::whereIn('name', $initialServiceNames)->count())->toBe(6)
        ->and(Category::select('parent_id', 'name')->groupBy('parent_id', 'name')->havingRaw('count(*) > 1')->exists())->toBeFalse()
        ->and(Service::select('category_id', 'name')->groupBy('category_id', 'name')->havingRaw('count(*) > 1')->exists())->toBeFalse()
        ->and(Service::where('name', 'Gyógyszervásárlás')->sole()->staff)->toHaveCount(2);
});

it('az alap seeder nem tölt beosztást (éles alapérték nincs)', function () {
    $this->seed(DatabaseSeeder::class);

    expect(OpeningHour::count())->toBe(0)
        ->and(ShiftRule::count())->toBe(0)
        ->and(ScheduleBlock::count())->toBe(0)
        ->and(ClinicSettings::count())->toBe(0);
});

it('a demó seeder kitalált beosztást tölt minden bejegyzéstípussal, egyszer', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00', 'Europe/Budapest'));
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect([OpeningHour::count(), ShiftRule::count(), ScheduleBlock::count()])->toBe([7, 16, 25])
        ->and(ScheduleBlock::pluck('kind')->unique()->map->value->sort()->values()->all())
        ->toBe(collect(ScheduleBlockKind::cases())->map->value->sort()->values()->all())
        ->and(ScheduleBlock::whereNull('published_at')->pluck('kind')->all())->toBe([ScheduleBlockKind::OnlineWindow])
        ->and(ShiftRule::where('parity', WeekParity::Odd)->exists())->toBeTrue()
        ->and(ShiftRule::where('parity', WeekParity::Even)->exists())->toBeTrue();
});

it('a demófoglalások ütközés nélkül elférnek, a nyilvános sáv 16-tól él a belső sáv nélkül', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00', 'Europe/Budapest'));
    $this->seed(DemoSeeder::class);

    $appointments = Appointment::with(['staff', 'service'])->get();
    expect($appointments)->toHaveCount(4);

    foreach ($appointments as $appointment) {
        expect(app(Placement::class)->check($appointment->staff, $appointment->service, $appointment->starts_at, $appointment->ends_at))
            ->toBeNull();
    }

    $resolver = app(DayScheduleResolver::class);
    $spans = fn (Staff $staff, string $date): array => array_map(
        fn (Interval $interval): string => $interval->start->format('H:i').'–'.$interval->end->format('H:i'),
        $resolver->day($staff, CarbonImmutable::parse($date, 'Europe/Budapest'))->publicWindows,
    );

    [$minta, $proba] = Staff::orderBy('display_name')->get();

    // A foglalások napja 2027-01-12 (kedd); a 16:40–17:00 szünet és a 17–18-as belső sáv kiesik.
    expect($spans($minta, '2027-01-12'))->toBe(['16:00–16:40', '18:00–20:00'])
        ->and($spans($proba, '2027-01-12'))->toBe(['16:00–20:00'])
        // Szombat: 01-16 páros, 01-23 páratlan hét (dr. Minta Anna dolgozik, a szombati sáv csak tervezet).
        ->and($spans($minta, '2027-01-16'))->toBe([])
        ->and($spans($minta, '2027-01-23'))->toBe([])
        ->and($spans($proba, '2027-01-23'))->toBe([]);
});
