<?php

use App\Domains\Operations\Device;
use App\Domains\Schedule\OpeningHour;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Szerda 11:00, nyitvatartáson belül: a kódkiadás nem „Zárva” (05/07).
    $this->travelTo(CarbonImmutable::parse('2027-01-13 11:00', 'Europe/Budapest'));
    OpeningHour::factory()->create(['weekday' => 3]);

    Broadcast::extend('failing', fn () => new class extends Broadcaster
    {
        public function auth($request): mixed
        {
            return null;
        }

        public function validAuthenticationResponse($request, $result): mixed
        {
            return null;
        }

        /**
         * @param  array<int, mixed>  $channels
         * @param  array<string, mixed>  $payload
         */
        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new RuntimeException('A Reverb nem érhető el.');
        }
    });
    config(['broadcasting.default' => 'failing', 'broadcasting.connections.failing' => ['driver' => 'failing']]);
    Log::spy();
});

it('a Reverb kiesése mellett a sorszámkiadó új kódot ad, és csak adat nélküli figyelmeztetés kerül a naplóba', function () {
    Device::factory()->paired('kiosk-token')->create();

    $response = $this->withCredentials()->withCookie(Device::COOKIE, 'kiosk-token')
        ->postJson(route('kiosk.tickets.store'), ['requestKey' => (string) Str::uuid()])
        ->assertOk()
        ->assertJsonPath('kind', 'issued');

    expect(Ticket::sole()->code)->toBe($response->json('code'));
    Log::shouldHaveReceived('warning')->once()->with('waiting_room.signal_failed');
});

it('a Reverb kiesése mellett a behívás sikeres, és csak adat nélküli figyelmeztetés kerül a naplóba', function () {
    $user = User::factory()->staff()->create();
    Staff::factory()->for($user)->create();
    $ticket = Ticket::factory()->waiting()->create();

    $this->actingAs($user)->from(route('staff.day'))
        ->post(route('staff.tickets.perform', [$ticket, 'behivas']), ['destination' => '2. rendelő'])
        ->assertRedirect(route('staff.day'))
        ->assertSessionHasNoErrors();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Called);
    Log::shouldHaveReceived('warning')->once()->with('waiting_room.signal_failed');
});
