<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\DayScheduleResolver;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Kedd reggel; a bejegyzések szerdán (2026-12-16) vannak.
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Europe/Budapest'));
    $this->admin = User::factory()->admin()->create();

    foreach (range(1, 5) as $weekday) {
        OpeningHour::factory()->create(['weekday' => $weekday]);
    }
});

/** Kitalált orvos H–P 10–20 műszakkal, a megadott szolgáltatások jogosultja. */
function scheduleHttpDoctor(Service ...$services): Staff
{
    $staff = Staff::factory()->create();

    foreach (range(1, 5) as $weekday) {
        ShiftRule::factory()->for($staff)->create(['weekday' => $weekday]);
    }

    foreach ($services as $service) {
        $service->staff()->attach($staff);
    }

    return $staff;
}

/**
 * Szerdai bejegyzés kérése; a $overrides felülírja.
 *
 * @return array<string, mixed>
 */
function scheduleHttpBlock(array $overrides = []): array
{
    return [
        'kind' => 'break', 'staff_id' => null, 'starts_on' => '2026-12-16', 'ends_on' => null,
        'start_time' => '18:00', 'end_time' => '18:30', 'recurring' => false, 'target' => null, ...$overrides,
    ];
}

it('a vendéget a bejelentkezésre küldi', function () {
    $this->get(route('admin.schedule.index'))->assertRedirect(route('login'));
});

it('a munkatársnak 403-at ad minden beosztás-útvonalon', function (string $method, Closure $url) {
    $this->actingAs(User::factory()->staff()->create())->{$method}($url(), [])->assertForbidden();
})->with([
    'beosztás' => ['get', fn () => route('admin.schedule.index')],
    'új bejegyzés' => ['post', fn () => route('admin.schedule.blocks.store')],
    'törlés' => ['delete', fn () => route('admin.schedule.blocks.destroy', ScheduleBlock::factory()->create())],
    'közzététel' => ['post', fn () => route('admin.schedule.publish')],
]);

it('a beosztás oldalát valós adatból tölti: a ma vagy később érvényes, a futó ismétlődő és a tervezet bejegyzés', function () {
    $doctor = scheduleHttpDoctor();
    Staff::factory()->inactive()->create();
    $category = Category::factory()->create(['name' => 'Beavatkozások']);
    Category::factory()->inactive()->create();
    $service = Service::factory()->for($category)->create(['name' => 'Kisműtét']);
    Service::factory()->for($category)->archived()->create();

    ScheduleBlock::factory()->for($doctor)->create(['starts_on' => '2026-12-14']);
    $running = ScheduleBlock::factory()->for($doctor)->recurring()->create(['starts_on' => '2026-12-07', 'note' => 'Ebédszünet']);
    ScheduleBlock::factory()->for($doctor)->recurring()->create(['starts_on' => '2026-11-02', 'recurring_until' => '2026-12-14']);
    $draft = ScheduleBlock::factory()->for($doctor)->internalWindow($service)->draft()->create(['starts_on' => '2026-12-09', 'start_time' => '17:00', 'end_time' => '18:00']);
    $leave = ScheduleBlock::factory()->for($doctor)->leave()->create(['starts_on' => '2027-01-25', 'ends_on' => '2027-01-29']);

    $this->actingAs($this->admin)->get(route('admin.schedule.index'))->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Schedule', shouldExist: true)
        ->where('today', '2026-12-15')
        ->where('isoWeek', 51)
        ->has('staff', 1)
        ->where('staff.0.id', $doctor->id)
        ->has('openingHours', 5)
        ->where('openingHours.0', ['weekday' => 1, 'startTime' => '10:00', 'endTime' => '20:00'])
        ->has('shiftRules', 5)
        ->where('shiftRules.0.staffId', $doctor->id)
        ->where('shiftRules.0.parity', 'every')
        ->where('shiftRules.0.startTime', '10:00')
        ->has('blocks', 3)
        ->where('blocks.0', [
            'id' => $running->id, 'kind' => 'break', 'staffId' => $doctor->id,
            'startsAt' => '2026-12-07T12:00:00+01:00', 'endsAt' => '2026-12-07T12:30:00+01:00',
            'recurring' => true, 'published' => true, 'serviceLabel' => null, 'targetKey' => null, 'note' => 'Ebédszünet',
        ])
        ->where('blocks.1.id', $draft->id)
        ->where('blocks.1.published', false)
        ->where('blocks.1.serviceLabel', 'Kisműtét')
        ->where('blocks.1.targetKey', "service:{$service->id}")
        ->where('blocks.2.id', $leave->id)
        ->where('blocks.2.startsAt', '2027-01-25T00:00:00+01:00')
        ->where('blocks.2.endsAt', '2027-01-30T00:00:00+01:00')
        ->where('draft', null)
        ->where('conflicts', [])
        ->where('internalTargets', [
            ['key' => "category:{$category->id}", 'label' => 'Beavatkozások'],
            ['key' => "service:{$service->id}", 'label' => 'Kisműtét'],
        ]));
});

