<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Catalog\Category;
use App\Domains\Catalog\Service;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\Room;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/**
 * Két orvos (A és B) egy-egy vizittel ugyanazon a napon, kitalált adatokkal.
 *
 * @return array{doctorA: User, doctorB: User, visitA: Appointment, visitB: Appointment}
 */
function twoDoctors(): array
{
    $doctorA = User::factory()->staff()->create();
    $doctorB = User::factory()->staff()->create();
    $staffA = Staff::factory()->for($doctorA)->create(['display_name' => 'dr. Minta Anna']);
    $staffB = Staff::factory()->for($doctorB)->create(['display_name' => 'dr. Próba Péter']);

    $visitA = Appointment::factory()->for($staffA)->at('2027-01-13 16:00')->create();
    BookingDetails::factory()->for($visitA)->create(['owner_name' => 'Minta Márta', 'pet_name' => 'Bodri']);
    $visitB = Appointment::factory()->for($staffB)->at('2027-01-13 16:00')->create();
    BookingDetails::factory()->for($visitB)->create(['owner_name' => 'Titok Tamara', 'pet_name' => 'Pamacs']);

    return compact('doctorA', 'doctorB', 'visitA', 'visitB');
}

it('a vendéget a bejelentkezésre küldi', function () {
    $this->get(route('staff.day'))->assertRedirect(route('login'));
});

it('a munkatársnak csak a saját vizitjeit adja a napi nézetben', function () {
    ['doctorA' => $doctorA, 'visitA' => $visitA] = twoDoctors();

    $this->actingAs($doctorA)->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertOk()
        ->assertDontSee('Titok Tamara')
        ->assertDontSee('Pamacs')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Naptar/Day')
            ->where('day.date', '2027-01-13')
            ->where('day.staff.displayName', 'dr. Minta Anna')
            ->has('day.rows', 1)
            ->where('day.rows.0.appointment.publicId', $visitA->public_id)
            ->where('day.rows.0.appointment.startsAt', '2027-01-13T16:00:00+01:00')
            ->where('day.rows.0.appointment.details.ownerName', 'Minta Márta')
            ->where('staffOptions', null)
            ->where('calendar', null));
});

it('404-et ad, ha a munkatárs más orvos naptárát kéri', function () {
    ['doctorA' => $doctorA, 'visitB' => $visitB] = twoDoctors();

    $this->actingAs($doctorA)->get(route('staff.day', ['datum' => '2027-01-13', 'munkatars' => $visitB->staff_id]))
        ->assertNotFound()
        ->assertDontSee('Titok Tamara');
});

it('404-et ad más orvos vizitjére közvetlen GET és POST kéréssel is', function () {
    ['doctorA' => $doctorA, 'visitB' => $visitB] = twoDoctors();

    $this->actingAs($doctorA)->get(route('staff.appointments.show', $visitB))
        ->assertNotFound()
        ->assertDontSee('Titok Tamara');

    $this->actingAs($doctorA)->post(route('staff.appointments.perform', [$visitB, 'elfogadas']))
        ->assertNotFound()
        ->assertDontSee('Titok Tamara');
});

it('a saját vizit mélylinkje a vizit napjára visz megnyitott részletekkel', function () {
    ['doctorA' => $doctorA, 'visitA' => $visitA] = twoDoctors();

    $this->actingAs($doctorA)->get(route('staff.appointments.show', $visitA))
        ->assertRedirect(route('staff.day', ['datum' => '2027-01-13']));

    $this->actingAs($doctorA)->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertInertia(fn (Assert $page) => $page->where('initialExpandedId', $visitA->id));
});

it('a saját vizit műveletét a jogosultság után elvégzi, a csonk 503-a megszűnt', function () {
    ['doctorA' => $doctorA, 'visitA' => $visitA] = twoDoctors();

    $this->actingAs($doctorA)->post(route('staff.appointments.perform', [$visitA, 'elfogadas']))
        ->assertRedirect()
        ->assertSessionHas('expandedAppointmentId', $visitA->id);
});

