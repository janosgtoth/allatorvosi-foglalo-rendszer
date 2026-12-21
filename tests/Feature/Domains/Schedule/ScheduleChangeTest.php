<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\Schedule\ScheduleChange;
use App\Domains\Schedule\ScheduleConflictException;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Kedd reggel; a vizitek szerdán (2026-12-16) vannak.
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Europe/Budapest'));
    $this->admin = User::factory()->admin()->create();

    foreach (range(1, 5) as $weekday) {
        OpeningHour::factory()->create(['weekday' => $weekday]);
    }
});

/** Kitalált orvos H–P 10–20 műszakkal, a megadott szolgáltatások jogosultja. */
function changeDoctor(Service ...$services): Staff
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
 * Szerdai szünet a munkatársnak (null: a teljes rendelőnek).
 *
 * @return array<string, mixed>
 */
function changeBreak(?Staff $staff, string $start = '18:00', string $end = '18:30'): array
{
    return [
        'kind' => ScheduleBlockKind::Break, 'staff_id' => $staff?->id, 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-16',
        'start_time' => $start, 'end_time' => $end, 'published_at' => now(),
    ];
}

/** A ScheduleConflictException listája; ha nincs kivétel, a teszt elbukik. */
function changeConflicts(Closure $change): array
{
    try {
        $change();
    } catch (ScheduleConflictException $exception) {
        return $exception->conflicts();
    }

    throw new RuntimeException('Ütközést vártunk.');
}

it('a meglévő függő vizitre felvitt szünetnél tételes ütközéslistát ad, és semmi nem változik (ATVETEL 02 · 5.)', function () {
    $service = Service::factory()->create(['name' => 'Kontroll', 'duration_min' => 20]);
    $doctor = changeDoctor($service);
    $appointment = Appointment::factory()->pending()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    $before = $appointment->fresh()->only(['status', 'starts_at', 'ends_at', 'updated_at']);
    $blocks = ScheduleBlock::count();

    $conflicts = changeConflicts(fn () => app(ScheduleChange::class)->addBlock(changeBreak($doctor), $this->admin));

    expect($conflicts)->toBe([[
        'appointmentId' => $appointment->id,
        'publicId' => $appointment->public_id,
        'staffId' => $doctor->id,
        'startsAt' => '2026-12-16T18:00:00+01:00',
        'endsAt' => '2026-12-16T18:20:00+01:00',
        'serviceName' => 'Kontroll',
        'status' => AppointmentStatus::Pending,
        'reason' => 'Szünet fedi.',
    ]])
        ->and(ScheduleBlock::count())->toBe($blocks)
        ->and($appointment->fresh()->only(['status', 'starts_at', 'ends_at', 'updated_at']))->toEqual($before);
});

it('visszaigazolt vizitnél is ütközik', function () {
    $service = Service::factory()->create();
    $doctor = changeDoctor($service);
    Appointment::factory()->at('2026-12-16 18:10')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);

    $conflicts = changeConflicts(fn () => app(ScheduleChange::class)->addBlock(changeBreak($doctor), $this->admin));

    expect($conflicts)->toHaveCount(1)
        ->and($conflicts[0]['status'])->toBe(AppointmentStatus::Confirmed);
});

it('nem ütközik a lemondott, elutasított, már véget ért és a másik munkatárs vizitje', function (Closure $appointment) {
    $service = Service::factory()->create(['duration_min' => 20]);
    $doctor = changeDoctor($service);
    $appointment($doctor, $service, $this);

    $block = app(ScheduleChange::class)->addBlock(changeBreak($doctor), $this->admin);

    expect($block->exists)->toBeTrue()
        ->and(ScheduleBlock::whereKey($block->id)->exists())->toBeTrue();
})->with([
    'lemondott' => [fn (Staff $doctor, Service $service) => Appointment::factory()->cancelled()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id])],
    'elutasított' => [fn (Staff $doctor, Service $service) => Appointment::factory()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id, 'status' => AppointmentStatus::Rejected])],
    'véget ért' => [function (Staff $doctor, Service $service, $test) {
        Appointment::factory()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
        $test->travelTo(CarbonImmutable::parse('2026-12-16 18:25', 'Europe/Budapest'));
    }],
    'másik munkatársé' => [fn (Staff $doctor, Service $service) => Appointment::factory()->at('2026-12-16 18:00')->create(['staff_id' => changeDoctor($service)->id, 'service_id' => $service->id])],
]);

