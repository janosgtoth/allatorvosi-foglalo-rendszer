<?php

use App\Domains\Appointments\Actions\ApproveAppointment;
use App\Domains\Appointments\Actions\BookAppointment;
use App\Domains\Appointments\Actions\RejectAppointment;
use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentChange;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingRequest;
use App\Domains\Appointments\Events\AppointmentChanged;
use App\Domains\Availability\Slot;
use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\Channel;
use App\Domains\Catalog\Service;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    Event::fake([AppointmentChanged::class]);
    $this->day = Atvetel03Day::create();
    $this->actor = User::factory()->staff()->create();
});

/** A hiba üzenete az appointment kulcson; ha nem ValidationException jön, a teszt elbukik. */
function raFailure(Closure $review): string
{
    try {
        $review();
    } catch (ValidationException $exception) {
        return $exception->errors()['appointment'][0];
    }

    throw new RuntimeException('Nem jött ValidationException.');
}

/** @return list<string> HH:MM, budapesti idő */
function raPublicStarts(Service $service): array
{
    return array_map(
        fn (Slot $slot): string => $slot->startsAt->setTimezone('Europe/Budapest')->format('H:i'),
        app(SlotFinder::class)->publicStarts($service, null, CarbonImmutable::parse(Atvetel03Day::DATE, 'Europe/Budapest')),
    );
}

function raEvents(AppointmentChange $change): int
{
    return Event::dispatched(AppointmentChanged::class, fn (AppointmentChanged $event) => $event->change === $change)->count();
}

it('ATVETEL 03 · 2.: az elutasítás után azonnal újraszámol, és a hely foglalható', function () {
    $rejected = app(RejectAppointment::class)->handle($this->day->pendingRequest, $this->actor);

    expect($rejected->fresh())->status->toBe(AppointmentStatus::Rejected)->revision->toBe(2)
        ->and(Ticket::count())->toBe(0)
        ->and(raEvents(AppointmentChange::Rejected))->toBe(1)
        ->and(Event::dispatched(AppointmentChanged::class))->toHaveCount(1)
        ->and(raPublicStarts($this->day->vaccination))->toBe(['16:00', '16:10', '16:20', '16:30', '18:00', '18:10', '18:20', '18:30', '18:40', '18:50'])
        ->and(raPublicStarts($this->day->control))->toBe(['16:00', '16:10', '18:00', '18:10', '18:20', '18:30']);

    $booked = app(BookAppointment::class)->handle(new BookingRequest(
        service: $this->day->control,
        staff: $this->day->staffA,
        startsAt: CarbonImmutable::parse(Atvetel03Day::DATE.' 18:00', 'Europe/Budapest'),
        details: [
            'owner_name' => 'Kitalált Kornélia',
            'pet_name' => 'Pöttyös',
            'returning' => false,
            'species' => 'dog',
            'email' => 'kitalalt.kornelia@example.test',
        ],
        channel: Channel::Public,
        requestKey: (string) Str::uuid(),
    ));

    expect($booked->status)->toBe(AppointmentStatus::Confirmed);
});

it('ATVETEL 03 · 2.: az elutasított kérelem már nem fogadható el', function () {
    app(RejectAppointment::class)->handle($this->day->pendingRequest, $this->actor);

    expect(raFailure(fn () => app(ApproveAppointment::class)->handle($this->day->pendingRequest, $this->actor)))->toBe('Ezt a kérelmet már elbírálták.')
        ->and($this->day->pendingRequest->fresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and(Ticket::count())->toBe(0)
        ->and(raEvents(AppointmentChange::Confirmed))->toBe(0);
});

it('elavult példánnyal az elutasítás után nem fogad el', function () {
    $first = Appointment::find($this->day->pendingRequest->id);
    $second = Appointment::find($this->day->pendingRequest->id);

    app(RejectAppointment::class)->handle($first, $this->actor);

    expect(raFailure(fn () => app(ApproveAppointment::class)->handle($second, $this->actor)))->toBe('Ezt a kérelmet már elbírálták.')
        ->and($second->fresh()->status)->toBe(AppointmentStatus::Rejected);
});

it('elavult példánnyal az elfogadás után nem utasít el, és a jegy megmarad', function () {
    $first = Appointment::find($this->day->pendingRequest->id);
    $second = Appointment::find($this->day->pendingRequest->id);

    app(ApproveAppointment::class)->handle($first, $this->actor);

    expect(raFailure(fn () => app(RejectAppointment::class)->handle($second, $this->actor)))->toBe('Ezt a kérelmet már elbírálták.')
        ->and($second->fresh()->status)->toBe(AppointmentStatus::Confirmed)
        ->and(Ticket::where('appointment_id', $second->id)->where('status', TicketStatus::Reserved)->count())->toBe(1);
});

it('elfogadáskor visszaigazol, jegyet foglal, és az ismétlés nem ad második jegyet', function () {
    $approved = app(ApproveAppointment::class)->handle($this->day->pendingRequest, $this->actor);
    $ticket = Ticket::sole();

    expect($approved->fresh())->status->toBe(AppointmentStatus::Confirmed)->revision->toBe(2)
        ->and($ticket)->appointment_id->toBe($approved->id)->status->toBe(TicketStatus::Reserved)
        ->and($ticket->service_date->toDateString())->toBe(Atvetel03Day::DATE)
        ->and(raEvents(AppointmentChange::Confirmed))->toBe(1)
        ->and(raFailure(fn () => app(ApproveAppointment::class)->handle($approved, $this->actor)))->toBe('Ezt a kérelmet már elbírálták.')
        ->and(Ticket::count())->toBe(1)
        ->and(raEvents(AppointmentChange::Confirmed))->toBe(1);
});

it('a kezdésig elfogadható, a 60 perces határon belül is (K7)', function (string $now, ?string $failure) {
    $this->travelTo(CarbonImmutable::parse(Atvetel03Day::DATE.' '.$now, 'Europe/Budapest'));
    $approve = fn () => app(ApproveAppointment::class)->handle($this->day->pendingRequest, $this->actor);

    if ($failure === null) {
        expect($approve()->status)->toBe(AppointmentStatus::Confirmed);
    } else {
        expect(raFailure($approve))->toBe($failure)
            ->and($this->day->pendingRequest->fresh()->status)->toBe(AppointmentStatus::Pending)
            ->and(Ticket::count())->toBe(0);
    }
})->with([
    'kezdéskor lejárt' => ['18:00', 'A kérelem lejárt, már nem fogadható el.'],
    'egy perccel előtte még elfogadható' => ['17:59', null],
]);