it('az adminnak mindkét orvos vizitjét és részleteit megmutatja munkatárs-szűrővel', function () {
    ['visitA' => $visitA, 'visitB' => $visitB] = twoDoctors();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('staff.appointments.show', $visitB))
        ->assertRedirect(route('staff.day', ['datum' => '2027-01-13', 'munkatars' => $visitB->staff_id]));

    foreach ([$visitA, $visitB] as $visit) {
        $this->actingAs($admin)->get(route('staff.day', ['datum' => '2027-01-13', 'munkatars' => $visit->staff_id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('day.rows.0.appointment.publicId', $visit->public_id)
                ->where('day.rows.0.appointment.details.ownerName', $visit->details->owner_name)
                ->has('staffOptions', 2));
    }
});

it('naptár módhoz az adminnak minden rendelő oszlopát adja részletekkel és foglalási kínálattal', function () {
    ['visitA' => $visitA, 'visitB' => $visitB] = twoDoctors();

    $this->actingAs(User::factory()->admin()->create())->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('calendar', 2)
            ->where('calendar.0.day.staff.id', $visitA->staff_id)
            ->where('calendar.0.day.rows.0.appointment.details.ownerName', 'Minta Márta')
            ->where('calendar.1.day.staff.id', $visitB->staff_id)
            ->where('calendar.1.day.rows.0.appointment.details.ownerName', 'Titok Tamara')
            ->has('calendar.1.bookingServices')
            ->has('calendar.1.bookingOptions'));
});

it('a közös várólistán más orvos előjegyzett jegyéből csak a kódot és a módot adja', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 16:06', 'Europe/Budapest'));
    ['doctorA' => $doctorA, 'visitA' => $visitA, 'visitB' => $visitB] = twoDoctors();
    $arrived = ['service_date' => '2027-01-13', 'source' => TicketSource::Appointment, 'arrived_at' => now()];
    Ticket::factory()->for($visitA)->create([...$arrived, 'code' => 'K7M4']);
    Ticket::factory()->for($visitB)->create([...$arrived, 'code' => 'P5R2']);

    $this->actingAs($doctorA)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('today', '2027-01-13')
            ->has('queue', 2)
            ->where('queue.0.code', 'K7M4')
            ->where('queue.0.isOwn', true)
            ->where('queue.0.plannedStart', '2027-01-13T16:00:00+01:00')
            ->where('queue.1.code', 'P5R2')
            ->where('queue.1.source', 'appointment')
            ->where('queue.1.isOwn', false)
            ->where('queue.1.plannedStart', null));
});

it('belső foglalás jegyénél név szerinti behívást kér a vizitet látónak, online foglalásnál és más orvosnak nem', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 16:06', 'Europe/Budapest'));
    ['doctorA' => $doctorA, 'doctorB' => $doctorB, 'visitA' => $visitA] = twoDoctors();
    $internal = Appointment::factory()->byStaff()->for($visitA->staff)->at('2027-01-13 16:30')->create();
    BookingDetails::factory()->for($internal)->create(['owner_name' => 'Belső Berta', 'pet_name' => 'Morzsi', 'email' => null]);
    $arrived = ['service_date' => '2027-01-13', 'source' => TicketSource::Appointment, 'arrived_at' => now()];
    Ticket::factory()->for($visitA)->create([...$arrived, 'code' => 'K7M4']);
    Ticket::factory()->for($internal)->create([...$arrived, 'code' => 'H3N6']);

    $this->actingAs($doctorA)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('queue.0.code', 'K7M4')
            ->missing('queue.0.callByName')
            ->where('queue.1.code', 'H3N6')
            ->where('queue.1.callByName', ['ownerName' => 'Belső Berta', 'petName' => 'Morzsi', 'codeSent' => false]));

    $this->actingAs($doctorB)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('queue.1.code', 'H3N6')
            ->missing('queue.1.callByName'));
});