it('meglévő függő vizitre felvitt szünetnél a tervezet és az ütközéslista jön vissza, és semmi nem változik (ATVETEL 02 · 5.)', function () {
    $service = Service::factory()->create(['name' => 'Kontroll', 'duration_min' => 20]);
    $doctor = scheduleHttpDoctor($service);
    $appointment = Appointment::factory()->pending()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Ütközés Ödönke',
        'pet_name' => 'Zsömlekutya',
        'email' => 'utkozes.odonke@example.test',
        'optional_note' => 'Sántít a hátsó lábára',
    ]);
    $before = $appointment->fresh()->only(['status', 'starts_at', 'ends_at', 'updated_at']);

    $response = $this->actingAs($this->admin)->followingRedirects()
        ->post(route('admin.schedule.blocks.store'), scheduleHttpBlock(['staff_id' => $doctor->id]));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Schedule')
        ->has('errors.schedule')
        ->where('draft.kind', 'break')
        ->where('draft.staffId', $doctor->id)
        ->where('draft.startsAt', '2026-12-16T18:00:00+01:00')
        ->where('draft.endsAt', '2026-12-16T18:30:00+01:00')
        ->has('conflicts', 1)
        ->where('conflicts.0.publicId', $appointment->public_id)
        ->where('conflicts.0.staffId', $doctor->id)
        ->where('conflicts.0.startsAt', '2026-12-16T18:00:00+01:00')
        ->where('conflicts.0.serviceName', 'Kontroll')
        ->where('conflicts.0.status', 'pending')
        ->where('conflicts.0.reason', 'Szünet fedi.')
        ->has('blocks', 0));
    $response->assertDontSee('Ütközés Ödönke')->assertDontSee('Zsömlekutya')
        ->assertDontSee('utkozes.odonke@example.test')->assertDontSee('Sántít');

    expect(ScheduleBlock::count())->toBe(0)
        ->and($appointment->fresh()->only(['status', 'starts_at', 'ends_at', 'updated_at']))->toEqual($before);
});

it('a nem sáv bejegyzés azonnal érvényes', function () {
    $doctor = scheduleHttpDoctor();

    $this->actingAs($this->admin)->post(route('admin.schedule.blocks.store'), scheduleHttpBlock(['staff_id' => $doctor->id, 'recurring' => true]))
        ->assertRedirect(route('admin.schedule.index'))
        ->assertInertiaFlash('toast.message', 'Mentve, azonnal érvényes.');

    $block = ScheduleBlock::sole();
    expect($block->kind)->toBe(ScheduleBlockKind::Break)
        ->and($block->recurring)->toBeTrue()
        ->and($block->published_at)->not->toBeNull()
        ->and($block->created_by)->toBe($this->admin->id);
});

