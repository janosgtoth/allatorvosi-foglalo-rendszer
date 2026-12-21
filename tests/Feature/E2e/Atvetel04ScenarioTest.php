<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Availability\SlotFinder;
use App\Domains\Catalog\Service;
use App\Domains\Notifications\MailKind;
use App\Domains\Notifications\OutboxMail;
use App\Domains\Notifications\OutboxStatus;
use App\Domains\Schedule\ScheduleBlock;
use App\Domains\Schedule\ScheduleBlockKind;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\E2e\Atvetel04Scenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('az ATVETEL 04 forgatókönyve a futás órájához igazított vizitekkel, elküldött levéllel és kitalált címekkel tölt', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00:30', 'Europe/Budapest'));

    $fixture = (new Atvetel04Scenario)->run();

    [$arrivable, $tooEarly, $failedMailVisit] = Appointment::where('status', AppointmentStatus::Confirmed)->orderBy('starts_at')->get();
    expect($arrivable->starts_at->equalTo(CarbonImmutable::parse('2027-01-13 10:05', 'Europe/Budapest')))->toBeTrue()
        ->and($tooEarly->starts_at->equalTo(CarbonImmutable::parse('2027-01-13 11:00', 'Europe/Budapest')))->toBeTrue()
        ->and($fixture['appointments']['arrivable']['arrivalUrl'])->toContain('/erkezes/'.$arrivable->public_id.'?v=')
        ->and($fixture['appointments']['tooEarly']['arrivalUrl'])->toContain('/erkezes/'.$tooEarly->public_id.'?v=');

    foreach ([$arrivable, $tooEarly] as $appointment) {
        expect($appointment->tickets()->sole()->status)->toBe(TicketStatus::Reserved)
            ->and(OutboxMail::where('appointment_id', $appointment->id)->sole())
            ->kind->toBe(MailKind::Confirmation)
            ->status->toBe(OutboxStatus::Sent);
    }

    $staffB = User::firstWhere('email', $fixture['staff']['b']['email'])->staff;
    [$approve, $reject, $pending] = Appointment::where('status', AppointmentStatus::Pending)->orderBy('starts_at')->get();
    expect($approve->staff_id)->toBe($arrivable->staff_id)
        ->and($approve->starts_at->equalTo(CarbonImmutable::parse('2027-01-13 11:30', 'Europe/Budapest')))->toBeTrue()
        ->and($reject->starts_at->equalTo(CarbonImmutable::parse('2027-01-13 12:00', 'Europe/Budapest')))->toBeTrue()
        ->and($fixture['appointments']['approve']['petName'])->toBe($approve->details->pet_name)
        ->and(OutboxMail::where('appointment_id', $failedMailVisit->id)->sole())
        ->status->toBe(OutboxStatus::Failed)
        ->appointment_revision->toBe($failedMailVisit->revision)
        ->and($failedMailVisit->details->email)->toBe($fixture['appointments']['failedMail']['email'])
        ->and($pending->staff_id)->toBe($staffB->id)
        ->and($pending->starts_at->equalTo(CarbonImmutable::parse('2027-01-14 10:00', 'Europe/Budapest')))->toBeTrue()
        ->and(ScheduleBlock::where('kind', ScheduleBlockKind::Leave)->sole())
        ->staff_id->toBe($staffB->id)
        ->starts_on->toDateString()->toBe('2027-01-13');

    // Az online sáv él: az automatikus szolgáltatás mindkét munkatársnál foglalható (B-nél a szabadság után).
    $earliest = app(SlotFinder::class)->earliestPublic(Service::firstWhere('name', $fixture['services']['automatic']));
    expect(collect($earliest)->pluck('staffId')->all())->toEqualCanonicalizing([$arrivable->staff_id, $staffB->id]);

    $emails = [...User::pluck('email'), ...BookingDetails::pluck('email')];
    expect($emails)->toHaveCount(9)->each->toEndWith('@example.test')
        ->and($emails)->each->toContain($fixture['runId'])
        ->and(BookingDetails::pluck('email')->all())->each->toStartWith("gazdi-{$fixture['runId']}-");
});

it('az ATVETEL 04 előkészítése más adatbázison semmit nem ír', function () {
    DB::connection()->setDatabaseName('foglalo');

    try {
        $this->artisan('foglalo:e2e-prepare', ['scenario' => 'Atvetel04'])
            ->expectsOutputToContain('csak a(z) foglalo_test adatbázison futhat')
            ->assertFailed()
            ->run();
    } finally {
        DB::connection()->setDatabaseName('foglalo_test');
    }

    expect(User::count())->toBe(0);
});
