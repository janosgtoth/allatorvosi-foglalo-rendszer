<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketSource;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->staff()->create();
    $this->staff = Staff::factory()->for($this->user)->create();
});

function rolloverAt(string $localTime): void
{
    test()->travelTo(CarbonImmutable::parse($localTime, 'Europe/Budapest'));
}

/** Mindig ugyanazzal a maggal húzó kiadó: az első húzása minden példányban ugyanaz a kód. */
function sameSeedIssuer(): TicketIssuer
{
    return new TicketIssuer(new Randomizer(new Xoshiro256StarStar(7)));
}

it('éjfél után ugyanaz a kód újra kiadható, ugyanazon a napon helyette új kód jön', function () {
    rolloverAt('2027-01-13 23:59');
    $yesterday = sameSeedIssuer()->issueWalkIn(TicketSource::Kiosk)->code;

    rolloverAt('2027-01-14 00:00:01');
    $today = sameSeedIssuer()->issueWalkIn(TicketSource::Kiosk)->code;
    $secondToday = sameSeedIssuer()->issueWalkIn(TicketSource::Kiosk)->code;

    expect($today)->toBe($yesterday)
        ->and($secondToday)->not->toBe($today)
        ->and(Ticket::where('service_date', '2027-01-14')->count())->toBe(2);
});

it('a nyári időszámítás váltásának éjszakáján is a budapesti helyi nap a rendelési nap', function (string $localTime, string $serviceDate) {
    rolloverAt($localTime);

    expect(app(TicketIssuer::class)->issueWalkIn(TicketSource::Kiosk)->refresh()->service_date->toDateString())->toBe($serviceDate);
})->with([
    'tavasz, CET' => ['2027-03-28 00:30', '2027-03-28'],
    'tavasz, CEST' => ['2027-03-28 03:30', '2027-03-28'],
    'ősz, a visszaállítás órája' => ['2027-10-31 02:30', '2027-10-31'],
]);

it('másnap 00:05-kor a várólistán nincs az előző napi várakozó jegy', function () {
    rolloverAt('2027-01-14 00:05');
    Ticket::factory()->waiting()->create(['service_date' => '2027-01-13', 'code' => 'TEGN']);
    Ticket::factory()->waiting()->create(['service_date' => '2027-01-14', 'code' => 'MAIK']);

    $this->actingAs($this->user)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page->has('queue', 1)->where('queue.0.code', 'MAIK'));
});

it('az előző napi várakozó jegy behívása magyar hibát ad', function () {
    rolloverAt('2027-01-14 00:05');
    $ticket = Ticket::factory()->waiting()->create(['service_date' => '2027-01-13']);

    $this->actingAs($this->user)->from(route('staff.day'))
        ->post(route('staff.tickets.perform', [$ticket, 'behivas']))
        ->assertSessionHasErrors(['ticket' => 'Csak a mai jegy hívható be.']);

    expect($ticket->fresh()->status)->toBe(TicketStatus::Waiting);
});

// A kijelző oldala: DisplayBoardTest, „a tegnapi jegy hívása napváltás után nem látszik”.

it('a nap végi lezárás a K2 szerint zárja az előző napi jegyeket, a maiakat és a lefoglaltat nem', function () {
    rolloverAt('2027-01-14 00:10');
    Log::spy();
    $visit = Appointment::factory()->for($this->staff)->at('2027-01-13 16:00')->create();
    BookingDetails::factory()->for($visit)->create(['owner_name' => 'Próba Piroska', 'pet_name' => 'Morzsi']);
    $yesterday = [
        'waiting' => Ticket::factory()->qr()->create(['service_date' => '2027-01-13', 'code' => 'WAIT', 'complaint' => 'Köhög.']),
        'called' => Ticket::factory()->called($this->staff)->create(['service_date' => '2027-01-13', 'code' => 'CALL']),
        'serving' => Ticket::factory()->serving($this->staff)->for($visit)
            ->create(['service_date' => '2027-01-13', 'code' => 'SERV', 'source' => TicketSource::Appointment]),
        'reserved' => Ticket::factory()->reserved()->for(Appointment::factory()->for($this->staff)->at('2027-01-13 17:00'))
            ->create(['service_date' => '2027-01-13', 'code' => 'RESV']),
    ];
    $today = collect([
        Ticket::factory()->waiting()->create(['service_date' => '2027-01-14']),
        Ticket::factory()->called($this->staff)->create(['service_date' => '2027-01-14']),
        Ticket::factory()->serving($this->staff)->create(['service_date' => '2027-01-14']),
    ]);
    $visitRevision = $visit->fresh()->revision;
    $todayBefore = $today->map(fn (Ticket $ticket) => $ticket->fresh()->only(['status', 'revision']));

    $this->artisan('foglalo:varoterem-napzaras')->assertSuccessful();

    expect($yesterday['waiting']->fresh())->status->toBe(TicketStatus::Void)->void_reason->toBe('Nap végén nyitva maradt')
        ->and($yesterday['called']->fresh())->status->toBe(TicketStatus::Void)->void_reason->toBe('Nap végén nyitva maradt')
        ->and($yesterday['serving']->fresh()->status)->toBe(TicketStatus::Done)
        ->and($visit->fresh())->status->toBe(AppointmentStatus::Completed)->revision->toBe($visitRevision + 1)
        ->and($yesterday['reserved']->fresh()->status)->toBe(TicketStatus::Reserved)
        ->and($today->map(fn (Ticket $ticket) => $ticket->fresh()->only(['status', 'revision'])))->toEqual($todayBefore);

    Log::shouldHaveReceived('info')->with('waiting_room.day_closed', Mockery::on(function (array $context) use ($yesterday) {
        $logged = json_encode($context, JSON_UNESCAPED_UNICODE);

        return $context === [
            'voided_count' => 2,
            'finished_count' => 1,
            'voided_ticket_ids' => [$yesterday['waiting']->id, $yesterday['called']->id],
            'finished_ticket_ids' => [$yesterday['serving']->id],
        ] && collect(['WAIT', 'CALL', 'SERV', 'Próba Piroska', 'Morzsi', 'Köhög.'])->every(fn (string $secret) => ! str_contains($logged, $secret));
    }))->once();

    $revisions = Ticket::orderBy('id')->pluck('revision', 'id');
    $this->artisan('foglalo:varoterem-napzaras')->assertSuccessful();

    expect(Ticket::orderBy('id')->pluck('revision', 'id'))->toEqual($revisions)
        ->and($visit->fresh()->revision)->toBe($visitRevision + 1);
    Log::shouldHaveReceived('info')->with('waiting_room.day_closed', [
        'voided_count' => 0, 'finished_count' => 0, 'voided_ticket_ids' => [], 'finished_ticket_ids' => [],
    ])->once();
});

it('a lezárás naponta 00:10-kor fut, budapesti időben, az anonimizálás előtt', function () {
    $events = collect(app(Schedule::class)->events())->keyBy(fn (ScheduledEvent $event) => (string) str($event->command)->afterLast(' '));

    expect($events['foglalo:varoterem-napzaras'])->expression->toBe('10 0 * * *')->timezone->toBe('Europe/Budapest')
        ->and($events['foglalo:anonymize']->expression)->toBe('30 3 * * *');

    $this->artisan('schedule:list', ['--timezone' => 'Europe/Budapest'])
        ->expectsOutputToContain('foglalo:varoterem-napzaras')
        ->assertSuccessful();
});
