<?php

use App\Domains\Appointments\Appointment;
use App\Domains\Appointments\AppointmentStatus;
use App\Domains\Appointments\ArrivalLink;
use App\Domains\Appointments\Exceptions\SlotUnavailable;
use App\Domains\WaitingRoom\Ticket;
use App\Domains\WaitingRoom\TicketIssuer;
use App\Domains\WaitingRoom\TicketStatus;
use App\Mail\BookingRescheduled;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Atvetel03Day;

uses(RefreshDatabase::class);

/** Alaphelyzet: A-nál visszaigazolt Kontroll 16:00–16:30, reserved jeggyel; a függő kérelem 18:00-kor. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00', 'Europe/Budapest'));
    Mail::fake();
    $this->day = Atvetel03Day::create();
    $this->doctor = $this->day->staffA->user;
    $this->visit = $this->day->book($this->day->control, Atvetel03Day::DATE.' 16:00')->refresh();
    $this->ticket = app(TicketIssuer::class)->reserveForAppointment($this->visit);
});

function rtPost(User $user, Appointment $appointment, string $localTime, ?int $staffId = null): TestResponse
{
    return test()->actingAs($user)->from(route('staff.day'))->post(route('staff.appointments.perform', [$appointment, 'atfoglalas']), [
        'startsAt' => Atvetel03Day::DATE.'T'.$localTime.':00+01:00',
        'staffId' => $staffId ?? $appointment->staff_id,
    ]);
}

/** @return array<string, mixed> */
function rtSnapshot(Appointment $appointment): array
{
    $appointment = $appointment->fresh();

    return [
        ...$appointment->only(['staff_id', 'status', 'revision', 'credential_version']),
        'starts_at' => $appointment->starts_at->toIso8601String(),
        'tickets' => $appointment->tickets()->orderBy('id')->get(['id', 'code', 'status'])->toArray(),
    ];
}

function rtArrivalKind(string $url): string
{
    $kind = null;
    test()->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$kind) {
        $kind = $page->toArray()['props']['state']['kind'];
    });

    return $kind;
}

