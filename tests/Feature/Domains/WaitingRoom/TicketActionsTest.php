<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\CallKind;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketActions;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
    Event::fake([QueueChanged::class]);
    $this->actions = app(TicketActions::class);
    $this->userA = User::factory()->staff()->create();
    $this->staffA = Staff::factory()->for($this->userA)->create();
    $this->userB = User::factory()->staff()->create();
    Staff::factory()->for($this->userB)->create();
});

/** A művelet hibája a `ticket` kulcson, változás és jelzés nélkül. */
function expectTicketConflict(Closure $action, Ticket $ticket, string $message): void
{
    $before = $ticket->fresh()->only(['status', 'assigned_staff_id', 'revision', 'void_reason']);
    $calls = CallEvent::count();

    try {
        $action();
        test()->fail('A műveletnek hibát kellett volna adnia.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['ticket' => [$message]]);
    }

    expect($ticket->fresh()->only(['status', 'assigned_staff_id', 'revision', 'void_reason']))->toBe($before)
        ->and(CallEvent::count())->toBe($calls);
    Event::assertNotDispatched(QueueChanged::class);
}

it('behívja a várakozó jegyet: called, a hívó a gazdája, egy call sor a trimmelt célállomással, jelzéssel', function () {
    $ticket = Ticket::factory()->waiting()->create()->refresh();

    $this->actions->call($ticket, $this->userA, '  2. rendelő ');

    expect($ticket->fresh())
        ->status->toBe(TicketStatus::Called)
        ->assigned_staff_id->toBe($this->staffA->id)
        ->revision->toBe($ticket->revision + 1);
    $call = CallEvent::sole();
    expect($call->kind)->toBe(CallKind::Call)
        ->and($call->destination)->toBe('2. rendelő')
        ->and($call->staff_id)->toBe($this->staffA->id)
        ->and($call->called_at->equalTo(now()))->toBeTrue();
    Event::assertDispatched(QueueChanged::class);
});

it('üres célállomás null', function () {
    $this->actions->call(Ticket::factory()->waiting()->create(), $this->userA, '   ');

    expect(CallEvent::sole()->destination)->toBeNull();
});

it('végigviszi az engedett átmeneteket: behívás, ellátás kezdete, vége; és az érvénytelenítést', function () {
    $ticket = Ticket::factory()->waiting()->create();

    $this->actions->call($ticket, $this->userA, null);
    $this->actions->start($ticket, $this->userA);
    expect($ticket->fresh()->status)->toBe(TicketStatus::Serving);
    $this->actions->finish($ticket, $this->userA);
    expect($ticket->fresh()->status)->toBe(TicketStatus::Done);

    $waiting = Ticket::factory()->waiting()->create();
    $this->actions->void($waiting, $this->userB, 'Elment.');
    expect($waiting->fresh())->status->toBe(TicketStatus::Void)->void_reason->toBe('Elment.');

    $called = Ticket::factory()->called($this->staffA)->create();
    $this->actions->void($called, $this->userA, 'Nem jött be.');
    expect($called->fresh()->status)->toBe(TicketStatus::Void);
});

it('a tiltott átmenet változás nélkül magyar hibát ad', function (TicketStatus $status, string $action, string $message, array $extra = []) {
    $owned = in_array($status, [TicketStatus::Called, TicketStatus::Serving], true);
    $ticket = Ticket::factory()->create(['status' => $status, 'assigned_staff_id' => $owned ? $this->staffA->id : null, ...$extra]);
    $run = fn () => match ($action) {
        'call' => $this->actions->call($ticket, $this->userA, null),
        'void' => $this->actions->void($ticket, $this->userA, 'Indok'),
        default => $this->actions->{$action}($ticket, $this->userA),
    };

    expectTicketConflict($run, $ticket, $message);
})->with([
    'várakozó ismétlése' => [TicketStatus::Waiting, 'repeat', 'Csak behívott jegy hívható újra.'],
    'várakozó visszatétele' => [TicketStatus::Waiting, 'requeue', 'Csak behívott jegy tehető vissza a sorba.'],
    'várakozó ellátása' => [TicketStatus::Waiting, 'start', 'Csak behívott jegynél kezdhető el az ellátás.'],
    'behívott lezárása' => [TicketStatus::Called, 'finish', 'Csak ellátás alatt lévő jegynél zárható le az ellátás.'],
    'saját behívott újbóli behívása' => [TicketStatus::Called, 'call', 'Ez a jegy már nem vár.'],
    'ellátás alatti érvénytelenítése' => [TicketStatus::Serving, 'void', 'Csak várakozó vagy behívott jegy érvényteleníthető.'],
    'érkezés előtti behívása' => [TicketStatus::Reserved, 'call', 'Ez a jegy már nem vár.', ['arrived_at' => null]],
    'ellátott behívása' => [TicketStatus::Done, 'call', 'Ez a jegy már lezárult.'],
    'ellátott érvénytelenítése' => [TicketStatus::Done, 'void', 'Ez a jegy már lezárult.'],
    'érvénytelen visszatétele' => [TicketStatus::Void, 'requeue', 'Ez a jegy érvénytelenítve van.'],
    'tegnapi jegy behívása' => [TicketStatus::Waiting, 'call', 'Csak a mai jegy hívható be.', ['service_date' => '2027-01-12']],
]);

it('hívásgazda: A behívja, utána B is; B hibát kap, egy hívás van, a gazda A', function () {
    $ticket = Ticket::factory()->waiting()->create();
    $this->actions->call($ticket, $this->userA, null);
    Event::fake([QueueChanged::class]);

    expectTicketConflict(fn () => $this->actions->call($ticket, $this->userB, null), $ticket, 'Ezt a jegyet közben más munkatárs hívta be.');
    expect(CallEvent::count())->toBe(1)
        ->and($ticket->fresh()->assigned_staff_id)->toBe($this->staffA->id);
});

it('az ismétlés új, nagyobb sorszámú repeat sort ad ugyanazzal a célállomással; a jegy behívott marad', function () {
    $ticket = Ticket::factory()->waiting()->create();
    $this->actions->call($ticket, $this->userA, '2. rendelő');

    $this->actions->repeat($ticket, $this->userA);

    [$call, $repeat] = CallEvent::orderBy('sequence')->get()->all();
    expect($repeat->kind)->toBe(CallKind::Repeat)
        ->and($repeat->sequence)->toBeGreaterThan($call->sequence)
        ->and($repeat->ticket_id)->toBe($ticket->id)
        ->and($repeat->destination)->toBe('2. rendelő')
        ->and($ticket->fresh()->status)->toBe(TicketStatus::Called);
});

it('a visszatétel után a jegy vár, az érkezés ideje marad, gazda nincs; újbóli behívásnál új sorszám', function () {
    $ticket = Ticket::factory()->waiting()->create(['arrived_at' => now()->subMinutes(20)]);
    $this->actions->call($ticket, $this->userA, null);

    $this->actions->requeue($ticket, $this->userA);

    expect($ticket->fresh())
        ->status->toBe(TicketStatus::Waiting)
        ->assigned_staff_id->toBeNull()
        ->arrived_at->toEqual(now()->subMinutes(20));

    $this->actions->call($ticket, $this->userB, null);
    $sequences = CallEvent::orderBy('id')->pluck('sequence')->all();
    expect($sequences)->toHaveCount(2)
        ->and($sequences[1])->toBeGreaterThan($sequences[0]);
});

it('B nem kezelheti A behívott vagy ellátás alatti jegyét', function (string $action, TicketStatus $status) {
    $ticket = Ticket::factory()->create(['status' => $status, 'assigned_staff_id' => $this->staffA->id]);
    $run = $action === 'void'
        ? fn () => $this->actions->void($ticket, $this->userB, 'Indok')
        : fn () => $this->actions->{$action}($ticket, $this->userB);

    expectTicketConflict($run, $ticket, 'Ezt a jegyet közben más munkatárs hívta be.');
})->with([
    'ismétlés' => ['repeat', TicketStatus::Called],
    'visszatétel' => ['requeue', TicketStatus::Called],
    'ellátás kezdete' => ['start', TicketStatus::Called],
    'ellátás vége' => ['finish', TicketStatus::Serving],
    'érvénytelenítés' => ['void', TicketStatus::Called],
]);

it('az admin kezelheti A behívott jegyét: ismétlés, ellátás, lezárás', function () {
    $admin = User::factory()->admin()->create();
    Staff::factory()->for($admin)->create();
    $ticket = Ticket::factory()->waiting()->create();
    $this->actions->call($ticket, $this->userA, '1. rendelő');

    $this->actions->repeat($ticket, $admin);
    $this->actions->start($ticket, $admin);
    $this->actions->finish($ticket, $admin);

    expect($ticket->fresh()->status)->toBe(TicketStatus::Done)
        ->and(CallEvent::where('kind', CallKind::Repeat)->sole()->destination)->toBe('1. rendelő');
});

it('a profil nélküli admin behív (nem foglalható profilt kap), újrahív és lezár; visszatehet és érvényteleníthet', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Aladár']);
    $waiting = Ticket::factory()->waiting()->create();

    $this->actions->call($waiting, $admin, '3. rendelő');
    $profile = $admin->fresh()->staff;

    expect($profile->only(['display_name', 'active']))->toBe(['display_name' => 'Admin Aladár', 'active' => false])
        ->and($waiting->fresh()->assigned_staff_id)->toBe($profile->id);

    $this->actions->repeat($waiting, $admin);
    $this->actions->start($waiting, $admin);
    $this->actions->finish($waiting, $admin);

    expect($waiting->fresh()->status)->toBe(TicketStatus::Done)
        ->and(CallEvent::orderBy('sequence')->get()->map->only(['staff_id', 'destination'])->all())
        ->toBe(array_fill(0, 2, ['staff_id' => $profile->id, 'destination' => '3. rendelő']))
        ->and(Staff::where('user_id', $admin->id)->count())->toBe(1);

    $called = Ticket::factory()->called($this->staffA)->create();
    $this->actions->requeue($called, $admin);
    expect($called->fresh()->status)->toBe(TicketStatus::Waiting);

    $this->actions->void($called, $admin, 'Elment.');
    expect($called->fresh()->status)->toBe(TicketStatus::Void);
});

