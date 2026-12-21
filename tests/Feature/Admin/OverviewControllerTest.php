<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Capability;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 09:00', 'Europe/Budapest'));
});

/**
 * Szerda 2027-01-13, kitalált adatokkal. dr. Minta Anna: műszak 16–19 (180 perc), visszaigazolt 30 perces vizit
 * panasszal, függő 20 perces kérelem, lemondott 30 perces vizit. dr. Próba Péter: szabadságon, egy függő kérelemmel.
 *
 * @return array{staffA: Staff, staffB: Staff, userA: User, visitA: Appointment, pendingB: Appointment}
 */
function overviewDay(): array
{
    OpeningHour::factory()->create(['weekday' => 3]);
    $userA = User::factory()->staff()->create();
    $staffA = Staff::factory()->for($userA)->create(['display_name' => 'dr. Minta Anna']);
    $staffB = Staff::factory()->create(['display_name' => 'dr. Próba Péter']);
    ShiftRule::factory()->for($staffA)->create(['weekday' => 3, 'start_time' => '16:00', 'end_time' => '19:00']);
    ShiftRule::factory()->for($staffB)->create(['weekday' => 3, 'start_time' => '10:00', 'end_time' => '12:00']);
    ScheduleBlock::factory()->leave()->for($staffB)->create(['starts_on' => '2027-01-13']);

    $visitA = Appointment::factory()->for($staffA)->at('2027-01-13 16:00')->create(['duration_min' => 30]);
    BookingDetails::factory()->for($visitA)->create(['owner_name' => 'Minta Márta', 'optional_note' => 'Sántít a bal hátsó lábára.']);
    Appointment::factory()->for($staffA)->cancelled()->at('2027-01-13 17:00')->create(['duration_min' => 30]);
    Appointment::factory()->for($staffA)->pending()->at('2027-01-13 18:00')->create(['duration_min' => 20]);
    $pendingB = Appointment::factory()->for($staffB)->pending()->at('2027-01-13 11:00')->create(['duration_min' => 20]);
    BookingDetails::factory()->for($pendingB)->create(['owner_name' => 'Titok Tamara', 'optional_note' => 'Nem eszik.']);

    return compact('staffA', 'staffB', 'userA', 'visitA', 'pendingB');
}

it('a nap nézetben a munkatársak vizitjeit és függő kérelmeit a saját sorukban adja, a távollétet műszak nélkül', function () {
    ['visitA' => $visitA, 'pendingB' => $pendingB] = overviewDay();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.overview', ['datum' => '2027-01-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Overview')
            ->where('view', 'day')
            ->where('date', '2027-01-13')
            ->has('staff', 2)
            ->has('days', 2)
            ->where('days.0.staff.displayName', 'dr. Minta Anna')
            ->where('days.0.shift', ['startsAt' => '2027-01-13T16:00:00+01:00', 'endsAt' => '2027-01-13T19:00:00+01:00'])
            ->where('days.0.rows', fn ($rows) => collect($rows)->where('kind', 'appointment')->pluck('appointment.status')->all()
                === ['confirmed', 'cancelled', 'pending'])
            ->where('days.0.rows.0.appointment.publicId', $visitA->public_id)
            ->where('days.0.rows.0.appointment.details.note', 'Sántít a bal hátsó lábára.')
            ->where('days.1.staff.displayName', 'dr. Próba Péter')
            ->where('days.1.shift', null)
            ->has('days.1.rows', 1)
            ->where('days.1.rows.0.appointment.publicId', $pendingB->public_id)
            ->where('pendingDays', [['date' => '2027-01-13', 'count' => 2]])
            ->where('initialStatus', 'all'));
});

it('a hét nézetben hétfőtől hét napot ad, a szabad perc a munkaidő és a foglalt percek különbsége', function () {
    ['staffA' => $staffA, 'staffB' => $staffB] = overviewDay();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.overview', ['nezet' => 'het', 'datum' => '2027-01-14']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('view', 'week')
            ->where('week.isoWeek', 2)
            ->where('week.dates', ['2027-01-11', '2027-01-12', '2027-01-13', '2027-01-14', '2027-01-15', '2027-01-16', '2027-01-17'])
            ->has('week.cells', 14)
            ->where('week.cells', fn ($cells) => collect($cells)->firstWhere(fn ($cell) => $cell['staffId'] === $staffA->id && $cell['date'] === '2027-01-13')
                // 180 perc műszak − (30 visszaigazolt + 20 függő); a lemondott nem számít.
                === ['staffId' => $staffA->id, 'date' => '2027-01-13', 'bookedMin' => 50, 'freeMin' => 130, 'pendingCount' => 1])
            ->where('week.cells', fn ($cells) => collect($cells)->firstWhere(fn ($cell) => $cell['staffId'] === $staffB->id && $cell['date'] === '2027-01-13')
                === ['staffId' => $staffB->id, 'date' => '2027-01-13', 'bookedMin' => 20, 'freeMin' => 0, 'pendingCount' => 1])
            ->where('navigation.previous', route('admin.overview', ['nezet' => 'het', 'datum' => '2027-01-07']))
            ->where('navigation.next', route('admin.overview', ['nezet' => 'het', 'datum' => '2027-01-21']))
            ->where('navigation.today', route('admin.overview', ['nezet' => 'het', 'datum' => '2027-01-13'])));
});

