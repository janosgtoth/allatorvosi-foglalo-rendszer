<?php

use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\CallKind;
use App\Domains\WaitingRoom\DisplayBoard;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
    $this->staff = Staff::factory()->create();
});

function budapestAt(string $time, string $date = '2027-01-13'): CarbonImmutable
{
    return CarbonImmutable::parse("{$date} {$time}", 'Europe/Budapest');
}

function callTicket(Ticket $ticket, string $time, CallKind $kind = CallKind::Call, string $date = '2027-01-13'): void
{
    CallEvent::factory()->for($ticket)->for(test()->staff)->create(['kind' => $kind, 'destination' => '1. rendelő', 'called_at' => budapestAt($time, $date)]);
}

/** @return array{current: string|null, history: list<string>} */
function boardCodes(string $time): array
{
    $state = app(DisplayBoard::class)->state(budapestAt($time));

    return ['current' => $state['current']['code'] ?? null, 'history' => array_column($state['history'], 'code')];
}

/** Az ATVETEL 05 · 4. sorozata (a Vitest atvetel05Events párja): A–E 10:00–10:04, C ismétlése nélkül. */
function atvetel05Series(): array
{
    $tickets = [];

    foreach (['C4H9' => '10:00', 'F7K3' => '10:01', 'M6X4' => '10:02', 'R9T4' => '10:03', 'W3N7' => '10:04'] as $code => $time) {
        $tickets[$code] = Ticket::factory()->called(test()->staff)->create(['code' => $code]);
        callTicket($tickets[$code], $time);
    }

    return $tickets;
}

it('hívás nélkül üres', function () {
    expect(app(DisplayBoard::class)->state(budapestAt('10:00')))->toBe(['current' => null, 'history' => []]);
});

it('ATVETEL 05 · 4.: A–E hívása, majd C ismétlése', function () {
    $tickets = atvetel05Series();

    expect(boardCodes('10:04'))->toBe(['current' => 'W3N7', 'history' => ['R9T4', 'M6X4', 'F7K3']])
        ->and(app(DisplayBoard::class)->state(budapestAt('10:04'))['current'])->toBe([
            'sequence' => CallEvent::max('sequence'),
            'ticketId' => $tickets['W3N7']->id,
            'code' => 'W3N7',
            'destination' => '1. rendelő',
            'calledAt' => '2027-01-13T10:04:00+01:00',
            'expiresAt' => '2027-01-13T10:14:00+01:00',
            'kind' => 'call',
        ]);

    callTicket($tickets['M6X4'], '10:05', CallKind::Repeat);

    expect(boardCodes('10:05'))->toBe(['current' => 'M6X4', 'history' => ['W3N7', 'R9T4', 'F7K3']]);
});

it('a tízperces határon új hívás nélkül tűnik el', function () {
    $tickets = atvetel05Series();
    callTicket($tickets['M6X4'], '10:05', CallKind::Repeat);

    expect(boardCodes('10:10:59'))->toBe(['current' => 'M6X4', 'history' => ['W3N7', 'R9T4', 'F7K3']])
        ->and(boardCodes('10:11:00'))->toBe(['current' => 'M6X4', 'history' => ['W3N7', 'R9T4']])
        ->and(boardCodes('10:15'))->toBe(['current' => null, 'history' => []]);
});

it('a sorba visszatett és az érvénytelenített jegy minden hívása azonnal eltűnik, újbóli behíváskor visszajön', function () {
    $first = Ticket::factory()->called($this->staff)->create(['code' => 'C4H9']);
    $second = Ticket::factory()->called($this->staff)->create(['code' => 'F7K3']);
    callTicket($first, '10:00');
    callTicket($second, '10:01');
    callTicket($second, '10:02', CallKind::Repeat);

    $second->update(['status' => TicketStatus::Waiting]);
    expect(boardCodes('10:03'))->toBe(['current' => 'C4H9', 'history' => []]);

    $second->update(['status' => TicketStatus::Called]);
    callTicket($second, '10:03');
    expect(boardCodes('10:03'))->toBe(['current' => 'F7K3', 'history' => ['C4H9']]);

    $first->update(['status' => TicketStatus::Void]);
    expect(boardCodes('10:04'))->toBe(['current' => 'F7K3', 'history' => []]);
});

it('az ellátás alatti és a kész jegy hívása a tízperces határig látszik (K10)', function () {
    callTicket(Ticket::factory()->serving($this->staff)->create(['code' => 'C4H9']), '10:00');
    callTicket(Ticket::factory()->called($this->staff)->create(['code' => 'F7K3', 'status' => TicketStatus::Done]), '10:01');

    expect(boardCodes('10:09'))->toBe(['current' => 'F7K3', 'history' => ['C4H9']])
        ->and(boardCodes('10:10'))->toBe(['current' => 'F7K3', 'history' => []])
        ->and(boardCodes('10:11'))->toBe(['current' => null, 'history' => []]);
});

it('hat hívás után is legfeljebb négy különböző kód látszik', function () {
    foreach (['C4H9', 'F7K3', 'M6X4', 'R9T4', 'W3N7', 'A2D5'] as $minute => $code) {
        callTicket(Ticket::factory()->called($this->staff)->create(['code' => $code]), "10:0{$minute}");
    }

    expect(boardCodes('10:06'))->toBe(['current' => 'A2D5', 'history' => ['W3N7', 'R9T4', 'M6X4']]);
});

it('a tegnapi jegy hívása napváltás után nem látszik', function () {
    $this->travelTo(budapestAt('00:03'));
    callTicket(Ticket::factory()->called($this->staff)->create(['code' => 'C4H9', 'service_date' => '2027-01-12']), '23:58', date: '2027-01-12');

    expect(boardCodes('00:03'))->toBe(['current' => null, 'history' => []]);
});
