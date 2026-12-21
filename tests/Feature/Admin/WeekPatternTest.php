<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\ClinicSettings;
use App\Domains\Schedule\DayScheduleResolver;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\Room;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Schedule\WeekParity;
use App\Domains\Schedule\WeekParityCalendar;
use App\Domains\Schedule\WeekParityMode;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Kedd reggel, ISO 51. hét; a vizitek szerdán (2026-12-16), csütörtökön, illetve 2027-01-04-én vannak.
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Europe/Budapest'));
    $this->admin = User::factory()->admin()->create();
    $this->service = Service::factory()->create(['name' => 'Kontroll', 'duration_min' => 20]);

    foreach (range(1, 5) as $weekday) {
        OpeningHour::factory()->create(['weekday' => $weekday]);
    }
});

/** Kitalált orvos H–P 10–20 műszakkal (a $parity szerinti héten), a Kontroll jogosultja. */
function weekPatternDoctor(Service $service, WeekParity $parity = WeekParity::Every): Staff
{
    $staff = Staff::factory()->create();

    foreach (range(1, 5) as $weekday) {
        ShiftRule::factory()->for($staff)->create(['weekday' => $weekday, 'parity' => $parity]);
    }

    $service->staff()->attach($staff);

    return $staff;
}

/**
 * @return array<int, array{start_time: string, end_time: string}|null>
 */
function weekPatternHours(array $overrides = []): array
{
    $open = ['start_time' => '10:00', 'end_time' => '20:00'];

    return array_replace([1 => $open, 2 => $open, 3 => $open, 4 => $open, 5 => $open, 6 => null, 7 => null], $overrides);
}

it('a vendéget a bejelentkezésre küldi, a munkatársnak 403-at ad', function (string $method, Closure $url) {
    $this->{$method}($url(), [])->assertRedirect(route('login'));
    $this->actingAs(User::factory()->staff()->create())->{$method}($url(), [])->assertForbidden();
})->with([
    'nyitvatartás' => ['put', fn () => route('admin.schedule.opening-hours.update')],
    'új műszak' => ['post', fn () => route('admin.schedule.shift-rules.store')],
    'műszak törlése' => ['delete', fn () => route('admin.schedule.shift-rules.destroy', ShiftRule::factory()->create())],
    'hétváltás' => ['put', fn () => route('admin.schedule.week-parity.update')],
    'új rendelő' => ['post', fn () => route('admin.schedule.rooms.store')],
    'rendelő törlése' => ['delete', fn () => route('admin.schedule.rooms.destroy', Room::factory()->create())],
]);