it('a nap nézet a szomszédos napokra lapoz, a szűrőket megtartva', function () {
    overviewDay();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.overview', ['datum' => '2027-01-13', 'allapot' => 'pending']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('initialStatus', 'pending')
            ->where('navigation.previous', route('admin.overview', ['allapot' => 'pending', 'datum' => '2027-01-12']))
            ->where('navigation.next', route('admin.overview', ['allapot' => 'pending', 'datum' => '2027-01-14'])));
});

it('a munkatárs-szűrővel csak az ő sorait adja, a választólista teljes marad', function () {
    ['staffB' => $staffB] = overviewDay();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.overview', ['datum' => '2027-01-13', 'munkatars' => $staffB->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('staff', 2)
            ->has('days', 1)
            ->where('days.0.staff.id', $staffB->id)
            ->has('week.cells', 7)
            ->where('week.cells', fn ($cells) => collect($cells)->every(fn ($cell) => $cell['staffId'] === $staffB->id)));
});

it('hibás dátumra és ismeretlen munkatársra magyar validációs hibát ad', function (array $query, string $key, string $message) {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.overview', $query))
        ->assertSessionHasErrors([$key => $message]);
})->with([
    'dátum' => [['datum' => '2027-13-45'], 'datum', 'A dátum formája ÉÉÉÉ-HH-NN.'],
    'munkatárs' => [['munkatars' => 999999], 'munkatars', 'Nincs ilyen aktív munkatárs.'],
]);

it('a munkatársnak 403-at ad, a vendéget a bejelentkezésre küldi', function () {
    $this->get(route('admin.overview'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->staff()->create())->get(route('admin.overview'))->assertForbidden();
});

it('a foglalási adatokat csak a naptár jogával adja, anonimizált vizitnél a nevek nullák', function () {
    ['userA' => $userA, 'visitA' => $visitA, 'pendingB' => $pendingB] = overviewDay();
    $pendingB->details->update(['owner_name' => null, 'pet_name' => null, 'email' => null]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.overview', ['datum' => '2027-01-13']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('days.1.rows.0.appointment.details.ownerName', null)
            ->where('days.1.rows.0.appointment.details.petName', null)
            ->where('days.1.rows.0.appointment.details.note', 'Nem eszik.'));

    // Össznézet joggal, de más orvos naptárához való jog nélkül: a saját vizit részletei igen, a másiké nem.
    $userA->givePermissionTo(Capability::OverviewView->value);

    $this->actingAs($userA)
        ->get(route('admin.overview', ['datum' => '2027-01-13']))
        ->assertOk()
        ->assertDontSee('Nem eszik.')
        ->assertInertia(fn (Assert $page) => $page
            ->where('days.0.rows.0.appointment.publicId', $visitA->public_id)
            ->where('days.0.rows.0.appointment.details.note', 'Sántít a bal hátsó lábára.')
            ->where('days.1.rows.0.appointment.publicId', $pendingB->public_id)
            ->where('days.1.rows.0.appointment.details', null));
});

it('a lekérdezések száma nem nő a munkatársak számával', function (string $view) {
    OpeningHour::factory()->create(['weekday' => 3]);
    $addStaff = function (int $count) {
        Staff::factory()->count($count)->create()->each(function (Staff $staff) {
            ShiftRule::factory()->for($staff)->create(['weekday' => 3, 'start_time' => '16:00', 'end_time' => '19:00']);
            $visit = Appointment::factory()->for($staff)->at('2027-01-13 16:00')->create();
            BookingDetails::factory()->for($visit)->create();
        });
    };
    $queriesFor = function () use ($view): int {
        DB::flushQueryLog();
        $this->get(route('admin.overview', ['nezet' => $view, 'datum' => '2027-01-13']))->assertOk();

        return count(DB::getQueryLog());
    };
    $this->actingAs(User::factory()->admin()->create());
    $addStaff(2);
    $this->get(route('admin.overview'))->assertOk();
    DB::enableQueryLog();

    $withTwo = $queriesFor();
    $addStaff(3);

    expect($queriesFor())->toBe($withTwo);
})->with(['nap', 'het']);
