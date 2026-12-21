<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Catalog\Service;
use App\Domains\Staff\Staff;
use App\Domains\WaitingRoom\DisplayBoard;
use App\Domains\WaitingRoom\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-13 10:00', 'Europe/Budapest'));
    $this->admin = User::factory()->admin()->create(['name' => 'Admin Aladár']);
    $this->service = Service::factory()->create(['name' => 'Bőrvizsgálat']);
    $this->doctor = Staff::factory()->for(User::factory()->staff())->create(['display_name' => 'dr. Minta Anna']);
    $this->service->staff()->attach($this->doctor);
});

/**
 * Hol jelenik meg orvosként a profil: Fiókok, a napi nézet orvoslistája (kézi foglalás) és a gazdi orvosválasztója.
 *
 * @return array{accounts: list<string>, day: list<string>, guest: list<string>}
 */
function doctorLists(User $admin): array
{
    $names = fn (array $items, string $key): array => array_column($items, $key);
    $guest = test()->get(route('booking.by-staff'))->assertOk()->inertiaProps('groups.0.options') ?? [];

    return [
        'accounts' => $names(test()->actingAs($admin)->get(route('admin.accounts.index'))->inertiaProps('staff'), 'displayName'),
        'day' => $names(test()->actingAs($admin)->get(route('staff.day'))->inertiaProps('staffOptions'), 'displayName'),
        'guest' => $names($guest, 'name'),
    ];
}

/**
 * @return array<string, mixed>
 */
function selfPayload(User $admin, bool $bookable): array
{
    return [
        'name' => $admin->name, 'email' => $admin->email, 'role' => 'admin', 'active' => true,
        'bookable' => $bookable, 'display_name' => 'dr. Admin Aladár',
    ];
}

it('a profil nélküli admin a napi nézetből behív: sajátként kezeli, a kijelzőn megjelenik, orvosként sehol sem látszik', function () {
    $ticket = Ticket::factory()->waiting()->create(['code' => 'K7M4']);

    $this->actingAs($this->admin)->from(route('staff.day'))
        ->post(route('staff.tickets.perform', [$ticket, 'behivas']), ['destination' => '1. rendelő'])
        ->assertRedirect(route('staff.day'))
        ->assertSessionHasNoErrors();

    $this->get(route('staff.day'))->assertInertia(fn (Assert $page) => $page
        ->where('day.staff.displayName', 'dr. Minta Anna')
        ->where('queue.0.code', 'K7M4')
        ->where('queue.0.status', 'called')
        ->where('queue.0.isOwn', true));

    expect(app(DisplayBoard::class)->state(CarbonImmutable::now()))
        ->current->code->toBe('K7M4')
        ->current->destination->toBe('1. rendelő')
        ->and(doctorLists($this->admin))->toBe(['accounts' => ['dr. Minta Anna'], 'day' => ['dr. Minta Anna'], 'guest' => ['dr. Minta Anna']]);

    $this->post(route('staff.tickets.perform', [$ticket, 'ismetles']))->assertSessionHasNoErrors();
    $this->post(route('staff.tickets.perform', [$ticket, 'ellatas-kezdete']))->assertSessionHasNoErrors();
    $this->post(route('staff.tickets.perform', [$ticket, 'ellatas-vege']))->assertSessionHasNoErrors();
    expect($ticket->fresh()->status->value)->toBe('done');
});

it('a „Rendel is” jelölő foglalható orvossá teszi az admint, kivétele mindenhonnan eltünteti', function () {
    // Előbb behív, így már van rejtett profilja: a jelölő ugyanazt kapcsolja be, a gazdinak is láthatóan.
    $this->actingAs($this->admin)->post(route('staff.tickets.perform', [Ticket::factory()->waiting()->create(), 'behivas']));

    $this->patch(route('admin.accounts.update', $this->admin), selfPayload($this->admin, true))->assertSessionHasNoErrors();
    $profile = $this->admin->fresh()->staff;
    $this->service->staff()->attach($profile);

    expect(Staff::where('user_id', $this->admin->id)->count())->toBe(1)
        ->and(doctorLists($this->admin))->toBe([
            'accounts' => ['dr. Admin Aladár', 'dr. Minta Anna'],
            'day' => ['dr. Admin Aladár', 'dr. Minta Anna'],
            'guest' => ['dr. Minta Anna', 'dr. Admin Aladár'],
        ]);
    $this->get(route('staff.day'))->assertInertia(fn (Assert $page) => $page->where('day.staff.id', $profile->id));

    $this->patch(route('admin.accounts.update', $this->admin), selfPayload($this->admin, false))->assertSessionHasNoErrors();

    expect(doctorLists($this->admin))->toBe(['accounts' => ['dr. Minta Anna'], 'day' => ['dr. Minta Anna'], 'guest' => ['dr. Minta Anna']]);
    $this->get(route('booking.by-staff.services', ['munkatars' => $profile->id]))->assertNotFound();
});

it('élő jövőbeli foglalásnál a „Rendel is” nem vehető ki, magyar hibával', function () {
    $profile = Staff::factory()->for($this->admin)->create(['display_name' => 'dr. Admin Aladár']);
    Appointment::factory()->for($profile)->at('2027-01-20 10:00')->create(['service_id' => $this->service->id]);

    $this->actingAs($this->admin)->patch(route('admin.accounts.update', $this->admin), selfPayload($this->admin, false))
        ->assertSessionHasErrors(['bookable' => 'A munkatársnak 1 jövőbeli vizitje van (első: január 20., 10:00). Előbb rendezze ezeket.']);

    expect($profile->fresh()->active)->toBeTrue();
});
