<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Schedule\ShiftRule;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Domains\WaitingRoom\WaitEstimate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // 2027-01-13 szerda 12:00, nyitva 10–20; a fallback 15 perc.
    $this->travelTo(CarbonImmutable::parse('2027-01-13 12:00', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);
    config(['clinic.waiting_room.estimate_fallback_minutes' => 15]);
});

/** Várakozó jegy, amely ennyi perce érkezett. */
function waitEstimateTicket(int $arrivedMinutesAgo, array $state = []): Ticket
{
    return Ticket::factory()->waiting()->create(['arrived_at' => now()->subMinutes($arrivedMinutesAgo), ...$state]);
}

/** @return array{ahead: int, expected: string}|null */
function waitEstimateFor(Ticket $ticket): ?array
{
    return app(WaitEstimate::class)->for($ticket, CarbonImmutable::now());
}

it('az előtte állók és a most dolgozó orvosok számából becsül, mai adat nélkül a fallbackkel', function (int $ahead, int $doctors, string $expected) {
    ShiftRule::factory()->count($doctors)->create(['weekday' => 3]);
    // Ma nem dolgozó munkatárs: nem számít.
    ShiftRule::factory()->create(['weekday' => 4]);

    for ($i = 1; $i <= $ahead; $i++) {
        waitEstimateTicket(10 + $i);
    }

    expect(waitEstimateFor(waitEstimateTicket(5)))->toBe(['ahead' => $ahead, 'expected' => $expected]);
})->with([
    '0 előtte, 1 orvos' => [0, 1, 'néhány percen belül'],
    '1 előtte, 1 orvos' => [1, 1, 'kb. 15–25 perc'],
    '3 előtte, 1 orvos' => [3, 1, 'kb. 45–55 perc'],
    '1 előtte, 2 orvos' => [1, 2, 'kb. 5–15 perc'],
    '3 előtte, 2 orvos' => [3, 2, 'kb. 20–30 perc'],
    '3 előtte, nincs beosztott orvos (legalább 1)' => [3, 0, 'kb. 45–55 perc'],
]);

it('a mai lezárt jegyek átlagát használja az első behívástól a lezárásig; a tegnapit nem', function () {
    $staff = Staff::factory()->create();

    foreach ([['2027-01-13', 10, 0], ['2027-01-13', 14, 0], ['2027-01-12', 90, 1]] as [$date, $minutes, $daysAgo]) {
        $calledAt = now()->subDays($daysAgo)->subHour();
        $done = Ticket::factory()->create([
            'service_date' => $date,
            'status' => TicketStatus::Done,
            'assigned_staff_id' => $staff->id,
            'updated_at' => $calledAt->addMinutes($minutes),
        ]);
        // Ismétlés: az első behívástól számít.
        CallEvent::factory()->for($done)->create(['staff_id' => $staff->id, 'called_at' => $calledAt]);
        CallEvent::factory()->for($done)->create(['staff_id' => $staff->id, 'called_at' => $calledAt->addMinutes(3)]);
    }

    waitEstimateTicket(20);

    // Átlag (10 + 14) / 2 = 12 perc, egy előtte álló, egy orvos (beosztás nélkül is legalább 1).
    expect(waitEstimateFor(waitEstimateTicket(5)))->toBe(['ahead' => 1, 'expected' => 'kb. 10–20 perc']);
});

it('előjegyzett jegynél legalább a tervezett kezdésig hátralévő idő', function () {
    $appointment = Appointment::factory()->at('2027-01-13 12:25')->create();
    $ticket = waitEstimateTicket(2, ['appointment_id' => $appointment->id, 'source' => 'appointment']);

    expect(waitEstimateFor($ticket))->toBe(['ahead' => 0, 'expected' => 'kb. 25–35 perc']);
});

it('két előjegyzett közül a korábbi kezdésű később érkezve is előtte áll', function () {
    $mine = waitEstimateTicket(10, ['appointment_id' => Appointment::factory()->at('2027-01-13 12:00')->create()->id, 'source' => 'appointment']);
    waitEstimateTicket(2, ['appointment_id' => Appointment::factory()->at('2027-01-13 11:45')->create()->id, 'source' => 'appointment']);
    // Később érkezett helyszíni jegy nem áll előtte.
    waitEstimateTicket(1);

    expect(waitEstimateFor($mine)['ahead'])->toBe(1);
});

it('a behívott és az ellátás alatti jegy nem számít; nem várakozó jegyre nincs becslés', function () {
    $staff = Staff::factory()->create();
    Ticket::factory()->called($staff)->create(['arrived_at' => now()->subMinutes(30)]);
    $serving = Ticket::factory()->serving($staff)->create(['arrived_at' => now()->subMinutes(40)]);

    expect(waitEstimateFor(waitEstimateTicket(5)))->toBe(['ahead' => 0, 'expected' => 'néhány percen belül'])
        ->and(waitEstimateFor($serving))->toBeNull();
});

it('a sávot ötpercesre lefelé kerekíti, tíz perc szélességgel', function (float $minutes, string $expected) {
    expect(WaitEstimate::band($minutes))->toBe($expected);
})->with([
    [4, 'néhány percen belül'],
    [4.99, 'néhány percen belül'],
    [5, 'kb. 5–15 perc'],
    [13, 'kb. 10–20 perc'],
    [25, 'kb. 25–35 perc'],
]);