it('a visszaigazolt vizit visszaigazolt marad, új kódot és linket kap, és egy átfoglaló levél megy', function () {
    $oldUrl = ArrivalLink::url($this->visit);

    rtPost($this->doctor, $this->visit, '11:00')
        ->assertRedirect(route('staff.day'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Átfoglalva. A gazdi e-mailt kap az új időponttal.');

    $visit = $this->visit->fresh();
    $newTicket = Ticket::where('appointment_id', $visit->id)->where('status', TicketStatus::Reserved)->sole();
    expect($visit)
        ->status->toBe(AppointmentStatus::Confirmed)
        ->credential_version->toBe($this->visit->credential_version + 1)
        ->starts_at->toEqual(CarbonImmutable::parse(Atvetel03Day::DATE.' 11:00', 'Europe/Budapest'))
        ->and($this->ticket->fresh())->status->toBe(TicketStatus::Void)->void_reason->toBe('Átfoglalás')
        ->and($newTicket->code)->not->toBe($this->ticket->code)
        ->and(rtArrivalKind($oldUrl))->toBe('invalid')
        ->and(rtArrivalKind(ArrivalLink::url($visit)))->not->toBe('invalid');
    Mail::assertSent(BookingRescheduled::class, 1);
    Mail::assertSent(BookingRescheduled::class, fn (BookingRescheduled $mail) => $mail->code === $newTicket->code
        && $mail->arrivalUrl === ArrivalLink::url($visit));
});

it('a függő vizit függő marad, a levél kód és link nélkül megy', function () {
    $request = $this->day->pendingRequest;

    rtPost($this->doctor, $request, '11:00')->assertInertiaFlash('toast.type', 'success');

    expect($request->fresh()->status)->toBe(AppointmentStatus::Pending)
        ->and(Ticket::where('appointment_id', $request->id)->count())->toBe(0);
    Mail::assertSent(BookingRescheduled::class, 1);
    Mail::assertSent(BookingRescheduled::class, fn (BookingRescheduled $mail) => $mail->code === null && $mail->arrivalUrl === null);
});

it('foglalt kezdésre a 03 üzenetét adja, és semmi nem változik', function () {
    $this->day->book($this->day->vaccination, Atvetel03Day::DATE.' 11:00');
    $before = rtSnapshot($this->visit);
    $url = ArrivalLink::url($this->visit);

    rtPost($this->doctor, $this->visit, '11:00')
        ->assertInertiaFlash('toast.type', 'error')
        ->assertInertiaFlash('toast.message', SlotUnavailable::notOffered()->getMessage());

    expect(rtSnapshot($this->visit))->toBe($before)
        ->and(rtArrivalKind($url))->not->toBe('invalid');
    Mail::assertNothingOutgoing();
});

it('megérkezett gazdinál magyar hibát ad', function () {
    Ticket::whereKey($this->ticket->id)->update(['status' => TicketStatus::Waiting, 'arrived_at' => now()]);
    $before = rtSnapshot($this->visit);

    rtPost($this->doctor, $this->visit, '11:00')
        ->assertInertiaFlash('toast.message', 'A gazdi már megérkezett. Előbb rendezze a jegyét a várólistán.');

    expect(rtSnapshot($this->visit))->toBe($before);
    Mail::assertNothingOutgoing();
});

it('munkatárs nem cserélhet munkatársat, az admin igen', function () {
    $staffB = $this->day->withSecondStaff('16:00');
    $before = rtSnapshot($this->visit);

    rtPost($this->doctor, $this->visit, '11:00', $staffB->id)
        ->assertInertiaFlash('toast.type', 'error')
        ->assertInertiaFlash('toast.message', 'Munkatársat csak admin cserélhet.');
    expect(rtSnapshot($this->visit))->toBe($before);

    rtPost(User::factory()->admin()->create(), $this->visit, '11:00', $staffB->id)->assertInertiaFlash('toast.type', 'success');

    expect($this->visit->fresh()->staff_id)->toBe($staffB->id);
    Mail::assertSent(BookingRescheduled::class, 1);
});

it('az időpontlistán a saját régi idő szabad, és munkatársnál a munkatars paraméter nem számít', function () {
    $staffB = $this->day->withSecondStaff('16:00');

    $this->actingAs($this->doctor)
        ->getJson(route('staff.appointments.reschedule-options', [$this->visit, 'nap' => Atvetel03Day::DATE, 'munkatars' => $staffB->id]))
        ->assertOk()
        ->assertJsonPath('date', Atvetel03Day::DATE)
        ->assertJsonPath('staffId', $this->day->staffA->id)
        ->assertJsonFragment(['startsAt' => Atvetel03Day::DATE.'T16:00:00+01:00', 'staffId' => $this->day->staffA->id]);
});

it('archivált szolgáltatás vizitjének is ad kezdéseket a saját munkatársnál, nem jogosult munkatársnál nem', function () {
    $staffB = $this->day->withSecondStaff('16:00');
    $this->day->control->staff()->detach($staffB);
    $this->day->control->update(['archived_at' => now()]);
    $options = fn (array $query) => $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('staff.appointments.reschedule-options', [$this->visit, 'nap' => Atvetel03Day::DATE, ...$query]))
        ->assertOk();

    $options([])->assertJsonFragment(['startsAt' => Atvetel03Day::DATE.'T16:00:00+01:00', 'staffId' => $this->day->staffA->id]);
    $options(['munkatars' => $staffB->id])->assertJsonPath('staffId', $staffB->id)->assertJsonPath('slots', []);
});

it('más orvos vizitjére 404', function () {
    $staffB = $this->day->withSecondStaff('16:00');
    $foreign = $this->day->book($this->day->control, Atvetel03Day::DATE.' 16:00', $staffB);

    $this->actingAs($this->doctor)->getJson(route('staff.appointments.reschedule-options', [$foreign, 'nap' => Atvetel03Day::DATE]))->assertNotFound();
    rtPost($this->doctor, $foreign, '11:00')->assertNotFound();
});