it('a mentett sáv tervezet: a feloldóban csak a közzététel után számít', function () {
    $doctor = scheduleHttpDoctor();
    $wednesday = CarbonImmutable::parse('2026-12-16', 'Europe/Budapest');

    $this->actingAs($this->admin)->post(route('admin.schedule.blocks.store'), scheduleHttpBlock([
        'kind' => 'online_window', 'staff_id' => $doctor->id, 'start_time' => '16:00', 'end_time' => '20:00',
    ]))->assertInertiaFlash('toast.message', 'Mentve tervezetként. A közzétételig a gazdi nem látja.');

    expect(ScheduleBlock::sole()->published_at)->toBeNull()
        ->and(app(DayScheduleResolver::class)->day($doctor, $wednesday)->publicWindows)->toBe([]);

    $this->post(route('admin.schedule.publish'))
        ->assertRedirect(route('admin.schedule.index'))
        ->assertInertiaFlash('toast.message', 'Közzétéve: 1 bejegyzés. Az online sávok mostantól foglalhatók.');

    $windows = app(DayScheduleResolver::class)->day($doctor, $wednesday)->publicWindows;
    expect(ScheduleBlock::sole()->published_at)->not->toBeNull()
        ->and($windows)->toHaveCount(1)
        ->and($windows[0]->start->format('H:i'))->toBe('16:00')
        ->and($windows[0]->end->format('H:i'))->toBe('20:00');
});