it('a teljes rendelős zárás mindkét munkatárs vizitjét időrendben listázza', function () {
    $service = Service::factory()->create();
    $first = changeDoctor($service);
    $second = changeDoctor($service);
    $late = Appointment::factory()->at('2026-12-16 17:00')->create(['staff_id' => $first->id, 'service_id' => $service->id]);
    $early = Appointment::factory()->pending()->at('2026-12-16 11:00')->create(['staff_id' => $second->id, 'service_id' => $service->id]);

    $conflicts = changeConflicts(fn () => app(ScheduleChange::class)->addBlock([
        'kind' => ScheduleBlockKind::Closure, 'staff_id' => null, 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-16', 'published_at' => now(),
    ], $this->admin));

    expect(array_column($conflicts, 'appointmentId'))->toBe([$early->id, $late->id])
        ->and(array_column($conflicts, 'reason'))->toBe(['Zárás fedi.', 'Zárás fedi.'])
        ->and(ScheduleBlock::count())->toBe(0);
});

it('a belső sáv közzététele ütközik, ha a célja nem engedi a meglévő általános vizitet', function () {
    $general = Service::factory()->create();
    $special = Service::factory()->create();
    $doctor = changeDoctor($general, $special);
    $appointment = Appointment::factory()->at('2026-12-16 17:00')->create(['staff_id' => $doctor->id, 'service_id' => $general->id]);
    $draft = ScheduleBlock::factory()->internalWindow($special)->draft()->for($doctor)->create([
        'starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '19:00',
    ]);

    $conflicts = changeConflicts(fn () => app(ScheduleChange::class)->publishDrafts($this->admin));

    expect(array_column($conflicts, 'appointmentId'))->toBe([$appointment->id])
        ->and($conflicts[0]['reason'])->toBe('Belső speciális sáv fedi.')
        ->and($draft->fresh()->published_at)->toBeNull();
});

it('a belső sáv közzététele sikerül, ha a cél engedi és a vizit teljesen a sávban van', function () {
    $special = Service::factory()->create(['duration_min' => 30]);
    $doctor = changeDoctor($special);
    Appointment::factory()->at('2026-12-16 17:00')->create(['staff_id' => $doctor->id, 'service_id' => $special->id]);
    $draft = ScheduleBlock::factory()->internalWindow($special)->draft()->for($doctor)->create([
        'starts_on' => '2026-12-16', 'start_time' => '17:00', 'end_time' => '19:00',
    ]);

    expect(app(ScheduleChange::class)->publishDrafts($this->admin))->toBe(1)
        ->and($draft->fresh()->published_at)->not->toBeNull();
});

it('a meglévő online vizit alatti online sáv törlése nem ütközik, mert a munkatárs dolgozik', function () {
    $service = Service::factory()->create();
    $doctor = changeDoctor($service);
    $window = ScheduleBlock::factory()->onlineWindow()->for($doctor)->create(['starts_on' => '2026-12-16']);
    Appointment::factory()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);

    app(ScheduleChange::class)->deleteBlock($window, $this->admin);

    expect(ScheduleBlock::whereKey($window->id)->exists())->toBeFalse();
});

it('a műszakszabály törlése és a nyitvatartás szűkítése ütközik a meglévő vizittel', function () {
    $service = Service::factory()->create(['duration_min' => 30]);
    $doctor = changeDoctor($service);
    $other = changeDoctor($service);
    Appointment::factory()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    Appointment::factory()->at('2026-12-16 19:00')->create(['staff_id' => $other->id, 'service_id' => $service->id]);
    $wednesday = ShiftRule::where('staff_id', $doctor->id)->where('weekday', 3)->sole();
    $change = app(ScheduleChange::class);

    $shiftConflicts = changeConflicts(fn () => $change->deleteShiftRule($wednesday, $this->admin));
    $openingConflicts = changeConflicts(fn () => $change->saveOpeningHours(
        array_fill(1, 5, ['start_time' => '10:00', 'end_time' => '18:20']),
        $this->admin,
    ));

    expect(array_column($shiftConflicts, 'reason'))->toBe(['A munkatárs ekkor nem dolgozik.'])
        ->and(array_column($openingConflicts, 'reason'))->toBe(['A rendelő ekkor zárva.', 'A rendelő ekkor zárva.'])
        ->and($wednesday->fresh())->not->toBeNull()
        ->and(OpeningHour::where('end_time', '20:00')->count())->toBe(5);
});