it('a jóváhagyásra várók listája az orvosnak csak a saját mai és későbbi függő kérelmeit adja, az adminnak mindenkiét', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 09:00', 'Europe/Budapest'));
    ['doctorA' => $doctorA, 'visitA' => $visitA, 'visitB' => $visitB] = twoDoctors();
    $own = Appointment::factory()->for($visitA->staff)->pending()->at('2027-01-15 10:00')->create();
    BookingDetails::factory()->for($own)->create(['pet_name' => 'Füles']);
    Appointment::factory()->for($visitA->staff)->pending()->at('2027-01-12 10:00')->create();
    $other = Appointment::factory()->for($visitB->staff)->pending()->at('2027-01-14 10:00')->create();

    $this->actingAs($doctorA)->get(route('staff.pending'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Naptar/Pending')
            ->where('staff.id', $visitA->staff_id)
            ->has('appointments', 1)
            ->where('appointments.0.id', $own->id)
            ->where('appointments.0.details.petName', 'Füles')
            ->where('appointments.0.staffName', 'dr. Minta Anna'));

    $this->actingAs($doctorA)->get(route('staff.pending', ['munkatars' => $visitB->staff_id]))->assertNotFound();

    $this->actingAs(User::factory()->admin()->create())->get(route('staff.pending'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('staff', null)
            ->has('appointments', 2)
            ->where('appointments.0.id', $other->id)
            ->where('appointments.1.id', $own->id));
});

it('a célállomás alapértéke a beosztás szerinti rendelő; ha az orvos a mostani műszakjában máshová hívott, az marad', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 15:00', 'Europe/Budapest'));
    $doctor = User::factory()->staff()->create();
    $staff = Staff::factory()->for($doctor)->create(['default_room_id' => Room::factory()->create(['name' => 'Alap'])->id]);
    // Szerda: délelőtt az 1., délután a 2. rendelő.
    ShiftRule::factory()->for($staff)->create(['weekday' => 3, 'start_time' => '08:00', 'end_time' => '12:00', 'room_id' => Room::factory()->create(['name' => '1. rendelő'])->id]);
    ShiftRule::factory()->for($staff)->create(['weekday' => 3, 'start_time' => '14:00', 'end_time' => '18:00', 'room_id' => Room::factory()->create(['name' => '2. rendelő'])->id]);
    // A délelőtti műszak behívása a délutáni alapértéket nem írja felül.
    CallEvent::factory()->create(['staff_id' => $staff->id, 'destination' => '1. rendelő', 'called_at' => now()->subHours(4)]);

    $this->actingAs($doctor)->get(route('staff.day'))->assertInertia(fn (Assert $page) => $page
        ->where('defaultDestination', '2. rendelő')
        ->where('rooms', ['1. rendelő', '2. rendelő', 'Alap']));

    CallEvent::factory()->create(['staff_id' => $staff->id, 'destination' => 'Alap', 'called_at' => now()->subMinutes(30)]);

    $this->actingAs($doctor)->get(route('staff.day'))->assertInertia(fn (Assert $page) => $page->where('defaultDestination', 'Alap'));
});

it('a függő kérelmeket naponként számolja a mai naptól', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 09:00', 'Europe/Budapest'));
    $doctor = User::factory()->staff()->create();
    $staff = Staff::factory()->for($doctor)->create();
    Appointment::factory()->for($staff)->pending()->at('2027-01-12 16:00')->create();
    Appointment::factory()->for($staff)->pending()->at('2027-01-15 16:00')->create();
    Appointment::factory()->for($staff)->pending()->at('2027-01-15 17:00')->create();
    Appointment::factory()->for($staff)->at('2027-01-20 16:00')->create();

    $this->actingAs($doctor)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pendingDays', [['date' => '2027-01-15', 'count' => 2]]));
});

it('a részleges újraolvasás a közben beérkezett kérelemmel friss függő napokat ad, a kéretlen propokat nem', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 09:00', 'Europe/Budapest'));
    $doctor = User::factory()->staff()->create();
    $staff = Staff::factory()->for($doctor)->create();

    $this->actingAs($doctor)->get(route('staff.day'))
        ->assertInertia(function (Assert $page) use ($staff) {
            $page->where('pendingDays', []);
            Appointment::factory()->for($staff)->pending()->at('2027-01-15 16:00')->create();

            // A Naptar/reload-day.ts `only` listája.
            $page->reloadOnly(['queue', 'day', 'now', 'issuing', 'pendingDays', 'bookingOptions', 'pendingAlert'], fn (Assert $reload) => $reload
                ->where('pendingDays', [['date' => '2027-01-15', 'count' => 1]])
                ->missing('bookingServices')
                ->missing('staffOptions')
                ->missing('defaultDestination'));
        });
});

