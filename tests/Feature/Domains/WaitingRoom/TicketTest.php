<?php

use App\Domains\Appointments\Appointment;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('egy rendelési napon a kód egyedi', function () {
    Ticket::factory()->create(['service_date' => '2027-01-13', 'code' => 'K7M4']);

    Ticket::factory()->create(['service_date' => '2027-01-13', 'code' => 'K7M4']);
})->throws(QueryException::class, 'tickets_service_date_code_unique');

it('másik napon ugyanaz a kód újra kiadható', function () {
    Ticket::factory()->create(['service_date' => '2027-01-13', 'code' => 'K7M4']);
    Ticket::factory()->create(['service_date' => '2027-01-14', 'code' => 'K7M4']);

    expect(Ticket::count())->toBe(2);
});

it('egy foglaláshoz csak egy élő jegy tartozhat', function () {
    $appointment = Appointment::factory()->create();
    Ticket::factory()->reserved()->for($appointment)->create();

    Ticket::factory()->reserved()->for($appointment)->create();
})->throws(QueryException::class, 'one_live_ticket_per_booking');

it('érvénytelenített jegy mellé új élő jegy adható ugyanahhoz a foglaláshoz', function () {
    $appointment = Appointment::factory()->create();
    Ticket::factory()->for($appointment)->create(['status' => TicketStatus::Void]);
    Ticket::factory()->reserved()->for($appointment)->create();

    expect($appointment->tickets()->count())->toBe(2);
});
