<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\WaitingRoom\ArrivalChannel;
use App\Domains\WaitingRoom\RecordArrival;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array{Appointment, Ticket} */
function recordArrivalVisit(): array
{
    $appointment = Appointment::factory()->at('2027-01-13 16:00')->create(['duration_min' => 30]);
    $ticket = Ticket::factory()->reserved()->for($appointment)->create(['service_date' => '2027-01-13']);

    return [$appointment->refresh(), $ticket];
}

it('a munkatárs a vizit napján bármikor érkeztet, másnap nem', function (string $localMoment, bool $arrives) {
    [$appointment, $ticket] = recordArrivalVisit();
    $this->travelTo(CarbonImmutable::parse($localMoment, 'Europe/Budapest'));

    $attempt = fn () => app(RecordArrival::class)->handle($appointment, ArrivalChannel::Staff);

    if ($arrives) {
        expect($attempt()['justArrived'])->toBeTrue();
    } else {
        expect($attempt)->toThrow(ValidationException::class, 'Érkeztetni csak a vizit napján lehet.');
    }

    expect($ticket->fresh()->status)->toBe($arrives ? TicketStatus::Waiting : TicketStatus::Reserved);
})->with([
    'aznap 15:00' => ['2027-01-13 15:00', true],
    'aznap 17:00' => ['2027-01-13 17:00', true],
    'másnap' => ['2027-01-14 09:00', false],
]);

it('QR-on ugyanaz az ablak, mint az e-mailes linken', function (string $localTime, bool $arrives) {
    [$appointment, $ticket] = recordArrivalVisit();
    $this->travelTo(CarbonImmutable::parse("2027-01-13 {$localTime}", 'Europe/Budapest'));

    $attempt = fn () => app(RecordArrival::class)->handle($appointment, ArrivalChannel::Qr);

    if ($arrives) {
        $attempt();
    } else {
        expect($attempt)->toThrow(ValidationException::class);
    }

    expect($ticket->fresh()->status)->toBe($arrives ? TicketStatus::Waiting : TicketStatus::Reserved);
})->with([
    '15:49' => ['15:49', false],
    '15:50' => ['15:50', true],
    '16:30:00' => ['16:30:00', true],
    '16:30:01' => ['16:30:01', false],
]);

it('érvénytelenített jegynél vagy lemondott vizitnél hibát ad, írás nélkül', function (array $ticketState, array $appointmentState) {
    [$appointment, $ticket] = recordArrivalVisit();
    $ticket->forceFill($ticketState)->save();
    $appointment->forceFill($appointmentState)->save();
    $this->travelTo(CarbonImmutable::parse('2027-01-13 15:55', 'Europe/Budapest'));
    $before = $ticket->fresh()->only(['status', 'arrived_at', 'revision']);

    expect(fn () => app(RecordArrival::class)->handle($appointment, ArrivalChannel::Staff))
        ->toThrow(ValidationException::class, 'Ez a foglalás nem érkeztethető.');

    expect($ticket->fresh()->only(['status', 'arrived_at', 'revision']))->toEqual($before);
})->with([
    'void jegy' => [['status' => TicketStatus::Void, 'void_reason' => 'Lemondás'], []],
    'lemondott vizit' => [[], ['status' => AppointmentStatus::Cancelled]],
]);