/**
 * A Naptar/Day előnézet mintanapja (resources/js/demo/naptar.ts, staffDayMinta) valós beosztással, kitalált adatokkal:
 * szerda 2027-01-13, műszak 16–19, szünet 16:40–17:00, belső sáv 17–18 „Kisműtét” céllal, három vizit.
 *
 * @return array{staff: Staff, user: User}
 */
function sampleStaffDay(): array
{
    $user = User::factory()->staff()->create();
    $staff = Staff::factory()->for($user)->create(['display_name' => 'dr. Minta Anna']);
    OpeningHour::factory()->create(['weekday' => 3]);
    ShiftRule::factory()->for($staff)->create(['weekday' => 3, 'start_time' => '16:00', 'end_time' => '19:00']);
    $day = ['starts_on' => '2027-01-13'];
    ScheduleBlock::factory()->break()->for($staff)->create([...$day, 'start_time' => '16:40', 'end_time' => '17:00']);
    ScheduleBlock::factory()->internalWindow(Service::factory()->create(['name' => 'Kisműtét', 'duration_min' => 60]))
        ->for($staff)->create([...$day, 'start_time' => '17:00', 'end_time' => '18:00']);
    Appointment::factory()->for($staff)->at('2027-01-13 16:00')->create(['duration_min' => 30]);
    Appointment::factory()->for($staff)->at('2027-01-13 16:30')->create(['duration_min' => 10]);
    Appointment::factory()->for($staff)->pending()->at('2027-01-13 18:00')->create(['duration_min' => 20]);

    return compact('staff', 'user');
}

it('a mintanapon az előnézettel azonos fajtájú és sorrendű sorokat ad műszakkal', function () {
    ['user' => $user] = sampleStaffDay();

    $this->actingAs($user)->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.shift', ['startsAt' => '2027-01-13T16:00:00+01:00', 'endsAt' => '2027-01-13T19:00:00+01:00'])
            ->where('day.rows', fn ($rows) => collect($rows)->pluck('kind')->all()
                === ['appointment', 'appointment', 'break', 'internal_window', 'appointment', 'free'])
            ->where('day.rows.0.appointment.startsAt', '2027-01-13T16:00:00+01:00')
            ->where('day.rows.2', ['kind' => 'break', 'startsAt' => '2027-01-13T16:40:00+01:00', 'endsAt' => '2027-01-13T17:00:00+01:00'])
            ->where('day.rows.3', [
                'kind' => 'internal_window',
                'startsAt' => '2027-01-13T17:00:00+01:00',
                'endsAt' => '2027-01-13T18:00:00+01:00',
                'label' => 'Kisműtét',
                'free' => true,
            ])
            ->where('day.rows.4.appointment.status', 'pending')
            ->where('day.rows.5', ['kind' => 'free', 'startsAt' => '2027-01-13T18:20:00+01:00', 'endsAt' => '2027-01-13T19:00:00+01:00']));
});

it('a tervezet (nem közzétett) sávot nem mutatja', function () {
    ['staff' => $staff, 'user' => $user] = sampleStaffDay();
    ScheduleBlock::factory()->internalWindow(Service::factory()->create())->draft()->for($staff)
        ->create(['starts_on' => '2027-01-13', 'start_time' => '18:20', 'end_time' => '19:00']);

    $this->actingAs($user)->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('day.rows', 6)
            ->where('day.rows.5.kind', 'free')
            ->where('day.rows', fn ($rows) => collect($rows)->where('kind', 'internal_window')->count() === 1));
});

it('szabadságnapon nincs műszak, a vizitek továbbra is listázódnak', function () {
    ['staff' => $staff, 'user' => $user] = sampleStaffDay();
    ScheduleBlock::factory()->leave()->for($staff)->create(['starts_on' => '2027-01-13']);

    $this->actingAs($user)->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.shift', null)
            ->has('day.rows', 3)
            ->where('day.rows', fn ($rows) => collect($rows)->every(fn ($row) => $row['kind'] === 'appointment')));
});