it('a profil nélküli munkatárs továbbra sem hív be, és nem kap profilt', function () {
    $assistant = User::factory()->staff()->create();
    $waiting = Ticket::factory()->waiting()->create();

    expect(fn () => $this->actions->call($waiting, $assistant, null))
        ->toThrow(ValidationException::class, 'Behíváshoz munkatársi profil szükséges.');
    expect($waiting->fresh()->status)->toBe(TicketStatus::Waiting)
        ->and($assistant->fresh()->staff)->toBeNull();
});

it('az ellátás vége lezárja a kapcsolt vizitet: completed, revision + 1, egy AppointmentChanged(Completed)', function () {
    Event::fake([QueueChanged::class, AppointmentChanged::class]);
    $appointment = Appointment::factory()->for($this->staffA)->at('2027-01-13 09:30')->create()->refresh();
    $ticket = Ticket::factory()->serving($this->staffA)->for($appointment)->create();

    $this->actions->finish($ticket, $this->userA);

    expect($ticket->fresh()->status)->toBe(TicketStatus::Done)
        ->and($appointment->fresh())
        ->status->toBe(AppointmentStatus::Completed)
        ->revision->toBe($appointment->revision + 1);
    Event::assertDispatchedTimes(AppointmentChanged::class, 1);
    Event::assertDispatched(AppointmentChanged::class, fn (AppointmentChanged $event) => $event->change === AppointmentChange::Completed
        && $event->appointment->is($appointment));
});

it('az ellátás vége kapcsolt vizittel is egyetlen jelzést küld', function () {
    Event::fake([QueueChanged::class]);
    $appointment = Appointment::factory()->for($this->staffA)->at('2027-01-13 09:30')->create()->refresh();
    $ticket = Ticket::factory()->serving($this->staffA)->for($appointment)->create();

    $this->actions->finish($ticket, $this->userA);

    Event::assertDispatchedTimes(QueueChanged::class, 1);
});

it('az érvénytelenítés a kapcsolt vizitet visszaigazolt állapotban hagyja', function () {
    $appointment = Appointment::factory()->for($this->staffA)->at('2027-01-13 09:30')->create();
    $ticket = Ticket::factory()->waiting()->for($appointment)->create();

    $this->actions->void($ticket, $this->userB, 'Elment.');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Confirmed);
});
