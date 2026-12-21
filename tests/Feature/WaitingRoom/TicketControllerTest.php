<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\BookingDetails;
use App\Domains\Operations\Device;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\CallEvent;
use App\Domains\WaitingRoom\Events\QueueChanged;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
    Event::fake([QueueChanged::class]);
    $this->userA = User::factory()->staff()->create();
    $this->staffA = Staff::factory()->for($this->userA)->create();
});

it('a behívás a célállomással megy, és visszavisz a napi nézetre', function () {
    $ticket = Ticket::factory()->waiting()->create();

    $this->actingAs($this->userA)->from(route('staff.day'))
        ->post(route('staff.tickets.perform', [$ticket, 'behivas']), ['destination' => '2. rendelő'])
        ->assertRedirect(route('staff.day'))
        ->assertSessionHasNoErrors();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Called)
        ->and(CallEvent::sole()->destination)->toBe('2. rendelő');
});

it('a zárt lista minden művelete a domainhez jut', function () {
    $ticket = Ticket::factory()->waiting()->create();
    $post = fn (string $action, array $data = []) => $this->actingAs($this->userA)->from(route('staff.day'))
        ->post(route('staff.tickets.perform', [$ticket, $action]), $data)
        ->assertRedirect(route('staff.day'))
        ->assertSessionHasNoErrors();

    $post('behivas');
    $post('ismetles');
    $post('vissza-a-sorba');
    $post('behivas');
    $post('ellatas-kezdete');
    $post('ellatas-vege');
    expect($ticket->fresh()->status)->toBe(TicketStatus::Done)
        ->and(CallEvent::count())->toBe(3);

    $other = Ticket::factory()->waiting()->create();
    $this->actingAs($this->userA)->post(route('staff.tickets.perform', [$other, 'ervenytelenites']), ['reason' => 'Elment.']);
    expect($other->fresh()->status)->toBe(TicketStatus::Void);
    Event::assertDispatchedTimes(QueueChanged::class, 7);
});

it('ütközésnél vissza a ticket hibával', function () {
    $ticket = Ticket::factory()->waiting()->create();

    $this->actingAs($this->userA)->from(route('staff.day'))
        ->post(route('staff.tickets.perform', [$ticket, 'ismetles']))
        ->assertRedirect(route('staff.day'))
        ->assertSessionHasErrors(['ticket' => 'Csak behívott jegy hívható újra.']);
});

it('az érvénytelenítés indoklás nélkül 422 magyar üzenettel; a túl hosszú célállomás is hiba', function () {
    $ticket = Ticket::factory()->waiting()->create();

    $this->actingAs($this->userA)->postJson(route('staff.tickets.perform', [$ticket, 'ervenytelenites']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason' => 'Adja meg az érvénytelenítés indokát.']);
    $this->actingAs($this->userA)->postJson(route('staff.tickets.perform', [$ticket, 'behivas']), ['destination' => str_repeat('x', 41)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['destination' => 'A célállomás legfeljebb 40 karakter lehet.']);

    expect($ticket->fresh()->status)->toBe(TicketStatus::Waiting);
});

it('jog nélkül 403, vendégnek bejelentkezés, eszközsütivel sem érhető el; ismeretlen művelet 404', function () {
    $ticket = Ticket::factory()->waiting()->create();
    Device::factory()->paired('kiosk-token')->create();
    Device::factory()->display()->paired('display-token')->create();

    $this->actingAs(User::factory()->create())->post(route('staff.tickets.perform', [$ticket, 'behivas']))->assertForbidden();
    auth()->logout();

    $this->post(route('staff.tickets.perform', [$ticket, 'behivas']))->assertRedirect(route('login'));
    foreach (['kiosk-token', 'display-token'] as $token) {
        $this->withCredentials()->withCookie(Device::COOKIE, $token)
            ->post(route('staff.tickets.perform', [$ticket, 'behivas']))->assertRedirect(route('login'));
    }

    $this->actingAs($this->userA)->post("/jegyek/{$ticket->id}/torles")->assertNotFound();
    expect($ticket->fresh()->status)->toBe(TicketStatus::Waiting);
});

it('más orvos előjegyzett jegyét behívva a napi nézet: saját, célállomással, tervezett kezdés és személyes adat nélkül; reserved nincs a listán', function () {
    $other = Staff::factory()->for($otherUser = User::factory()->staff()->create())->create();
    $appointment = Appointment::factory()->for($other)->at('2027-01-13 10:30')->create();
    BookingDetails::factory()->for($appointment)->create(['owner_name' => 'Titok Tamara', 'pet_name' => 'Pamacs']);
    $ticket = Ticket::factory()->reserved()->for($appointment)->create(['status' => TicketStatus::Waiting, 'arrived_at' => now()]);
    $reserved = Ticket::factory()->reserved()->for(Appointment::factory()->for($other)->at('2027-01-13 11:00'))->create();

    $this->actingAs($this->userA)->post(route('staff.tickets.perform', [$ticket, 'behivas']), ['destination' => '2. rendelő']);

    $this->actingAs($this->userA)->get(route('staff.day'))
        ->assertOk()
        ->assertDontSee('Titok Tamara')
        ->assertDontSee('Pamacs')
        ->assertInertia(fn (Assert $page) => $page
            ->has('queue', 1)
            ->where('queue.0.id', $ticket->id)
            ->where('queue.0.isOwn', true)
            ->where('queue.0.status', 'called')
            ->where('queue.0.destination', '2. rendelő')
            ->where('queue.0.plannedStart', null)
            ->where('defaultDestination', '2. rendelő'));

    // Az előjegyzés orvosánál már nem saját: a hívásgazda kezeli, a szerver neki elutasítaná a gombokat.
    $this->actingAs($otherUser)->get(route('staff.day'))
        ->assertInertia(fn (Assert $page) => $page->where('queue.0.id', $ticket->id)->where('queue.0.isOwn', false));

    expect($reserved->fresh()->status)->toBe(TicketStatus::Reserved);
});

it('jelzés minden sikeres műveletnél, hibánál nincs', function () {
    $ticket = Ticket::factory()->waiting()->create();

    $this->actingAs($this->userA)->post(route('staff.tickets.perform', [$ticket, 'ellatas-vege']));
    Event::assertNotDispatched(QueueChanged::class);

    $this->actingAs($this->userA)->post(route('staff.tickets.perform', [$ticket, 'behivas']));
    Event::assertDispatchedTimes(QueueChanged::class, 1);
});