it('más munkatárs beosztásából semmit nem mutat, az adminnak a kiválasztottét adja', function () {
    ['user' => $userA] = sampleStaffDay();
    $staffB = Staff::factory()->create(['display_name' => 'dr. Próba Péter']);
    ShiftRule::factory()->for($staffB)->create(['weekday' => 3, 'start_time' => '10:00', 'end_time' => '12:00']);
    ScheduleBlock::factory()->break()->for($staffB)->create(['starts_on' => '2027-01-13', 'start_time' => '11:00', 'end_time' => '11:15']);

    $this->actingAs($userA)->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.shift.startsAt', '2027-01-13T16:00:00+01:00')
            ->where('day.rows', fn ($rows) => collect($rows)->pluck('kind')->all()
                === ['appointment', 'appointment', 'break', 'internal_window', 'appointment', 'free']));

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('staff.day', ['datum' => '2027-01-13', 'munkatars' => $staffB->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.shift', ['startsAt' => '2027-01-13T10:00:00+01:00', 'endsAt' => '2027-01-13T12:00:00+01:00'])
            ->where('day.rows', fn ($rows) => collect($rows)->pluck('kind')->all() === ['free', 'break', 'free']));
});

it('a belső sáv csak élő vizittel foglalt, lemondottal szabad', function (string $status, bool $free) {
    ['staff' => $staff, 'user' => $user] = sampleStaffDay();
    Appointment::factory()->for($staff)->at('2027-01-13 17:20')->create(['duration_min' => 20, 'status' => $status]);

    $this->actingAs($user)->get(route('staff.day', ['datum' => '2027-01-13']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('day.rows', fn ($rows) => collect($rows)->firstWhere('kind', 'internal_window')['free'] === $free));
})->with([
    'visszaigazolt' => ['confirmed', false],
    'függő' => ['pending', false],
    'lemondott' => ['cancelled', true],
]);

it('műszakszabály nélkül a célállomás alapértéke a mai legutóbbi hívásé, enélkül az alapértelmezett rendelő, különben null', function (?string $configured, bool $calledToday, ?string $expected) {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-13 16:06', 'Europe/Budapest'));
    $doctor = User::factory()->staff()->create();
    $staff = Staff::factory()->for($doctor)->create(['default_room_id' => $configured ? Room::factory()->create(['name' => $configured])->id : null]);
    CallEvent::factory()->for($staff)->create(['destination' => 'Tegnapi', 'called_at' => now()->subDay()]);

    if ($calledToday) {
        CallEvent::factory()->for($staff)->create(['destination' => '1. rendelő']);
    }

    $this->actingAs($doctor)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page->where('defaultDestination', $expected));
})->with([
    'alapértelmezett rendelő' => ['2. rendelő', false, '2. rendelő'],
    'a mai átállítás felülírja' => ['2. rendelő', true, '1. rendelő'],
    'mai legutóbbi hívás' => [null, true, '1. rendelő'],
    'egyik sincs' => [null, false, null],
]);

it('a kézi foglalás vizittípusait a Szolgáltatások sorrendjében adja, az orvos alapértékével', function () {
    $doctor = User::factory()->staff()->create();
    $staff = Staff::factory()->for($doctor)->create();
    $second = Category::factory()->create(['sort_order' => 2]);
    $first = Category::factory()->create(['sort_order' => 1]);
    // Korábban a kategóriánkénti sorszám és a név döntött („Aaa” került volna előre); most a katalógusfa sorrendje.
    $last = Service::factory()->for($second)->create(['name' => 'Aaa', 'sort_order' => 1]);
    $middle = Service::factory()->for($first)->create(['name' => 'Zzz', 'sort_order' => 2]);
    $top = Service::factory()->for($first)->create(['name' => 'Yyy', 'sort_order' => 1]);
    $staff->update(['default_service_id' => $middle->id]);

    foreach ([$last, $middle, $top] as $service) {
        $service->staff()->attach($staff);
    }

    $this->actingAs($doctor)->get(route('staff.day'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookingServices.0.id', $top->id)
            ->where('bookingServices.1.id', $middle->id)
            ->where('bookingServices.2.id', $last->id)
            ->where('defaultServiceId', $middle->id));

    $this->actingAs(User::factory()->admin()->create())->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.0.bookingServices.0.id', $top->id)
            ->where('calendar.0.defaultServiceId', $middle->id));
});