it('próba módban ugyanazt a listát adja, és semmit nem ment', function () {
    $service = Service::factory()->create();
    $doctor = changeDoctor($service);
    Appointment::factory()->pending()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    $change = app(ScheduleChange::class);

    $dryConflicts = changeConflicts(fn () => $change->addBlock(changeBreak($doctor), $this->admin, dryRun: true));
    $realConflicts = changeConflicts(fn () => $change->addBlock(changeBreak($doctor), $this->admin));
    $change->addBlock(changeBreak($doctor, '12:00', '12:30'), $this->admin, dryRun: true);

    expect($dryConflicts)->toBe($realConflicts)
        ->and(ScheduleBlock::count())->toBe(0);
});

it('a már korábban sem illeszkedő vizit nem akasztja meg a beosztás felépítését', function () {
    $service = Service::factory()->create();
    $doctor = changeDoctor($service);
    // Szombaton nincs nyitvatartás: ez a vizit a változás előtt sem volt elhelyezhető (pl. átvett régi foglalás).
    Appointment::factory()->at('2026-12-19 11:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);

    app(ScheduleChange::class)->addBlock(changeBreak($doctor), $this->admin);
    app(ScheduleChange::class)->addShiftRule(['staff_id' => $doctor->id, 'weekday' => 4, 'parity' => 'odd', 'start_time' => '10:00', 'end_time' => '12:00'], $this->admin);

    expect(ScheduleBlock::count())->toBe(1);
});

it('az ütközéslistában nincs gazdinév, kisállatnév, e-mail-cím és panasz', function () {
    $service = Service::factory()->create();
    $doctor = changeDoctor($service);
    $appointment = Appointment::factory()->at('2026-12-16 18:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Gazdag Zebulonka', 'pet_name' => 'Pöttyös Ubulka',
        'email' => 'zebulonka.utkozes@example.test', 'optional_note' => 'Sántikál a bal hátsó lábára',
    ]);

    $serialized = json_encode(changeConflicts(fn () => app(ScheduleChange::class)->addBlock(changeBreak($doctor), $this->admin)), JSON_UNESCAPED_UNICODE);

    expect($serialized)->not->toContain('Zebulonka')
        ->not->toContain('Ubulka')
        ->not->toContain('@example.test')
        ->not->toContain('Sántikál');
});

it('a profil inaktiválását és a foglalhatóság kikapcsolását jövőbeli vizit mellett elutasítja', function (array $payload, string $field) {
    $user = User::factory()->staff()->create();
    $doctor = Staff::factory()->for($user)->create();
    $service = Service::factory()->create();
    Appointment::factory()->pending()->at('2027-01-13 16:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);
    Appointment::factory()->at('2027-01-20 10:00')->create(['staff_id' => $doctor->id, 'service_id' => $service->id]);

    $this->actingAs($this->admin)->patch(route('admin.accounts.update', $user), [
        'name' => 'Új Név', 'email' => $user->email, 'role' => 'staff', 'display_name' => $doctor->display_name, ...$payload,
    ])->assertSessionHasErrors([$field => 'A munkatársnak 2 jövőbeli vizitje van (első: január 13., 16:00). Előbb rendezze ezeket.']);

    expect($user->fresh()->only(['name', 'active']))->toBe(['name' => $user->name, 'active' => true])
        ->and($doctor->fresh()->active)->toBeTrue();
})->with([
    'fiók inaktiválása' => [['active' => false, 'bookable' => true], 'active'],
    'foglalhatóság kikapcsolása' => [['active' => true, 'bookable' => false], 'bookable'],
]);

it('múltbeli vizit mellett a profil inaktiválható', function () {
    $user = User::factory()->staff()->create();
    $doctor = Staff::factory()->for($user)->create();
    Appointment::factory()->at('2026-12-14 16:00')->create(['staff_id' => $doctor->id, 'service_id' => Service::factory()->create()->id]);

    $this->actingAs($this->admin)->patch(route('admin.accounts.update', $user), [
        'name' => $user->name, 'email' => $user->email, 'role' => 'staff', 'active' => true, 'bookable' => false,
    ])->assertSessionHasNoErrors();

    expect($doctor->fresh()->active)->toBeFalse();
});
