<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Staff\Staff;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Szerda 8–20; a kérelem 9:00-kor érkezett, most 12:00 van: három nyitott óra.
    OpeningHour::factory()->create(['weekday' => 3, 'start_time' => '08:00', 'end_time' => '20:00']);
    $this->travelTo(CarbonImmutable::parse('2027-01-13 09:00', 'Europe/Budapest'));
    $appointment = Appointment::factory()->pending()->at('2027-01-14 16:00')->create();
    BookingDetails::factory()->for($appointment)->create([
        'owner_name' => 'Minta Márta',
        'pet_name' => 'Bodri',
        'optional_note' => 'Titkos panasz',
    ]);
    $this->travelTo(CarbonImmutable::parse('2027-01-13 12:00', 'Europe/Budapest'));
});

it('az admin megkapja a számlálót és a legrégebbi beérkezést, nevek és panasz nélkül', function () {
    $response = $this->actingAs(User::factory()->admin()->create())->get(route('admin.accounts.index'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('pendingAlert', ['count' => 1, 'oldestCreatedAt' => CarbonImmutable::parse('2027-01-13 09:00', 'Europe/Budapest')->toIso8601String()])
        ->etc());
    expect(json_encode($response->viewData('page')['props']['pendingAlert']))
        ->not->toContain('Minta Márta')->not->toContain('Bodri')->not->toContain('Titkos panasz');
});

it('munkatárs és vendég nullt kap', function () {
    $doctor = User::factory()->staff()->create();
    Staff::factory()->for($doctor)->create();

    $this->actingAs($doctor)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page->where('pendingAlert', null)->etc());

    auth()->logout();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('pendingAlert', null)->etc());
});