it('a sáv mentése ütközésnél elmarad, ha közzétéve ütközne', function () {
    $service = Service::factory()->create();
    $other = Service::factory()->create();
    $doctor = scheduleHttpDoctor($service, $other);
    Appointment::factory()->pending()->at('2026-12-16 17:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);

    $this->actingAs($this->admin)->followingRedirects()->post(route('admin.schedule.blocks.store'), scheduleHttpBlock([
        'kind' => 'internal_window', 'staff_id' => $doctor->id, 'start_time' => '17:00', 'end_time' => '18:00', 'target' => "service:{$other->id}",
    ]))->assertInertia(fn (Assert $page) => $page
        ->has('conflicts', 1)
        ->where('conflicts.0.reason', 'Belső speciális sáv fedi.')
        ->where('draft.targetKey', "service:{$other->id}"));

    expect(ScheduleBlock::count())->toBe(0);
});

it('ha a közzététel ütközik, egyik sáv sem lesz közzétéve, és a lista visszajön', function () {
    $service = Service::factory()->create();
    $other = Service::factory()->create();
    $doctor = scheduleHttpDoctor($service, $other);
    $appointment = Appointment::factory()->pending()->at('2026-12-16 17:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    ScheduleBlock::factory()->for($doctor)->onlineWindow()->draft()->create(['starts_on' => '2026-12-17']);
    ScheduleBlock::factory()->for($doctor)->internalWindow($other)->draft()->create(['starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '18:00']);

    $this->actingAs($this->admin)->followingRedirects()->post(route('admin.schedule.publish'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('errors.schedule')
            ->where('draft', null)
            ->has('conflicts', 1)
            ->where('conflicts.0.publicId', $appointment->public_id));

    expect(ScheduleBlock::whereNotNull('published_at')->count())->toBe(0);
});

it('a tervezet szabadon törölhető', function () {
    $service = Service::factory()->create();
    $other = Service::factory()->create();
    $doctor = scheduleHttpDoctor($service, $other);
    Appointment::factory()->pending()->at('2026-12-16 17:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    $draft = ScheduleBlock::factory()->for($doctor)->internalWindow($other)->draft()->create(['starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '18:00']);

    $this->actingAs($this->admin)->delete(route('admin.schedule.blocks.destroy', $draft))
        ->assertRedirect(route('admin.schedule.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Törölve: Belső speciális sáv.');

    expect(ScheduleBlock::count())->toBe(0);
});

it('az érvényes szünet törlése ütközés nélkül sikerül', function () {
    $service = Service::factory()->create();
    $doctor = scheduleHttpDoctor($service);
    Appointment::factory()->pending()->at('2026-12-16 17:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    $break = ScheduleBlock::factory()->for($doctor)->create(['starts_on' => '2026-12-16', 'start_time' => '18:00', 'end_time' => '18:30']);

    $this->actingAs($this->admin)->delete(route('admin.schedule.blocks.destroy', $break))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Törölve: Szünet.');

    expect(ScheduleBlock::count())->toBe(0);
});

it('az érvényes bejegyzés törlése ütközésnél elmarad', function () {
    $service = Service::factory()->create();
    $doctor = scheduleHttpDoctor($service);
    ShiftRule::query()->delete();
    $override = ScheduleBlock::factory()->for($doctor)->shiftOverride()->create(['starts_on' => '2026-12-16', 'start_time' => '16:00', 'end_time' => '20:00']);
    Appointment::factory()->pending()->at('2026-12-16 17:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);

    $this->actingAs($this->admin)->followingRedirects()->delete(route('admin.schedule.blocks.destroy', $override))
        ->assertInertia(fn (Assert $page) => $page->has('errors.schedule')->has('conflicts', 1));

    expect(ScheduleBlock::count())->toBe(1);
});

it('ugyanannak a munkatársnak két belső sávja nem fedheti egymást (K8)', function (array $existing, array $new, bool $otherStaff, ?string $error) {
    $service = Service::factory()->create();
    $doctor = scheduleHttpDoctor($service);
    $colleague = scheduleHttpDoctor($service);
    ScheduleBlock::factory()->for($doctor)->internalWindow($service)->draft()->create($existing);

    $response = $this->actingAs($this->admin)->post(route('admin.schedule.blocks.store'), scheduleHttpBlock([
        'kind' => 'internal_window', 'staff_id' => ($otherStaff ? $colleague : $doctor)->id, 'target' => "service:{$service->id}", ...$new,
    ]));

    if ($error === null) {
        $response->assertSessionHasNoErrors();
        expect(ScheduleBlock::count())->toBe(2);
    } else {
        $response->assertSessionHasErrors(['start_time' => $error]);
        expect(ScheduleBlock::count())->toBe(1);
    }
})->with([
    'szerdánként 17–18 és egyszeri szerdai 17:30–18:30' => [
        ['starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '18:00', 'recurring' => true],
        ['starts_on' => '2026-12-23', 'start_time' => '17:30', 'end_time' => '18:30'],
        false,
        'Ez a speciális sáv átfedne egy másikkal (szerda 17:00–18:00, hetente). Válasszon másik időt!',
    ],
    'egyszeri szerdai 17:30–18:30, utána szerdánként 17–18' => [
        ['starts_on' => '2026-12-23', 'start_time' => '17:30', 'end_time' => '18:30'],
        ['starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '18:00', 'recurring' => true],
        false,
        'Ez a speciális sáv átfedne egy másikkal (december 23. 17:30–18:30). Válasszon másik időt!',
    ],
    'két ismétlődő ugyanazon a napon' => [
        ['starts_on' => '2026-12-23', 'start_time' => '17:00', 'end_time' => '18:00', 'recurring' => true],
        ['starts_on' => '2026-12-16', 'start_time' => '17:50', 'end_time' => '19:00', 'recurring' => true],
        false,
        'Ez a speciális sáv átfedne egy másikkal (szerda 17:00–18:00, hetente). Válasszon másik időt!',
    ],
    'másik munkatárs' => [
        ['starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '18:00', 'recurring' => true],
        ['starts_on' => '2026-12-23', 'start_time' => '17:30', 'end_time' => '18:30'],
        true,
        null,
    ],
    'szomszédos idő (18–19)' => [
        ['starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '18:00', 'recurring' => true],
        ['starts_on' => '2026-12-23', 'start_time' => '18:00', 'end_time' => '19:00'],
        false,
        null,
    ],
    'az ismétlődés már véget ért' => [
        ['starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '18:00', 'recurring' => true, 'recurring_until' => '2026-12-17'],
        ['starts_on' => '2026-12-23', 'start_time' => '17:30', 'end_time' => '18:30'],
        false,
        null,
    ],
    'egyszeri, másik napon' => [
        ['starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '18:00'],
        ['starts_on' => '2026-12-17', 'start_time' => '17:30', 'end_time' => '18:30'],
        false,
        null,
    ],
]);

it('magyar hibát ad minden érvénytelen bejegyzésre, és nem ment', function (Closure $payload, string $field, string $message) {
    $doctor = scheduleHttpDoctor();

    $this->actingAs($this->admin)->post(route('admin.schedule.blocks.store'), $payload($doctor))
        ->assertSessionHasErrors([$field => $message]);

    expect(ScheduleBlock::count())->toBe(0);
})->with([
    'ismeretlen típus' => [fn () => scheduleHttpBlock(['kind' => 'holiday']), 'kind', 'Válassza ki a bejegyzés típusát!'],
    'nem tízperces kezdés' => [fn () => scheduleHttpBlock(['start_time' => '18:05']), 'start_time', 'Tízperces lépésben adja meg, pl. 18:30.'],
    'hiányzó vég' => [fn () => scheduleHttpBlock(['end_time' => '']), 'end_time', 'Tízperces lépésben adja meg, pl. 18:30.'],
    'vég a kezdés előtt' => [fn () => scheduleHttpBlock(['end_time' => '17:00']), 'end_time', 'A vége legyen későbbi a kezdeténél.'],
    'vég a kezdéssel egyszerre' => [fn () => scheduleHttpBlock(['end_time' => '18:00']), 'end_time', 'A vége legyen későbbi a kezdeténél.'],
    'nem létező dátum' => [fn () => scheduleHttpBlock(['starts_on' => '2027-02-30']), 'starts_on', 'Adja meg így: 2027-01-13.'],
    'rossz dátumformátum' => [fn () => scheduleHttpBlock(['starts_on' => '2027.01.13']), 'starts_on', 'Adja meg így: 2027-01-13.'],
    'utolsó nap az első előtt' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'leave', 'staff_id' => $doctor->id, 'starts_on' => '2027-01-13', 'ends_on' => '2027-01-12']),
        'ends_on', 'Az utolsó nap nem lehet korábbi az elsőnél.',
    ],
    'hiányzó utolsó nap' => [fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'closure', 'ends_on' => null]), 'ends_on', 'Adja meg így: 2027-01-13.'],
    'szabadság munkatárs nélkül' => [fn () => scheduleHttpBlock(['kind' => 'leave', 'ends_on' => '2026-12-16']), 'staff_id', 'Ehhez válasszon munkatársat!'],
    'sáv munkatárs nélkül' => [fn () => scheduleHttpBlock(['kind' => 'online_window']), 'staff_id', 'Ehhez válasszon munkatársat!'],
    'zárás munkatárssal' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'closure', 'staff_id' => $doctor->id, 'ends_on' => '2026-12-16']),
        'staff_id', 'A zárás és az eltérő nyitvatartás csak a teljes rendelőre vonatkozhat.',
    ],
    'eltérő nyitvatartás munkatárssal' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'opening_override', 'staff_id' => $doctor->id]),
        'staff_id', 'A zárás és az eltérő nyitvatartás csak a teljes rendelőre vonatkozhat.',
    ],
    'inaktív munkatárs' => [fn () => scheduleHttpBlock(['staff_id' => Staff::factory()->inactive()->create()->id]), 'staff_id', 'Csak aktív munkatárs választható.'],
    'ismétlődő egyedi műszak' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'shift_override', 'staff_id' => $doctor->id, 'recurring' => true]),
        'recurring', 'Ismétlődés csak szünetnél és sávnál lehet.',
    ],
    'ismétlődő eltérő nyitvatartás' => [
        fn () => scheduleHttpBlock(['kind' => 'opening_override', 'recurring' => true]),
        'recurring', 'Ismétlődés csak szünetnél és sávnál lehet.',
    ],
    'ismétlődő szabadság' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'leave', 'staff_id' => $doctor->id, 'ends_on' => '2026-12-16', 'recurring' => true]),
        'recurring', 'Ismétlődés csak szünetnél és sávnál lehet.',
    ],
    'belső sáv cél nélkül' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'internal_window', 'staff_id' => $doctor->id]),
        'target', 'Válassza ki, mi foglalható ebbe a sávba!',
    ],
    'belső sáv inaktív kategóriával' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'internal_window', 'staff_id' => $doctor->id, 'target' => 'category:'.Category::factory()->inactive()->create()->id]),
        'target', 'Válassza ki, mi foglalható ebbe a sávba!',
    ],
    'belső sáv archivált szolgáltatással' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'internal_window', 'staff_id' => $doctor->id, 'target' => 'service:'.Service::factory()->archived()->create()->id]),
        'target', 'Válassza ki, mi foglalható ebbe a sávba!',
    ],
    'belső sáv hibás célkulccsal' => [
        fn (Staff $doctor) => scheduleHttpBlock(['kind' => 'internal_window', 'staff_id' => $doctor->id, 'target' => 'staff:1']),
        'target', 'Válassza ki, mi foglalható ebbe a sávba!',
    ],
]);