it('a műszak rövidítése egy 16:00-s visszaigazolt vizit mellett ütközik, és a szabály változatlan', function (array $change) {
    $doctor = weekPatternDoctor($this->service);
    $wednesday = ShiftRule::where('staff_id', $doctor->id)->where('weekday', 3)->sole();
    $appointment = Appointment::factory()->at('2026-12-16 16:00')->create(['staff_id' => $doctor->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->admin)->followingRedirects()->post(route('admin.schedule.shift-rules.store'), [
        'staff_id' => $doctor->id, 'weekday' => 3, 'parity' => 'every', 'start_time' => '10:00', 'end_time' => '20:00',
        'replaces' => $wednesday->id, ...$change,
    ])->assertInertia(fn (Assert $page) => $page
        ->has('errors.schedule')
        ->has('conflicts', 1)
        ->where('conflicts.0.publicId', $appointment->public_id)
        ->where('conflicts.0.status', 'confirmed'));

    expect(ShiftRule::count())->toBe(5)
        ->and($wednesday->fresh()->only(['start_time', 'end_time', 'valid_until']))
        ->toBe(['start_time' => '10:00:00', 'end_time' => '20:00:00', 'valid_until' => null]);
})->with([
    '10–20 → 10–16' => [['end_time' => '16:00']],
    'érvényesség a vizit napja előtt véget ér' => [['valid_until' => '2026-12-15']],
]);

it('vizit nélkül a műszak cseréje egy lépésben sikerül', function () {
    $doctor = weekPatternDoctor($this->service);
    $wednesday = ShiftRule::where('staff_id', $doctor->id)->where('weekday', 3)->sole();

    $this->actingAs($this->admin)->post(route('admin.schedule.shift-rules.store'), [
        'staff_id' => $doctor->id, 'weekday' => 3, 'parity' => 'every', 'start_time' => '10:00', 'end_time' => '16:00',
        'valid_from' => '2027-01-01', 'replaces' => $wednesday->id,
    ])->assertRedirect(route('admin.schedule.index'))->assertInertiaFlash('toast.message', 'Műszak mentve, azonnal érvényes.');

    $rule = ShiftRule::where('staff_id', $doctor->id)->where('weekday', 3)->sole();
    expect($rule->id)->not->toBe($wednesday->id)
        ->and($rule->end_time)->toBe('16:00:00')
        ->and($rule->valid_from->toDateString())->toBe('2027-01-01');
});

it('a műszak rendelőt kap (heti váltáshoz), az oldal a rendelőkkel és a műszak rendelőjével jelenik meg', function () {
    $doctor = weekPatternDoctor($this->service);
    $wednesday = ShiftRule::where('staff_id', $doctor->id)->where('weekday', 3)->sole();
    $room = Room::factory()->create(['name' => '2. rendelő']);

    $this->actingAs($this->admin)->post(route('admin.schedule.shift-rules.store'), [
        'staff_id' => $doctor->id, 'weekday' => 3, 'parity' => 'every', 'start_time' => substr($wednesday->start_time, 0, 5), 'end_time' => substr($wednesday->end_time, 0, 5),
        'replaces' => $wednesday->id, 'room_id' => $room->id,
    ])->assertSessionHasNoErrors();

    expect(ShiftRule::where('staff_id', $doctor->id)->where('weekday', 3)->sole()->room_id)->toBe($room->id);
    $this->get(route('admin.schedule.index'))->assertInertia(fn (Assert $page) => $page
        ->where('rooms.0.name', '2. rendelő')
        ->where('shiftRules', fn ($rules) => collect($rules)->firstWhere('weekday', 3)['roomId'] === $room->id));
});

it('a rendelő felvehető, a név egyedi; törléskor az orvosok és a műszakok rendelője üres lesz', function () {
    $this->actingAs($this->admin)->post(route('admin.schedule.rooms.store'), ['name' => '  2. rendelő '])
        ->assertRedirect(route('admin.schedule.index'))->assertInertiaFlash('toast.message', 'Rendelő felvéve.');
    $room = Room::sole();
    expect($room->name)->toBe('2. rendelő');

    $this->post(route('admin.schedule.rooms.store'), ['name' => '2. rendelő'])
        ->assertSessionHasErrors(['name' => 'Ilyen nevű rendelő már van.']);

    $doctor = Staff::factory()->create(['default_room_id' => $room->id]);
    $rule = ShiftRule::factory()->for($doctor)->create(['room_id' => $room->id]);
    $this->delete(route('admin.schedule.rooms.destroy', $room))->assertInertiaFlash('toast.message', 'Rendelő törölve.');

    expect(Room::count())->toBe(0)
        ->and($doctor->refresh()->default_room_id)->toBeNull()
        ->and($rule->refresh()->room_id)->toBeNull();
});

it('a műszak törlése vizit alatt ütközik, nélküle sikerül', function () {
    $doctor = weekPatternDoctor($this->service);
    $wednesday = ShiftRule::where('staff_id', $doctor->id)->where('weekday', 3)->sole();
    $appointment = Appointment::factory()->at('2026-12-16 16:00')->create(['staff_id' => $doctor->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->admin)->delete(route('admin.schedule.shift-rules.destroy', $wednesday))
        ->assertRedirect(route('admin.schedule.index'))->assertSessionHasErrors('schedule');
    expect($wednesday->fresh())->not->toBeNull();

    $appointment->delete();
    $this->delete(route('admin.schedule.shift-rules.destroy', $wednesday))->assertInertiaFlash('toast.message', 'Műszak törölve.');
    expect($wednesday->fresh())->toBeNull();
});

it('ha a nyitvatartás szűkítése bármely munkatárs vizitjét kiszorítja, ütközik, és semmi nem változik', function () {
    weekPatternDoctor($this->service);
    $other = weekPatternDoctor($this->service);
    $appointment = Appointment::factory()->pending()->at('2026-12-17 18:00')->create(['staff_id' => $other->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->admin)->followingRedirects()->put(route('admin.schedule.opening-hours.update'), [
        'hours' => weekPatternHours([4 => ['start_time' => '10:00', 'end_time' => '16:00']]),
    ])->assertInertia(fn (Assert $page) => $page
        ->has('errors.schedule')
        ->has('conflicts', 1)
        ->where('conflicts.0.publicId', $appointment->public_id)
        ->where('conflicts.0.staffId', $other->id));

    expect(OpeningHour::where('weekday', 4)->value('end_time'))->toBe('20:00:00');
});

it('a nyitvatartást teljes cserével menti; a null nap zárva', function () {
    $this->actingAs($this->admin)->put(route('admin.schedule.opening-hours.update'), [
        'hours' => weekPatternHours([5 => null, 6 => ['start_time' => '10:00', 'end_time' => '12:00']]),
    ])->assertRedirect(route('admin.schedule.index'))->assertInertiaFlash('toast.message', 'Nyitvatartás mentve, azonnal érvényes.');

    expect(OpeningHour::orderBy('weekday')->pluck('weekday')->all())->toBe([1, 2, 3, 4, 6])
        ->and(OpeningHour::where('weekday', 6)->value('end_time'))->toBe('12:00:00');
});

it('a hétváltás módjának váltása ütközik, ha a munkatárs egy vizit napján nem dolgozna', function () {
    $doctor = weekPatternDoctor($this->service, WeekParity::Odd);
    // 2027-01-04: ISO 1. hét, páratlan; 2026-12-28-as horgonnyal páros.
    $appointment = Appointment::factory()->at('2027-01-04 16:00')->create(['staff_id' => $doctor->id, 'service_id' => $this->service->id]);

    $this->actingAs($this->admin)->followingRedirects()->put(route('admin.schedule.week-parity.update'), [
        'week_parity_mode' => 'anchored', 'week_parity_anchor' => '2026-12-28',
    ])->assertInertia(fn (Assert $page) => $page
        ->has('errors.schedule')
        ->has('conflicts', 1)
        ->where('conflicts.0.publicId', $appointment->public_id)
        ->where('parityMode', 'iso'));

    expect(ClinicSettings::count())->toBe(0);
});

it('vizit nélkül a hétváltás sikerül, és a feloldó már az új paritást használja', function () {
    $doctor = weekPatternDoctor($this->service, WeekParity::Odd);

    $this->actingAs($this->admin)->put(route('admin.schedule.week-parity.update'), [
        'week_parity_mode' => 'anchored', 'week_parity_anchor' => '2026-12-28',
    ])->assertRedirect(route('admin.schedule.index'))->assertInertiaFlash('toast.message', 'Hétváltás mentve, azonnal érvényes.');

    $resolver = app(DayScheduleResolver::class);
    expect(app(WeekParityCalendar::class)->parityOf(CarbonImmutable::parse('2027-01-04', 'Europe/Budapest')))->toBe(WeekParity::Even)
        ->and($resolver->day($doctor, CarbonImmutable::parse('2027-01-04', 'Europe/Budapest'))->shift)->toBe([])
        ->and($resolver->day($doctor, CarbonImmutable::parse('2026-12-28', 'Europe/Budapest'))->shift)->toHaveCount(1);

    $this->put(route('admin.schedule.week-parity.update'), ['week_parity_mode' => 'iso', 'week_parity_anchor' => '2026-12-28']);
    expect(ClinicSettings::current()->week_parity_mode)->toBe(WeekParityMode::Iso)
        ->and(ClinicSettings::current()->week_parity_anchor)->toBeNull();
});

it('a beosztás oldala a hétváltás módját, horgonyát és a mostani hét paritását adja', function () {
    $doctor = weekPatternDoctor($this->service);
    ShiftRule::where('staff_id', $doctor->id)->where('weekday', 1)->update(['valid_from' => '2026-12-01', 'valid_until' => '2027-03-31']);

    $this->actingAs($this->admin)->get(route('admin.schedule.index'))->assertInertia(fn (Assert $page) => $page
        ->where('parityMode', 'iso')
        ->where('parityAnchor', null)
        ->where('currentParity', 'odd')
        ->where('shiftRules.0.validFrom', '2026-12-01')
        ->where('shiftRules.0.validUntil', '2027-03-31'));

    // 2027-01-04-es horgonytól a 2026-12-14-i hét három héttel korábbi: páros (ISO szerint az 51. hét páratlan).
    ClinicSettings::current()->fill(['week_parity_mode' => 'anchored', 'week_parity_anchor' => '2027-01-04'])->save();

    $this->get(route('admin.schedule.index'))->assertInertia(fn (Assert $page) => $page
        ->where('parityMode', 'anchored')
        ->where('parityAnchor', '2027-01-04')
        ->where('currentParity', 'even'));
});

it('magyar hibát ad a hibás heti mintára', function (string $route, Closure $payload, string $field, string $message) {
    $doctor = weekPatternDoctor($this->service);

    $this->actingAs($this->admin)->from(route('admin.schedule.index'))
        ->{$route === 'admin.schedule.shift-rules.store' ? 'post' : 'put'}(route($route), $payload($doctor))
        ->assertRedirect(route('admin.schedule.index'))
        ->assertSessionHasErrors([$field => $message]);

    expect(ShiftRule::count())->toBe(5)->and(OpeningHour::count())->toBe(5)->and(ClinicSettings::count())->toBe(0);
})->with([
    'nem hétfői horgony' => ['admin.schedule.week-parity.update', fn () => ['week_parity_mode' => 'anchored', 'week_parity_anchor' => '2026-12-29'],
        'week_parity_anchor', 'A hétváltás kezdőnapja csak hétfő lehet.'],
    'horgony nélküli rögzített mód' => ['admin.schedule.week-parity.update', fn () => ['week_parity_mode' => 'anchored'],
        'week_parity_anchor', 'A rögzített hétváltáshoz meg kell adni a kezdő hétfőt.'],
    'egymást fedő műszak (a „minden hét” a páratlant is fedi)' => ['admin.schedule.shift-rules.store',
        fn (Staff $doctor) => ['staff_id' => $doctor->id, 'weekday' => 1, 'parity' => 'odd', 'start_time' => '19:00', 'end_time' => '21:00'],
        'start_time', 'Ez a műszak átfedne egy meglévővel (10:00–20:00, minden héten). Válasszon másik időt!'],
    'fordított műszakidő' => ['admin.schedule.shift-rules.store',
        fn (Staff $doctor) => ['staff_id' => $doctor->id, 'weekday' => 6, 'parity' => 'every', 'start_time' => '16:00', 'end_time' => '10:00'],
        'end_time', 'A vége legyen későbbi a kezdeténél.'],
    'tízperces lépéstől eltérő műszakidő' => ['admin.schedule.shift-rules.store',
        fn (Staff $doctor) => ['staff_id' => $doctor->id, 'weekday' => 6, 'parity' => 'every', 'start_time' => '10:05', 'end_time' => '12:00'],
        'start_time', 'Tízperces lépésben adja meg, pl. 18:30.'],
    'fordított érvényesség' => ['admin.schedule.shift-rules.store',
        fn (Staff $doctor) => ['staff_id' => $doctor->id, 'weekday' => 6, 'parity' => 'every', 'start_time' => '10:00', 'end_time' => '12:00',
            'valid_from' => '2027-02-01', 'valid_until' => '2027-01-01'],
        'valid_until', 'Az érvényesség vége nem lehet korábbi a kezdeténél.'],
    'fordított nyitvatartás' => ['admin.schedule.opening-hours.update', fn () => ['hours' => weekPatternHours([1 => ['start_time' => '20:00', 'end_time' => '10:00']])],
        'hours.1.end_time', 'A zárás legyen későbbi a nyitásnál.'],
    'tízperces lépéstől eltérő nyitvatartás' => ['admin.schedule.opening-hours.update', fn () => ['hours' => weekPatternHours([2 => ['start_time' => '10:15', 'end_time' => '20:00']])],
        'hours.2.start_time', 'Tízperces lépésben adja meg, pl. 18:30.'],
]);

it('a nem fedő műszakot elfogadja: másik paritás, lejárt szabály, szomszédos idő', function (array $existing, array $new) {
    $doctor = Staff::factory()->create();
    ShiftRule::factory()->for($doctor)->create(['weekday' => 6, 'start_time' => '10:00', 'end_time' => '12:00', ...$existing]);

    $this->actingAs($this->admin)->post(route('admin.schedule.shift-rules.store'), [
        'staff_id' => $doctor->id, 'weekday' => 6, 'parity' => 'every', 'start_time' => '10:00', 'end_time' => '12:00', ...$new,
    ])->assertSessionHasNoErrors();

    expect(ShiftRule::where('staff_id', $doctor->id)->count())->toBe(2);
})->with([
    'páratlan és páros' => [['parity' => 'odd'], ['parity' => 'even']],
    'lejárt szabály' => [['valid_until' => '2026-12-01'], []],
    'később kezdődő szabály, előtte véget érő új' => [['valid_from' => '2027-02-01'], ['valid_until' => '2027-01-31']],
    'szomszédos idő' => [[], ['start_time' => '12:00', 'end_time' => '14:00']],
]);
